# CLAUDE.md — Projet EMSI Dakar (école-audiovisuelle)

> Mémoire projet pour l'agent Claude (Antigravity IDE). À lire intégralement avant toute action.

## 1. Contexte

- **Client** : EMSI — École des Métiers du Son et de l'Image, Dakar.
- **Projet porté** : programme intégré EMSI × Grand Théâtre National Doudou Ndiaye Coumba Rose
  - **Volet 1** — Perfectionnement intensif (40 jeunes, 3 mois, sept.–nov. 2026)
  - **Volet 2** — Cycle BTS par la VAE (60 jeunes, 9 mois, démarrage 2027)
  - 5 filières : Son, Technicien Lumière, Régie Générale Spectacle, Infographie & Création Numérique, Cadrage Sportif & Régie Vidéo
  - Document source : `Copie de PROJET_EMSI_DAKAR_GRAND_THEATRE_FESTIVALS_EVENEMENTS.pdf` (racine du repo) = **référence de contenu**.
- **Écosystème** (depuis le 27/09/2026) : fondé par Boubacar Tall, ingénieur du son sénégalais basé à Saint-Louis : l'EMSI (campus de Dakar au Grand Théâtre et de Saint-Louis, mêmes formations), **Impact Live Studio** (studio d'enregistrement) et l'**Centre culturel Habib Faye** (centre culturel privé), réunis dans la Centre culturel Habib Faye. **Impact Live Events** (location de sono, lumières, podiums) est **retiré du site** (décision du 29/09/2026) ; ses données restent en base. Specs : `docs/superpowers/specs/2026-09-27-impact-live-design.md` puis `2026-09-29-trois-domaines-design.md`.
- **Développeur / décideur** : Momar Diop (Halal Techno).

## 2. Objectif de la refonte

1. Corriger les incohérences (contenu, données, logique métier, sécurité).
2. Refaire un **espace admin** professionnel et cohérent.
3. Migrer le **frontend vers Next.js** (App Router, TypeScript). Laravel devient une **API**.
4. Mieux présenter l'école sur le site public.

## 2 bis. Principes directeurs (décisions de Momar — non négociables)

