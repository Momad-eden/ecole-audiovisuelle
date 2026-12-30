# Déploiement — EMSI (Laravel + Next.js, un seul serveur)

Architecture de production : **un VPS**, **un domaine** (ex. `emsi.sn`).

```
                         ┌──────────── Nginx (HTTPS) ────────────┐
 visiteurs ──► emsi.sn ──┤ /admin, /api/v1, /livewire, /storage, ├──► PHP-FPM ─► Laravel 13 (Filament, API)
                         │ /filament, /css/filament, /js/filament│                  │
                         │ tout le reste                          ├──► Node :3000 ─► Next.js (site public)
                         └────────────────────────────────────────┘                  │
                                                                      MySQL 8.4 ◄───┘
```

Même domaine pour tout : les cookies de l'admin restent simples et il n'y a pas de CORS.
`/api/revalidate` et `/api/preview` appartiennent à Next.js (seul `/api/v1` va à Laravel).

Serveur conseillé : 4 vCPU, 8 Go de RAM, 75 Go SSD minimum (ex. OVHcloud VPS-2), Ubuntu 24.04 LTS.
Le guide pas à pas pour l'équipe (domaine .sn, serveur, e-mails) complète ce document.

## 1. Préparer le serveur

```bash
# Utilisateur de déploiement (connexion par clé SSH uniquement)
adduser emsi && usermod -aG sudo,www-data emsi
# /etc/ssh/sshd_config : PasswordAuthentication no, PermitRootLogin no ; puis systemctl restart ssh

# Pare-feu
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw enable
apt install -y fail2ban unattended-upgrades

# Mémoire d'appoint pour la compilation du site Next.js
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
```

## 2. Logiciels

- **PHP 8.4 minimum** (Symfony 8 l'exige ; Ubuntu 24.04 fournit la 8.3, d'où le dépôt ondrej/php) :
  ```bash
  add-apt-repository ppa:ondrej/php && apt update
  apt install -y php8.4-fpm php8.4-cli php8.4-mbstring php8.4-intl php8.4-gd php8.4-zip php8.4-xml php8.4-curl php8.4-mysql php8.4-bcmath
  ```
