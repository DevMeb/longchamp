# Squelette applicatif Laravel (« laravel-socle ») — conception

Date : 09/11/2026. Auteur : Claude, avec Mehdi (DevMeb).

## 1. Intention

Mehdi crée des sites vitrines et des applications web pour ses clients, tous déployés sur son VPS IONOS derrière un reverse proxy nginx partagé. Chaque projet a jusqu'ici reconstruit le même socle technique, et une partie notable du temps de MBK ISOLATION y est passée (Inertia v3, Tailwind v4, réglages derrière le proxy, langue française, SEO côté serveur, déploiement). Plusieurs de ces réglages ont causé un bug ou un incident avant d'être corrects.

Le squelette est un **dépôt GitHub privé de type « template »** qui porte ce socle, validé en production, **sans identité visuelle ni métier**. Le prochain projet (Mehdi ne sait pas encore si ce sera une vitrine ou une application) part de là et commence directement par le métier et l'identité.

**Mode d'emploi voulu par Mehdi** : il ouvre une nouvelle session Claude Code et dit « nouveau projet X, site vitrine » ou « nouvelle appli Y ». Claude suit un guide écrit dans le squelette. Aucun outil interactif n'est demandé.

**Succès** : dans une nouvelle session, Claude transforme le squelette en projet nommé, tests et CI verts, site qui tourne en local, en suivant le guide sans improviser ; les pièges connus (voir §4) ne peuvent plus se reproduire.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Socle commun aux vitrines et aux applications (§4).
- Pages légales (mentions légales, confidentialité) alimentées par un fichier de config unique (§5).
- Formulaire de contact générique, chemin mail + file d'attente déjà éprouvé (§6).
- Emplacement « statistiques » désactivé par défaut (§7).
- Brique « comptes / admin » optionnelle, retirable proprement pour une vitrine (§8).
- Guide de démarrage destiné à Claude (§9) et CLAUDE.md global qui y renvoie.