### A. La plateforme = trois domaines (décision du 29/09/2026, remplace « la plateforme = l'école »)
- Le site présente **trois domaines** : la **Centre culturel Habib Faye** (avec Impact Live Studio : agenda, espaces à louer, studio), l'**EMSI** (campus de Dakar et de Saint-Louis, mêmes formations, disponibilité par campus) et des **pages générales pour les financeurs** (mission, partenaires, soutenir, presse).
- Le **Grand Théâtre National Doudou Ndiaye Coumba Rose est un partenaire** qui accueille le campus de Dakar ; ce n'est pas un domaine.
- Le projet EMSI × Grand Théâtre (Volet 1 + BTS par la VAE) s'adresse à des **professionnels** ; il vit dans sa rubrique `/emsi/professionnels` et ne domine ni l'accueil ni le menu.
- Navigation principale : **Accueil · Centre culturel Habib Faye ▾ · EMSI ▾ · Candidater** (sous-menus au clic et au clavier, accordéon sur téléphone, fil d'Ariane et sous-navigation de domaine). L'accueil commence par le triptyque « Nos trois lieux ».
- **Site bilingue (R2)** : français à la racine, anglais sous `/en/…` aux mêmes chemins, sélecteur FR · EN, jamais de redirection automatique selon la langue du navigateur. L'anglais est proposé par **DeepL API Free** (aucun service payant, garde-fou à 95 % du quota mensuel) et **relu par l'équipe** dans l'onglet « Anglais » de chaque fiche ; sans clé DeepL, tout reste utilisable (saisie manuelle, repli français). Une traduction relue n'est jamais écrasée tant que son texte français n'a pas changé (suivi texte par texte pour les blocs, listes et référencement). L'admin reste en français.
- Les anciennes adresses (`/formations`, `/studio`, `/ecole`, `/agenda`, `/events`, `/musee`, `/demande`…) sont redirigées en une fois vers les nouvelles.

### B. Tout est administrable par un non-informaticien
- **Aucun contenu visible ne doit nécessiter de modifier du code** : textes, images, vidéos, sons, menus, pied de page, blocs de l'accueil, chiffres clés, FAQ, SEO, coordonnées, réseaux sociaux, couleurs d'accent des « univers ».
- Pages construites par **blocs (sections) réorganisables** depuis l'admin (glisser-déposer), à partir d'une bibliothèque de blocs prédéfinis et testés (héros, texte + image, galerie, lecteur audio, vidéo, chiffres clés, citation, appel à l'action, liste de formations, etc.). Pas d'éditeur HTML libre.
- **Médiathèque** centrale (images, vidéos, fichiers audio, PDF) avec recadrage, texte alternatif, crédits.
- **Brouillon / aperçu / publication** pour chaque contenu, historique des versions, restauration.
- Mise en forme « comme un traitement de texte » mais **guidée** (décision de Momar, 27/09/2026) : polices, tailles et couleurs choisies dans des listes fermées (`app/Filament/Support/RichText`), jamais de style libre.
- Interface admin en français simple, sans jargon technique (« Publier », « Masquer du site », pas « is_active »), aides contextuelles, messages de confirmation clairs, impossibilité de casser la mise en page (champs limités, formats imposés, compression automatique des médias).
- Critère de recette : **une personne de l'administration de l'école, sans formation technique, doit pouvoir réaliser seule** : publier une actualité, ajouter une réalisation d'étudiant, modifier la page d'accueil, ouvrir une session de candidature, traiter une candidature, encaisser un paiement.

### C. Le site public est une œuvre visuelle au service du choix de l'école
- **Objectif premier** : faire découvrir l'EMSI et ses formations, et donner envie de la **choisir** (précision de Momar du 27/09/2026 : le « musée » était une image pour dire « beau comme un musée », pas une arborescence).
- Le site doit **faire ressentir l'art du son, de la lumière et de l'image** et être à la hauteur d'une école installée au **Grand Théâtre National Doudou Ndiaye Coumba Rose**, équipée de matériel de dernière génération : une œuvre qui attire l'œil, pas une plaquette institutionnelle.
- Organisation en **univers** (disciplines) : Son · Image (vidéo & photo) · Infographie & design · Scène (régie & lumière) · Cinéma (bientôt). Chaque univers présente ses filières, ce qu'on y apprend, les métiers, les formations et les **réalisations** des étudiants (fiche : médias, **audio avec forme d'onde**, crédits, filière, promotion, matériel, récit de création).
- Direction artistique **« Plein feux »** (spec : `docs/superpowers/specs/2026-09-27-site-public-v2-design.md`) : scène dans le noir qui s'allume au défilement, couleurs du logo (orange projecteur, violet), une lumière par univers, titres Archivo étendus, signatures animées en SVG. Toujours **lisible et performant** : `prefers-reduced-motion` respecté, animations suspendues hors écran, aucun son en lecture automatique.
- Navigation simple : Accueil · Centre culturel Habib Faye ▾ · EMSI ▾ · Candidater ; le CTA « Candidater » est toujours visible.

## 3. Architecture en place (depuis le 27/09/2026)

| Couche | Choix |
|---|---|
| Administration | **Filament 5** dans Laravel (`/admin`), rôles appliqués par des **Policies** (`app/Policies`) |
| Backend / API | Laravel 13 ; API publique en lecture seule `/api/v1/public` (+ dépôt de candidature, contact) |
| Base de données | **MySQL 8.4** (PostgreSQL écarté : aucun bénéfice décisif pour ce projet) |
| Site public | **Next.js 16** (App Router, TypeScript strict, Tailwind 4) dans `frontend/`, direction artistique « Plein feux » |
| Données du site | `fetch` serveur étiqueté `content`, régénéré par Laravel à chaque publication (`FrontendRevalidator`) |
| Formulaires publics | react-hook-form + zod côté Next ; FormRequest Laravel font foi |

Comptabilité : **une caisse par campus** (`place_id`, code DKR/STL dans la numérotation, soldes, clôtures et exports séparés) ; personnel rattachable à un campus (`users.place_id`, requêtes et Policies filtrées via `BelongsToCampus`).

Impact Live : lieux (`places`), services à prix « à partir de », matériel à louer et packs, agenda et références, demandes de devis/réservation (`BookingWorkflow` : nouvelle → devis envoyé → confirmée → réalisée / annulée), rôle `commercial`.

Trois domaines : chaque page porte un domaine (`domain` : `general`, `maison`, `emsi`, `studio` ; déduit de l'adresse dans l'admin, modifiable) et un parent ; les menus ont des sous-menus (`menu_items.parent_id`) ; formations et sessions ont une **disponibilité par campus** (table `place_program`, « Disponible à » / « Campus »). Blocs ajoutés : `domains` (Nos trois lieux), `campus_programs` (formations de ce campus), documents à télécharger, `support_form` (Nous soutenir, messages de type soutien/partenariat).

Domaine : filières → programmes (école / professionnels) → sessions → offres ; candidatures (`ApplicationWorkflow`) → étudiants → inscriptions ; caisse inaltérable (`CashRegister` : contre-écritures, clôtures). Univers (table `rooms`) → filières ; réalisations (`artworks`) et expositions. Contenu : pages à blocs (brouillon → publication → révisions), actualités, FAQ, menus, redirections ; médiathèque centrale (`media_assets`, `MediaLibrary` : chaque fichier du disque public inscrit à l'envoi, description et crédit repris par `Media::image`, suppression refusée tant qu'un contenu l'utilise, `MediaPicker` « Choisir dans la médiathèque » sur les champs d'image).

## 4. Méthode de travail

- Les phases de `docs/refonte/` ne sont plus suivies (décision de Momar) : ces documents restent comme historique de l'audit et de la conception.
- Branche de travail dédiée, commits petits et explicites, TDD pour toute logique métier.
- Ne jamais toucher à `.env`, ni supprimer de données, ni lancer `migrate:fresh` sur une base contenant des données réelles sans accord.
- Toute migration de schéma est **réversible** (`down()` correct) et accompagnée d'un test.
- Tests sur SQLite **et** MySQL (`composer test:mysql`) avant tout jalon.

## 5. Skills

Des skills sont installées dans l'environnement de l'agent.
1. **Au début de chaque session : lister les skills disponibles** et indiquer lesquelles seront utilisées pour la tâche en cours et pourquoi.
2. Les utiliser systématiquement quand elles couvrent la tâche (ex. : design frontend / UI, Next.js, Laravel, tests, revue de code, sécurité, génération de documents, diagrammes).
3. Si une skill contredit ce fichier, **ce fichier prime** ; signaler le conflit.

## 6. Conventions

- Langue de l'interface et du contenu : **français**. Code (noms de variables, classes) : anglais.
- Monnaie : **FCFA (XOF)**, format `1 250 000 FCFA`, sans décimales à l'affichage.
- Téléphones : format sénégalais `+221 7X XXX XX XX`.
- Valeurs d'enum stockées en base : **snake_case ASCII** (`enrolled`, `graduated`…) ; libellés FR uniquement côté présentation.
- Un seul référentiel de genre : `male` / `female` (plus de mélange `M/F` vs `Homme/Femme`).
- Montants : colonnes `bigInteger` en FCFA entiers (pas de `decimal`).
- Rôles : `directeur`, `gestionnaire`, `secretaire`, `communication` — autorisations via **Policies/Gates**, pas seulement du middleware de routes.
- Qualité : `pint` (PHP), ESLint + Prettier (TS), tests Feature Laravel + tests e2e Playwright sur les parcours clés (candidature, connexion, encaissement).
- Accessibilité (WCAG AA), performances (Lighthouse ≥ 90 sur le public), SEO (metadata, sitemap, OpenGraph, JSON-LD `EducationalOrganization`).

## 7. Commandes utiles

```bash
# Backend
composer install && php artisan migrate && php artisan db:seed
php artisan test                 # SQLite en mémoire (rapide)
composer test:mysql              # même suite sur MySQL 8.4 (conteneur Docker jetable, port 33306)
php artisan emsi:create-admin    # créer un compte (aucun compte par défaut)
php artisan emsi:mise-a-niveau [--home]  # met une base existante au niveau du site actuel (enchaîne site-v2, impact-live, site-v3, site-v4 si besoin)
php artisan emsi:campus-dakar [--force]  # mise en avant du campus de Dakar en BROUILLON (page du campus, « Campus à la une » sur l'accueil) ; corrige un campus sans code de caisse
php artisan emsi:site-v2         # mettre à niveau une base existante vers le site « Plein feux » (relançable)
php artisan emsi:impact-live     # ajouter Impact Live et le campus de Saint-Louis à une base existante (relançable)
php artisan emsi:site-v3         # page L'École à deux campus, chiffres clés et agenda sur l'accueil (relançable)
php artisan emsi:site-v4 [--home] [--force]  # site des trois domaines : adresses, menus, pied de page, pages à compléter ; --home remplace l'accueil. Premier passage noté (settings.site_version = 4) : relancée, elle ne refait que les liens et la page EMSI ; --force reprend tout
php artisan emsi:domains-showcase  # pages d'essai des nouveaux blocs pour Playwright (--remove pour les retirer ; créées et supprimées par les tests)
php artisan emsi:accueil-brouillon [--force]  # nouvelle page d'accueil (film, vitrine, soutien…) écrite en BROUILLON seulement ; refuse d'écraser un brouillon en cours sans --force
php artisan emsi:pages-a-completer [--force]  # textes « À compléter » remplacés en BROUILLON (mission, presse, Saint-Louis, Centre culturel…), Impact Live Events retiré de la page EMSI ; refuse d'écraser un brouillon en cours sans --force
php artisan emsi:mediatheque     # inscrit dans la médiathèque les fichiers déjà présents sur le disque public (relançable ; aussi chaque nuit et dans emsi:mise-a-niveau)
php artisan emsi:translate [--model=] [--dry-run] [--force]  # traduction anglaise de lancement (DeepL gratuit) : décompte des caractères et du quota, puis mise en file ; ce qui dépasse le quota reprend tout seul au renouvellement
./vendor/bin/pint

# Tout lancer en local (Laravel :8000, file d'attente, site :3000 — ou :3001 si le port est pris ; FRONTEND_URL doit pointer dessus)
composer dev

# Frontend seul
cd frontend && npm install && npm run dev
npm run lint && npm run build
```

## 8. État du projet (au 01/10/2026)

- **Code terminé** : PR #1 à #9 fusionnées dans `main` (site « Plein feux » avec thème clair, univers, Impact Live, deux campus et deux caisses, héros « Œuvre d'art » avec son, choix des liens dans l'admin, titres lisibles quelle que soit la couleur, guide de déploiement corrigé, PHP 8.4 minimum). Suites vertes : 104 tests Laravel (SQLite et MySQL), 6 tests unitaires (`npm test`), 26 parcours Playwright.
- **Héros (branche `feat/heros-projection-studio-cinema`, 29/09/2026)** : nouvelles mises en page *Projection* (photo de fond, rubans, poursuite) et *Cinéma* (diaporama et chiffres clés) ; *Studio* refait (points posés sur le matériel dans l'admin via `HotspotPicker`, 1 à 3 morceaux à écouter). *Œuvre d'art* inchangée. Les héros sur photo gardent une palette de nuit en thème clair (`.scene-dark`). Pages d'essai e2e : `php artisan emsi:hero-showcase` (créées puis supprimées par Playwright, jamais par `db:seed`). Suites : 116 tests Laravel (SQLite et MySQL), 12 tests unitaires, 44 parcours Playwright (le serveur local de l'EMSI tourne sur le port 3001 : `E2E_BASE_URL=http://localhost:3001 npm run e2e`). Suite de la demande de Momar : 2. style des titres et textes dans l'admin, 4. passe visuelle, 3. paiement mensuel des étudiants.
- **Trois domaines (R1, branche `feat/trois-domaines`, 30/09/2026)** : terminé et vérifié en local (`emsi:site-v4 --home` appliqué à la base locale). Suites : 231 tests Laravel (SQLite et MySQL), 40 tests unitaires (`npm test`), 88 parcours Playwright (bureau et téléphone ; 8 ignorés selon l'écran ou les données). Suite : **R2 site bilingue FR/EN**, puis 2. style des titres, 3. paiement mensuel. Restes connus : **photos du Centre culturel à fournir** (puis un héros Cinéma sur l'accueil), textes « À compléter » à remplacer dans l'admin (agenda, espaces, campus, mission, partenaires, soutenir, presse), relancer `php artisan migrate` puis `emsi:site-v4` sur la base locale pour poser le repère de version et compléter la page EMSI (univers, réalisations ; `/univers` → `/emsi#univers`).
- **Site bilingue (R2, branche `feat/bilingue`, 01/10/2026)** : table `translations` (suivi par texte, statuts « Traduction automatique » / « Relue » / « Échec »), traduction DeepL gratuite en file d'attente à chaque publication, onglet « Anglais » et liste « Traductions à relire » dans l'admin, API `?locale=en`, site sous `[locale]` avec dictionnaires typés, sélecteur FR · EN et référencement bilingue (hreflang, plan du site, JSON-LD). Migrations R2 appliquées à la base locale. À faire par l'école : créer un compte **DeepL API Free**, mettre `DEEPL_API_KEY` dans `.env`, puis `php artisan emsi:translate` ; relire les traductions. Ensuite : 2. style des titres, 3. paiement mensuel.
- **Audit du 08/12/2026** (rapport Claude Docs, validé par Momar) : 28 problèmes classés, feuille de route en 4 étapes. **Étape 1 (branche `fix/etape-1-mise-en-ligne`)** : dépendances à jour (aucun avis composer/npm), le site Next.js exempté de la limite de débit de l'API par l'en-tête `X-Frontend-Secret` (secret de revalidation), double authentification Filament obligatoire pour directeur et gestionnaire (`RequireManagementTwoFactor`), alertes `ALERT_EMAIL` (`OpsAlerter`, `emsi:health` toutes les 15 min), alertes à l'équipe pour candidatures/contacts/soutien (`NewSubmission`), envois de formulaires robustes (`frontend/src/lib/submit.ts`, 50 Mo au total), règle `safe_upload` (ni SVG ni HTML), HSTS + CSP en mode rapport. Suites de l'étape 1 : 411 tests Laravel (SQLite et MySQL).
- **Étape 2 de l'audit (branche `feat/etape-2-premier-mois`, partie de l'étape 1)** :
  - Candidats : e-mail au candidat à chaque décision (`ApplicationDecision`, textes dans Réglages du site › E-mails aux candidats).
  - Conservation des données : pièces effacées après `settings.retention_months` (12 par défaut) par `emsi:purge-candidatures`, chaque nuit.
  - Téléphones : format unique `+221 7X XXX XX XX` (cast `PhoneNumber`, migration des numéros existants) ; dédoublonnage des étudiants plus fiable, campus mis à jour à l'inscription.
  - Caisse : opérations verrouillées une par une (`CashRegister::lockRegister`).
  - Sécurité : limites 20 / 10 min par adresse et 5 par téléphone, `Password::defaults()` à 10 caractères, `perPage` borné, chiffres et restauration filtrés par campus.
  - Divers : vidéos limitées à 20 Mo, erreurs des champs reliées par `aria-describedby`, brouillon de candidature gardé 7 jours et effaçable.
  - Déploiement : `deploy.sh` compile le site dans `site-releases/<date>`, bascule `site-current`, `./deploy.sh rollback`.
  - CI : `composer audit`, `npm audit`, Dependabot, et parcours Playwright sur une base de démonstration (`migrate --seed` puis `emsi:site-v4 --home`) : 136 réussis, 14 ignorés selon l'écran.
  - Migrations appliquées à la base locale (aucun numéro modifié). Suites : 425 tests Laravel, 83 tests unitaires.