- Nginx, Certbot (`apt install -y nginx certbot python3-certbot-nginx`)
- MySQL 8.4 (dépôt officiel MySQL) ; créer la base `emsi` et l'utilisateur `emsi` (droits sur cette base seulement)
- Composer 2, Node.js 22 LTS (dépôt NodeSource)
- `ffmpeg` (formes d'onde des sons MP3/M4A/OGG ; sans lui, seuls les WAV en ont une)

`/etc/php/8.4/fpm/php.ini` : `upload_max_filesize = 60M`, `post_max_size = 64M`, puis `systemctl restart php8.4-fpm`.

## 3. Code et dépendances

```bash
sudo mkdir -p /var/www/emsi && sudo chown emsi:www-data /var/www/emsi
git clone <dépôt> /var/www/emsi && cd /var/www/emsi

composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate

# Laravel (PHP-FPM, file d'attente) écrit dans storage/ et bootstrap/cache
sudo chgrp -R www-data storage bootstrap/cache && sudo chmod -R g+ws storage bootstrap/cache
# Les fichiers créés par « emsi » (artisan, deploy.sh) restent modifiables par www-data (journaux, caches)
echo 'umask 002' >> /home/emsi/.bashrc
```

## 4. Configuration `.env` (Laravel)

```dotenv
APP_NAME=EMSI
APP_ENV=production
APP_DEBUG=false
APP_URL=https://emsi.sn

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=emsi
DB_USERNAME=emsi
DB_PASSWORD=********

QUEUE_CONNECTION=database
# Traduction anglaise automatique (DeepL API Free, gratuite) ; vide = traduction à la main dans l'admin
DEEPL_API_KEY=
SESSION_SECURE_COOKIE=true
LOG_LEVEL=warning
LOG_STACK=daily             # un journal par jour dans storage/logs, gardé 14 jours
LOG_DAILY_DAYS=14
# Personne d'astreinte : e-mail sur erreur grave, tâche de fond échouée ou file d'attente arrêtée
# (au plus un par heure et par problème ; vide = aucune alerte)
ALERT_EMAIL=technique@emsi.sn

# WhatsApp (passerelle WAHA, partie 9 bis) : décisions envoyées aussi sur WhatsApp ; vide = e-mails seulement
WAHA_URL=http://127.0.0.1:3010
WAHA_API_KEY=               # la clé donnée au conteneur WAHA (openssl rand -hex 32)
WAHA_SESSION=default

MAIL_MAILER=smtp            # accusés de réception, alertes candidatures et demandes Impact Live
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=contact@emsi.sn
MAIL_FROM_NAME="EMSI"

# Adresse PUBLIQUE du site : sert au bouton « Aperçu » de l'admin et à la régénération des pages.
# (Une adresse interne comme http://127.0.0.1:3000 casserait l'aperçu pour l'équipe.)
FRONTEND_URL=https://emsi.sn
# Secret partagé avec le site : régénération des pages, et lectures de l'API par le site exemptées de la limite de débit.
FRONTEND_REVALIDATE_SECRET=<chaîne aléatoire longue : openssl rand -hex 32>
```

`FRONTEND_URL` doit pointer vers le site Next.js de l'EMSI : c'est cette adresse que Laravel appelle pour rafraîchir le site après une publication ou une mise à niveau (`emsi:site-v4`). Si elle pointe vers un autre site (en local, un autre projet sur le port 3000 par exemple), les pages ne se rafraîchissent pas.

## 5. Nginx et HTTPS (avant la compilation du site)

Next.js interroge l'API pendant sa compilation : Laravel doit déjà répondre sur `https://emsi.sn`.

`/etc/nginx/sites-available/emsi` (puis lien dans `sites-enabled`, `nginx -t`, `systemctl reload nginx`) :

```nginx
server {
    server_name emsi.sn www.emsi.sn;
    root /var/www/emsi/public;
    client_max_body_size 60M;          # sons (50 Mo) et pièces jointes

    # HTTPS imposé par les navigateurs pendant un an (n'ajouter qu'une fois le certificat en place, voir plus bas).
    add_header Strict-Transport-Security "max-age=31536000" always;

    # Laravel : administration, API, fichiers publics, ressources Filament/Livewire
    location ~ ^/(admin|api/v1|livewire|filament|css/filament|js/filament|fonts/filament|up)(/|$) {
        try_files $uri /index.php?$query_string;
    }
    location ^~ /storage/ {
        expires 30d;
        # Fichiers envoyés : affichés, jamais exécutés comme une page (en plus du refus des SVG et HTML à l'envoi).
        # Un add_header dans un bloc location remplace ceux du serveur : HSTS est donc répété ici.
        add_header Content-Security-Policy "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox" always;
        add_header X-Content-Type-Options "nosniff" always;
        add_header Strict-Transport-Security "max-age=31536000" always;
        try_files $uri =404;
    }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    # Tout le reste : site public Next.js
    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

`sudo certbot --nginx -d emsi.sn -d www.emsi.sn` (renouvellement automatique inclus).

## 6. Base de données, fichiers, premier compte

**Première installation, base vide :**

```bash
php artisan migrate --force
php artisan db:seed --force              # contenu de référence (univers, filières, programmes, pages…)
php artisan emsi:site-v4 --home         # site des trois domaines (Centre culturel Habib Faye, EMSI, pages générales) sur le contenu de référence
php artisan storage:link
php artisan emsi:create-admin            # premier directeur (mot de passe saisi de façon masquée)
php artisan filament:assets
php artisan optimize && php artisan filament:optimize
```

**Ou reprise du contenu déjà saisi en local** (logo, pages, photos…) à la place de `db:seed` :

```bash
# Sur le poste local
php artisan emsi:hero-showcase --remove   # retire les pages d'essai des tests, si un test a été interrompu
php artisan emsi:domains-showcase --remove   # retire les pages et la formation d'essai des nouveaux blocs, idem
mysqldump --single-transaction --no-tablespaces ecole_audiovisuelle | gzip > emsi-contenu.sql.gz
tar czf emsi-medias.tgz -C storage/app public private
scp emsi-contenu.sql.gz emsi-medias.tgz emsi@<ip-du-serveur>:/tmp/

# Sur le serveur
gunzip < /tmp/emsi-contenu.sql.gz | mysql emsi
tar xzf /tmp/emsi-medias.tgz -C /var/www/emsi/storage/app
php artisan migrate --force && php artisan storage:link
```

La base locale est déjà au niveau du site des trois domaines : après ce transfert, `emsi:site-v4` n'est pas nécessaire. Sur une installation faite avec `db:seed`, lancez `php artisan migrate --force` puis `php artisan emsi:site-v4 --home` (`--home` remplace l'accueil par les trois lieux ; l'ancien reste dans l'historique).

Le premier passage de `emsi:site-v4` est noté dans les paramètres du site (repère de version). **Relancée ensuite**, la commande ne fait plus que réécrire les liens vers les anciennes adresses et compléter la page EMSI (univers, réalisations) : elle ne recrée ni les pages que l'équipe a renommées ou supprimées, ni les menus, ni les campus décochés sur une formation. `--force` reprend toute la mise à niveau (pages, menus et campus manquants) : ne l'utilisez pas une fois que l'équipe a retouché le site. Une base mise à niveau avant l'ajout du repère est reconnue (pages `/emsi` et `/centre-culturel/studio` présentes) et reçoit le repère.

Supprimer ensuite les comptes de test et vérifier ceux de l'équipe (Administration › Comptes).
À sa première connexion, le directeur configure la double authentification (application sur téléphone, codes de secours à garder en lieu sûr) ; elle est obligatoire pour la direction et la gestion. Aucun compte n'est créé par défaut. Les documents des candidats sont stockés dans `storage/app/private` (jamais publics).

## 7. Site Next.js

`frontend/.env.local` :

```dotenv
API_URL=https://emsi.sn            # l'API Laravel, via Nginx
MEDIA_URL=https://emsi.sn
NEXT_PUBLIC_SITE_URL=https://emsi.sn
REVALIDATE_SECRET=<même valeur que FRONTEND_REVALIDATE_SECRET>
```

Le site est servi depuis `/var/www/emsi/site-current`, un lien vers la dernière version compilée (`/var/www/emsi/site-releases/<date>`) : chaque mise à jour compile une version neuve pendant que l'ancienne reste en ligne (voir § 11).

Service systemd `/etc/systemd/system/emsi-web.service` :

```ini
[Unit]
Description=EMSI site public (Next.js)
After=network.target

[Service]
WorkingDirectory=/var/www/emsi/site-current
ExecStart=/usr/bin/npm run start -- --port 3000 --hostname 127.0.0.1
Restart=always
User=emsi
Environment=NODE_ENV=production

[Install]
WantedBy=multi-user.target
```

Première compilation et mise en ligne du site :

```bash
sudo systemctl daemon-reload
./deploy.sh site      # crée site-releases/<date> et le lien site-current, puis démarre emsi-web
```

## 8. File d'attente et tâches planifiées

`/etc/systemd/system/emsi-queue.service` (formes d'onde, e-mails, **traductions anglaises** — sans ce service, rien n'est traduit) :

```ini
[Unit]
Description=EMSI file d'attente Laravel
After=network.target mysql.service

[Service]
WorkingDirectory=/var/www/emsi
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
User=www-data

[Install]
WantedBy=multi-user.target
```

Crontab de `www-data` : `* * * * * cd /var/www/emsi && php artisan schedule:run >> /dev/null 2>&1`

Le planificateur lance `emsi:health` toutes les 15 minutes : tâche de fond en échec ou file d'attente arrêtée → e-mail à `ALERT_EMAIL`. Les erreurs graves du site envoient aussi un e-mail (au plus un par heure pour la même erreur).

Chaque nuit à 3 h, `emsi:purge-candidatures` efface les pièces justificatives des candidatures refusées, retirées ou supprimées, une fois passée la durée de conservation (12 mois par défaut, réglable par le directeur dans **Réglages du site → Protection des données**). Pour voir ce qui serait effacé : `php artisan emsi:purge-candidatures --dry-run`.

**Surveillance externe** (gratuite, ex. UptimeRobot) : contrôler `https://emsi.sn/up` et `https://emsi.sn/` toutes les 5 minutes, avec alerte par e-mail ou SMS. C'est elle qui prévient si le serveur entier tombe.

```bash
sudo systemctl daemon-reload && sudo systemctl enable --now emsi-web emsi-queue
```

Traduction anglaise de lancement (une fois, après avoir mis `DEEPL_API_KEY`) :

```bash
php artisan emsi:translate --dry-run   # décompte des caractères et du quota gratuit, rien n'est envoyé
php artisan emsi:translate             # met en file ; ce qui dépasse le quota du mois reprend tout seul au renouvellement
```

## 9. E-mails : enregistrements DNS

Chez le bureau d'enregistrement du domaine, en plus de `A emsi.sn → IP du serveur` et `A www → IP` :

- **MX** : ceux du fournisseur de boîtes mail (Google Workspace, Zoho…).
- **SPF** (TXT sur `emsi.sn`) : une seule ligne qui autorise les deux services, par ex. `v=spf1 include:_spf.google.com include:spf.brevo.com ~all`.
- **DKIM** : les enregistrements fournis par Brevo et par le fournisseur de boîtes mail.
- **DMARC** (TXT sur `_dmarc.emsi.sn`) : `v=DMARC1; p=none; rua=mailto:contact@emsi.sn`, à durcir en `p=quarantine` après quelques semaines.

## 9 bis. WhatsApp (passerelle WAHA)

Les candidats reçoivent leurs décisions (entretien, acceptation, liste d'attente, refus) par e-mail **et sur WhatsApp**. WhatsApp passe par **WAHA**, installé sur le serveur et relié au téléphone de l'école par un QR code, comme WhatsApp Web. Ce n'est pas l'API officielle de Meta : WhatsApp peut bloquer un numéro qui envoie beaucoup de messages automatiques. Prenez donc **un numéro réservé à l'école** (une puce dédiée), jamais un numéro personnel. Sans WAHA, tout fonctionne et seuls les e-mails partent.

```bash
sudo apt install -y docker.io
openssl rand -hex 32        # clé à recopier dans WAHA_API_KEY du .env
sudo docker run -d --name waha --restart unless-stopped \
  -p 127.0.0.1:3010:3000 --memory 1g --cpus 1 \
  -e WAHA_API_KEY=la_cle_ci_dessus -e WHATSAPP_DEFAULT_ENGINE=GOWS \
  -e WAHA_DASHBOARD_ENABLED=false -e WHATSAPP_SWAGGER_ENABLED=false -e WAHA_LOG_LEVEL=warn \
  -v waha-sessions:/app/.sessions \
  devlikeapro/waha:gows-2026.11.1
php artisan config:cache    # après avoir mis WAHA_URL et WAHA_API_KEY dans .env
```

- WAHA n'écoute que sur `127.0.0.1` : il n'est jamais joignable depuis Internet (rien à ouvrir dans le pare-feu, rien à ajouter dans Nginx).
- Relier le numéro : le directeur ouvre **Administration › WhatsApp** dans l'admin, clique « Relier un numéro » et scanne le QR code avec le téléphone de l'école (WhatsApp › Appareils connectés). Le bouton « Envoyer un message d'essai » vérifie l'envoi.
- La liaison est gardée dans le volume `waha-sessions` (redémarrages compris). Mise à jour : `sudo docker pull` de la nouvelle version, puis `docker rm -f waha` et la même commande `docker run` (le volume garde la liaison).
- Un envoi en échec est réessayé par la file d'attente puis signalé à `ALERT_EMAIL` ; il n'annule jamais la décision ni l'e-mail.

## 10. Sauvegardes (quotidiennes)

```bash
# /etc/cron.daily/emsi-backup
mysqldump --single-transaction emsi | gzip > /var/backups/emsi/db-$(date +%F).sql.gz
tar czf /var/backups/emsi/files-$(date +%F).tgz -C /var/www/emsi storage/app
find /var/backups/emsi -mtime +30 -delete
```

Copier ensuite `/var/backups/emsi` hors du serveur (ex. `rclone sync` vers un stockage objet). Les sauvegardes automatiques de l'hébergeur ne suffisent pas : elles sont dans le même centre de données. Tester une restauration avant l'ouverture, puis chaque trimestre, dans une base temporaire :

```bash
mysql -e "CREATE DATABASE emsi_restore"
gunzip -c /var/backups/emsi/db-AAAA-MM-JJ.sql.gz | mysql emsi_restore
mysql -e "SELECT COUNT(*) FROM emsi_restore.applications; SELECT COUNT(*) FROM emsi_restore.cash_transactions"
mysql -e "DROP DATABASE emsi_restore"
tar tzf /var/backups/emsi/files-AAAA-MM-JJ.tgz | head    # les fichiers sont lisibles
```

## 11. Mise à jour

`./deploy.sh` depuis `/var/www/emsi` :

1. Laravel passe en maintenance quelques secondes (`git pull`, dépendances, migrations, caches, file d'attente), puis revient en ligne.
2. Le site est compilé dans un dossier neuf `site-releases/<date>` pendant que la version en ligne continue de servir.
3. Le lien `site-current` bascule vers la nouvelle version, puis `emsi-web` redémarre (2 à 3 secondes).

Si la compilation échoue, la version en ligne reste en place et le message l'indique. Les trois dernières versions sont gardées.

- **Revenir à la version précédente du site** : `./deploy.sh rollback` (relancé, il remonte d'une version à chaque fois).
- **Première installation** : `./deploy.sh site` compile et met en ligne le site seul (§ 7).
- **Revenir en arrière côté Laravel** : `git checkout <commit précédent>`, puis `composer install --no-dev` et `php artisan optimize`. N'annulez une migration (`php artisan migrate:rollback --step=1`) qu'après une sauvegarde de la base (§ 10).

Pour une base installée avant ces versions : `php artisan migrate`, puis `php artisan emsi:mise-a-niveau --home`. Cette commande enchaîne les mises à niveau nécessaires (`emsi:site-v2`, `emsi:impact-live`, `emsi:site-v3`, `emsi:site-v4`) ; toutes sont relançables sans perte. Relancée sur une base déjà à jour, elle ne refait que les liens et la page EMSI (voir § 6). Elle finit par `emsi:mediatheque`, qui inscrit dans la médiathèque les fichiers déjà présents dans `storage/app/public` (utile après le transfert de `storage/app` local ; le planificateur la relance aussi chaque nuit).

Pour mettre en avant le campus de Dakar : `php artisan emsi:campus-dakar`. La commande prépare en **brouillon** la page du campus et un bloc « Campus à la une » sur l'accueil, à relire puis publier depuis l'admin.

## 12. Vérifications après déploiement

- `https://emsi.sn/up` répond 200 ; `https://emsi.sn/admin` affiche la connexion.
- Publier une actualité dans l'admin : elle apparaît immédiatement sur le site.
- Bouton **Aperçu** d'une page dans l'admin : l'aperçu s'ouvre sur `https://emsi.sn/apercu`.
- Déposer une candidature de test avec une pièce jointe, puis la retrouver dans Scolarité › Candidatures ; l'e-mail d'alerte arrive.
- Envoyer une demande de devis Impact Live de test.
- `APP_DEBUG=false` : une erreur n'affiche jamais de trace technique.
- Le directeur se connecte : la double authentification est demandée.
- `php artisan emsi:health` affiche « Tout va bien. » ; alerte d'essai : `php artisan tinker --execute="report(new RuntimeException('Essai d alerte'))"`, l'e-mail arrive à `ALERT_EMAIL`.
- `curl -sI https://emsi.sn | grep -i strict-transport` répond ; une image de `/storage` porte l'en-tête `Content-Security-Policy … sandbox`.
- Un essai de restauration de la sauvegarde a réussi (§ 10).