**Non-objectifs**
- Identité visuelle (palette, typographie, logo) : chaque client a la sienne.
- Modules métier (devis, réalisations, recettes…).
- Inscription publique, mot de passe oublié en libre-service, rôles : l'accès admin est réservé à Mehdi et à son client.
- Outil de statistiques lui-même (Umami/Matomo sur le VPS) : projet séparé, fait après.
- Paquets « au cas où » (Breeze, Spatie, Filament…).
- Reprise des anciens projets (SPA vue-router + API Sanctum + Pinia : SoBoothParis, HotelLongchamps, Recettes, ProMeb) : approche abandonnée, ils ne servent pas de modèle (sauf l'usage des policies de ProMeb).

**Anti-objectifs (ce qui en ferait un échec même s'il fonctionne)**
- Un squelette au design reconnaissable que les projets gardent par défaut (sites qui se ressemblent).
- Un retrait de la brique admin qui laisse des traces (routes, imports, tests orphelins, migrations inutiles).
- Un squelette qui vieillit sans le savoir (versions figées depuis des mois, CI rouge découverte au moment de démarrer un projet).
- Des pages légales qui partent en ligne avec des champs vides.

## 3. Contraintes

- Stack et règles du CLAUDE.md global de Mehdi (`~/.claude/CLAUDE.md`), notamment : Laravel 13, PHP ≥ 8.4.27 (tag exact + garde de build), Inertia v3, Vue 3 `<script setup>`, Tailwind v4 (`@theme`), MySQL 8.4 en prod, tags d'images exacts, code rangé par domaine (`app/{Module}/…`), validation dans les Form Requests avec `attributes()` en français, policies pour l'autorisation, `throttle` sur les formulaires publics, polices auto-hébergées, contrastes WCAG AA mesurés.
- PHP local via `~/.local/bin/dphp` uniquement ; `npm run build` avant les tests de pages Inertia.
- Versions : les plus récentes **au moment de la construction** (Laravel 13.x, inertia-laravel / @inertiajs/vue3 v3.x, Tailwind 4.x, Vite…), vérifiées dans la doc officielle avant d'écrire la mise en place (règle « recherche documentaire » du CLAUDE.md).
- Dossier des pages Inertia : `resources/js/pages` (minuscule, défaut d'inertia-laravel), comme le prévoit le CLAUDE.md — MBK utilise `Pages` et ne doit pas être copié sur ce point.
- Commandes données à Mehdi : sans `set -e`, avec le résultat attendu (règle du CLAUDE.md).

## 4. Socle commun

Extrait de MBK ISOLATION (`~/DevMeb/MbkClimax`, en production, tests verts), en retirant tout ce qui est propre à MBK (modules `Quotes`, `Showcase`, composants `brand/` et `showcase/`, palette marine/accent, police Barlow, assets de marque, seeders de contenu, tests de marque).

- **Back-end** : `trustProxies(at: '*')`, `SESSION_SECURE_COOKIE`, `LOG_CHANNEL=stderr` dans l'exemple de prod ; locale `fr` par défaut dans `config/app.php` + `lang/fr/validation.php` ; `HandleInertiaRequests` partageant le minimum (flash, nom du site, infos entreprise utiles au pied de page) ; pages d'erreur 404/500 Inertia (`Errors/NotFound`, `Errors/ServerError`).
- **SEO** : meta description et Open Graph rendues par le serveur dans `app.blade.php` (`data-inertia` + `head-key` côté Vue), image de partage par défaut à fournir par projet.
- **Front** : `layouts/PublicLayout.vue`, `components/layout/{Header,Footer}.vue` (lien d'évitement, focus visible, navigation clavier, menu mobile), `components/ui/{Button,Input,Select,Textarea,Toast}.vue` (champs avec `inheritAttrs: false` + `v-bind="$attrs"`), pages `Home` et une page d'exemple ; états de chargement/erreur/vide sur ce qui en a.
- **Thème neutre** : `@theme` avec des jetons nommés de façon générique (`primary-*`, `secondary-*`, `neutre-*`, polices, rayons), volontairement sobres et visiblement « à remplacer » ; une seule police auto-hébergée via `@fontsource`. Le guide impose de les remplacer par l'identité du client.
- **Outils qualité** : Pint, `scripts/check-contrast.mjs` (contrastes mesurés), `scripts/screenshots.sh` (captures + chevauchements à plusieurs largeurs) si Mehdi les réutilise tels quels.
- **Déploiement** : Dockerfile 4 stages, `.dockerignore`, `docker-compose.prod.yml` (app/web/queue/db), `deploy.sh`, `scripts/smoke-test-deploy.sh`, `.github/workflows/{ci,deploy}.yml`, `deploy/proxy/longchamp.devmeb.com.conf`, `deploy/README.md`, `.env.production.example` — repris de `~/.claude/templates/laravel-docker/` (à jour au 09/11/2026), avec ses repères `longchamp`, `lgc`, `longchamp`, `longchamp.devmeb.com`, `Le Longchamp`.
- **Tests génériques conservés ou adaptés** : locale par défaut, pages d'erreur, meta SEO, rendu des pages publiques avec leurs props, formulaire de contact, pages légales, emplacement statistiques, brique admin.

## 5. Pages légales

- Routes `/mentions-legales` et `/confidentialite`, liens dans le pied de page.
- Toutes les données viennent de `config/company.php` (variables d'environnement) : raison sociale, forme juridique, capital, adresse, SIRET, RCS, n° TVA, directeur de la publication, e-mail et téléphone de contact. L'hébergeur (IONOS) a des valeurs par défaut dans la config.
- La politique de confidentialité décrit ce que le socle collecte réellement : données du formulaire de contact (finalité, durée de conservation, destinataire), cookies techniques (session, CSRF), et la mesure d'audience **uniquement si l'emplacement statistiques est activé** (§7).
- Un champ obligatoire vide ne doit pas pouvoir partir en ligne sans qu'on le voie : le moyen (contrôle dans `deploy.sh`/smoke test, commande artisan, test) est laissé au constructeur, mais il doit faire échouer ou alerter avant la mise en production.
- Les textes sont des modèles à faire relire par le client ; le guide le rappelle.
- Ces pages serviront aussi à MBK (mentions légales encore manquantes). Le report dans MBK est **un chantier séparé, après le squelette** (choix de Claude : il faut d'abord les vraies informations de l'entreprise, et MBK est en production avec CD) ; il ne fait pas partie de ce plan.

## 6. Formulaire de contact

- Module `app/Contact/` : Form Request (`attributes()` en français), Action qui enregistre le message en base puis envoie un Mailable en file (`$tries`, `$backoff`) à l'adresse de contact de l'entreprise ; route POST avec `throttle` ; page `Contact` avec états envoi/succès/erreur.
- Enregistrer les messages en base sert de filet si le mail échoue et alimente l'écran d'exemple de la brique admin (§8). Durée de conservation à indiquer dans la confidentialité ; la purge automatique est un choix du constructeur.
- Protection anti-spam légère sans service tiers (champ piège ou équivalent) : choix du constructeur.

## 7. Emplacement statistiques

- `config/analytics.php` lu depuis le `.env` : URL du script et identifiant du site. Vide = rien n'est injecté (défaut).
- Renseigné = la balise de l'outil est ajoutée par le Blade à toutes les pages, et la politique de confidentialité affiche la section « mesure d'audience ».
- Forme visée : un outil auto-hébergé sans cookies (Umami ou Matomo en mode exemption CNIL), installé plus tard sur le VPS. Pas de bandeau cookies dans le socle.

## 8. Brique « comptes / admin » (optionnelle)

Sur le schéma des applications récentes de Mehdi (Cocon, CasaLuzBeauty), pas de Breeze :
- Module `app/Auth/` : page de connexion, `LoginRequest`, contrôleur connexion/déconnexion, `RateLimiter` `login` (tentatives limitées), pas d'inscription.
- **Deux comptes** (décision de Mehdi) : un pour Mehdi, un pour son client, chacun avec son mot de passe, pour pouvoir couper l'accès du client sans toucher à celui de Mehdi. Créés par un seeder idempotent (`firstOrCreate` sur l'e-mail) depuis `ADMIN_EMAIL` / `ADMIN_PASSWORD` (Mehdi) et `CLIENT_EMAIL` / `CLIENT_PASSWORD` (client, facultatif : pas de compte si l'e-mail est vide), déclarés dans `config/admin.php`. Le seeder refuse un mot de passe vide ou par défaut en production (comme `AdminUserSeeder` de CasaLuzBeauty). Les deux comptes ont les mêmes droits (pas de rôles).
- Espace `/admin` protégé par `auth`, layout `AdminLayout`, et un écran d'exemple : liste / détail / suppression des messages de contact (§6), avec une policy.
- **Retrait propre pour une vitrine** : la brique vit dans des fichiers qui lui sont propres (module, fichier de routes séparé inclus par une seule ligne, pages `pages/Admin` et `pages/Auth`, layout, seeder, config, tests). Le retrait est scripté (`scripts/retirer-admin.sh` ou équivalent) et **la CI vérifie les deux variantes** : socle complet, et socle après retrait (tests, Pint et build verts dans les deux cas).

## 9. Démarrer un projet

- Fichier `NOUVEAU-PROJET.md` à la racine, écrit pour Claude : étapes dans l'ordre, valeurs à demander à Mehdi (nom, domaine, préfixe des containers, vitrine ou application), commandes exactes, vérifications attendues.
- Étapes visées : créer le dépôt depuis le template (`gh repo create DevMeb/<nom> --private --template DevMeb/laravel-socle` — Mehdi le lance lui-même si les permissions de Claude le refusent), cloner dans `~/DevMeb/<Nom>`, remplacer les repères, retirer la brique admin si vitrine, `.env` local, `dphp composer install`, `npm install && npm run build`, migrations + seeders, tests, lancement local, premier commit, puis brainstorming de l'identité visuelle et du métier.
- Le CLAUDE.md global : la section « Initialisation d'un projet » renvoie à ce dépôt et à `NOUVEAU-PROJET.md` au lieu de la suite de commandes actuelle.

## 10. Entretien

- Dépôt `github.com/DevMeb/laravel-socle` (privé, « Template repository » activé), clone local `~/DevMeb/laravel-socle`, CI GitHub Actions (mêmes règles : actions épinglées par SHA, permissions minimales). Pas de CD : le squelette n'est jamais déployé.
- Avant chaque nouveau projet : monter les dépendances du squelette, CI verte, puis seulement créer le projet (étape 0 de `NOUVEAU-PROJET.md`).
- Toute amélioration validée sur un projet est reportée dans le squelette.
- **Source unique des fichiers de déploiement** (décision de Mehdi) : le squelette remplace `~/.claude/templates/laravel-docker/`. Ce dossier est réduit à un `README.md` qui renvoie au squelette. Le CLAUDE.md global est mis à jour partout où il cite ce modèle (section DevOps « Modèle de déploiement », « Initialisation d'un projet », checklist « Fichiers issus de… »). Pour équiper un ancien projet d'un CD, on copie les fichiers depuis le squelette. Les améliorations venues des projets sont reportées dans le squelette.
- **Version de référence au moment de la copie** (choix de Claude) : les fichiers de déploiement viennent de `~/.claude/templates/laravel-docker/` tel qu'au 09/11/2026 (il intègre toutes les corrections du jour, dont le gabarit proxy avec `_inc/securite.inc`), pas du dépôt MBK, dont `deploy.sh` et `deploy/README.md` diffèrent légèrement et dont une modification proxy n'est pas encore commitée.

## 11. Laissé au constructeur

Nom et contenu exact de la page d'exemple publique ; jetons précis du thème neutre et police par défaut ; mécanisme de contrôle des champs légaux (§5) ; anti-spam (§6) ; purge des messages ; forme du script de retrait (§8) tant que la CI couvre les deux variantes ; découpage des tests ; conservation ou non de `screenshots.sh` / `check-contrast.mjs` selon leur généricité.
