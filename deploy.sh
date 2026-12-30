#!/bin/bash
# Mise à jour de production (voir DEPLOYMENT.md § 11). À lancer depuis /var/www/emsi.
#   ./deploy.sh            met à jour Laravel, puis compile et met en ligne le site
#   ./deploy.sh site       compile et met en ligne le site seul (première installation)
#   ./deploy.sh rollback   remet en ligne la version précédente du site
#
# Le site est compilé dans un dossier neuf (site-releases/<date>) pendant que la version
# en ligne continue de servir ; la bascule se fait d'un coup (lien site-current) suivie
# d'un redémarrage de quelques secondes. Si la compilation échoue, rien ne change.
set -euo pipefail

ROOT=${EMSI_ROOT:-/var/www/emsi}
RELEASES=$ROOT/site-releases
CURRENT=$ROOT/site-current
KEEP=3

switch_site() { # $1 : dossier de la version à mettre en ligne
  ln -sfn "$1" "$CURRENT.tmp"
  mv -Tf "$CURRENT.tmp" "$CURRENT"
  sudo systemctl restart emsi-web
}

build_site() {
  local release
  release=$RELEASES/$(date +%Y%m%d-%H%M%S)
  mkdir -p "$RELEASES"
  # Copie du code du site (et de son .env.local), sans dépendances ni compilation précédentes.
  rsync -a --exclude node_modules --exclude .next "$ROOT/frontend/" "$release/"

  echo "Compilation du site dans $release…"
  if ! (cd "$release" && npm ci --no-audit --no-fund && npm run build); then
    rm -rf "$release"
    echo "Échec de la compilation du site : la version en ligne est conservée." >&2
    exit 1
  fi

  switch_site "$release"
  echo "Site en ligne : version $(basename "$release")."

  # On garde les $KEEP dernières versions (pour revenir en arrière), jamais celle en ligne.
  local live
  live=$(readlink -f "$CURRENT")
  ls -1d "$RELEASES"/*/ | sed 's:/$::' | sort -r | tail -n +$((KEEP + 1)) | { grep -vxF "$live" || true; } | xargs -r rm -rf
}

rollback() {
  local live previous
  live=$(readlink -f "$CURRENT")
  previous=$(ls -1d "$RELEASES"/*/ | sed 's:/$::' | sort | awk -v live="$live" '$0 == live { print prev; exit } { prev = $0 }')
  if [ -z "$previous" ]; then
    echo "Aucune version plus ancienne que $(basename "$live") n'est conservée." >&2
    exit 1
  fi
  switch_site "$previous"
  echo "Site remis à la version $(basename "$previous")."
}

update_laravel() {
  # Maintenance courte : le temps des dépendances et des migrations (quelques secondes).
  php artisan down --retry=30 || true
  trap 'php artisan up' ERR

  git pull --ff-only origin main

  composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
  php artisan migrate --force
  php artisan optimize:clear
  php artisan optimize
  php artisan filament:assets
  php artisan filament:optimize
  php artisan queue:restart

  # Laravel remis en ligne avant la compilation : Next.js interroge l'API pendant la génération.
  php artisan up
  trap - ERR
}

cd "$ROOT"
case "${1:-all}" in
  all)
    echo "Mise à jour EMSI…"
    update_laravel
    build_site
    echo "Déploiement terminé."
    ;;
  site) build_site ;;
  rollback) rollback ;;
  *)
    echo "Usage : ./deploy.sh [site|rollback]" >&2
    exit 1
    ;;
esac