- **Campus de Dakar mis en avant et fin de l'audit (branche `feat/campus-dakar`, partie de l'étape 2, 29/12/2026)** :
  - Bloc « Campus à la une » (`campus_spotlight`) : la ville en grand, poursuite qui s'allume une fois, accroche et points forts du lieu, chiffres clés et formations du campus.
  - Bloc « Nos campus » : le premier campus (ordre de Administration › Lieux, Dakar) en grand ; option « Cartes de même taille ».
  - `emsi:campus-dakar` : page Dakar complète et « Campus à la une » sur l'accueil, en **brouillon** (lancée sur la base locale : à relire puis publier dans l'admin). Le code de caisse est obligatoire pour un campus (STL donné à Saint-Louis).
  - JSON-LD : campus listés, Dakar en premier.
  - Audit : A2 (ligne de lumière pendant la navigation via `useLinkStatus` ; pas de `loading.tsx`, qui faisait répondre 200 aux pages inconnues), P5 (Inter retirée, texte en Archivo), Q1 (restes Vite retirés, `emsi:mise-a-niveau`), Q2 (`ApiContractTest`). P2 écarté : l'API `site`, relue par chaque page, dépend de presque tous les contenus. **Reste F3** (médiathèque centrale, 4 à 6 jours), à décider à part.
  - Suites : 435 tests Laravel (SQLite et MySQL), 84 tests unitaires, 138 parcours Playwright sur base de démonstration (14 ignorés selon l'écran).
- **WhatsApp par WAHA (branche `feat/whatsapp-waha`, 30/12/2026)** : chaque décision envoyée au candidat par e-mail part aussi sur WhatsApp (même texte, numéro WhatsApp sinon téléphone) par la passerelle WAHA du serveur (`App\Services\Waha`, canal `whatsapp`, `WAHA_URL`/`WAHA_API_KEY`/`WAHA_SESSION`) ; réglage « Envoyer aussi ces messages sur WhatsApp » et page Administration › WhatsApp (QR code, essai, délier) pour le directeur ; installation : `DEPLOYMENT.md` § 9 bis. Sans WAHA, e-mails seulement. Suites : 444 tests Laravel (SQLite et MySQL).
- **Médiathèque centrale (F3, branche `feat/mediatheque`, 30/12/2026)** : dernier point de l'audit. PR #15 (étapes 1 et 2, campus de Dakar, WhatsApp) fusionnée le 30/12/2026.
- **Pages et photos (branche `fix/pages-et-photos`, 30/12/2026)** : revue du site public (52 pages sans erreur ni débordement) ; `emsi:pages-a-completer` lancée sur la base locale (brouillons à relire et publier) ; chiffres clés sur une ligne, campus sans formation avec liens utiles, grilles à deux formations sur deux colonnes ; photos d'étudiants déplacées vers le disque privé (migration réversible).
- **Prochaine étape — mise en ligne** : l'EMSI réserve `emsi.sn` (bureau d'enregistrement accrédité NIC Sénégal) et commande un OVHcloud VPS-2 (Ubuntu 24.04). Ensuite installation selon `DEPLOYMENT.md`, en **transférant la base et `storage/app` locales** (le contenu y est déjà saisi, déjà mis à niveau), pas en repartant d'un `db:seed` ; sur un `db:seed`, lancer `migrate` puis `emsi:site-v4 --home`.
- **Attendu de l'école** : photos, tarifs du studio, matériel à louer, dates de rentrée, coordonnées des quatre lieux, mentions légales, comptes de l'équipe, boîtes mail.
- **Documents** : présentation du site à Boubacar Tall et guide de mise en ligne (domaine, serveur, e-mails, budget), publiés comme pages privées claude.ai ; guide de l'équipe `docs/GUIDE-ADMIN.md`.
- **Restes techniques** : le parcours e2e de l'accueil dépend du contenu de la base locale (les fichiers Vite hérités de la racine sont retirés ; `package.json` racine ne garde que `concurrently`).
- **Circuit de livraison** : branche dédiée → suites vertes → accord de Momar → push, PR, CI verte, fusion. Momar modifie souvent le contenu dans l'admin local : ne pas réécrire une page en base qu'il vient de modifier.
