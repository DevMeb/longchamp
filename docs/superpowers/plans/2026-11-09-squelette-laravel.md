# Squelette Laravel (laravel-socle) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Construire dans `~/DevMeb/laravel-socle` un dépôt template (Laravel 13 + Inertia v3 + Vue 3 + Tailwind v4 + déploiement VPS) sans identité ni métier, avec pages légales, contact, emplacement statistiques et brique admin retirable, puis le publier en dépôt GitHub template privé.

**Architecture:** Projet Laravel neuf, code rangé par domaine (`app/Contact`, `app/Legal`, `app/Auth`, `app/Admin`). Le socle public ne dépend jamais de la brique admin ; la brique admin est isolée (fichiers propres + lignes marquées `// @admin`) et un script la retire. Les fichiers de déploiement viennent de `~/.claude/templates/laravel-docker/` (version du 09/11/2026) avec leurs repères `__PROJET__`, `__PREFIX__`, `__PROJET_DB__`, `__DOMAINE__`, `__NOM_SITE__`.

**Tech Stack:** Laravel 13.x, PHP 8.4.27 (via `~/.local/bin/dphp`), inertia-laravel 3.x + @inertiajs/vue3 3.x, Vue 3, Tailwind 4.x (@tailwindcss/vite), @fontsource, PHPUnit, Pint, Docker, GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-11-09-squelette-laravel-design.md`

**Référence de code :** `~/DevMeb/MbkClimax` (MBK, en production). Les tâches disent « repris de MBK » quand un fichier s'y trouve déjà : le copier puis retirer ce qui est propre à MBK (contenu, marque, palette, `Quotes`, `Showcase`).

## Global Constraints

- PHP local uniquement via `~/.local/bin/dphp` (`dphp composer …`, `dphp php artisan …`) ; jamais `php`/`composer` de l'hôte. `npm run build` avant tout `dphp php artisan test`.
- `composer.json` : `"php": "^8.4.27"`. Dockerfile : `php:8.4.27-fpm-alpine` + garde `version_compare(PHP_VERSION, "8.4.27", ">=")` (déjà dans le modèle).
- Versions : les plus récentes au moment de la construction ; vérifier la mise en place d'Inertia v3 et de Tailwind v4 dans leur doc officielle avant de l'écrire.
- Pages Inertia dans `resources/js/pages` (minuscule) — `config/inertia.php` `pages.paths` en conséquence, `resources/js/app.js` résout `./pages/**/*.vue`.
- Locale `fr` par défaut dans `config/app.php` (`APP_LOCALE`/`APP_FALLBACK_LOCALE` défaut `fr`) ; tous les textes d'interface, messages de validation et commits en français ; commits au format `type: description`.
- Form Requests avec `attributes()` en français ; policies pour l'autorisation ; `throttle` sur chaque POST public ; Mailables en file avec `$tries = 3` et `$backoff = 60`.
- `env()` uniquement dans `config/`.
- Aucun nom, couleur, logo ou texte de MBK ne doit subsister (test dédié en Task 9).
- Commandes à donner à Mehdi : jamais de `set -e`, toujours le résultat attendu.

## Review Focus

- Retrait de l'admin sur un projet déjà modifié (fichiers en plus, lignes `// @admin` déplacées) : le script doit échouer bruyamment plutôt que laisser un projet à moitié nettoyé → test « idempotence + refus si déjà retiré » en Task 7.
- Redéploiement en production avec `ADMIN_PASSWORD` vide ou par défaut : `db:seed --force` de `deploy.sh` doit faire échouer le déploiement avec un message clair, pas créer un compte faible → test en Task 6.
- Formulaire de contact soumis deux fois vite ou par un robot (champ piège rempli) : aucun mail, aucune ligne, réponse identique à un succès → test en Task 4.
- Mail du contact qui échoue (SMTP indisponible) : le message reste en base et le visiteur voit le succès → test en Task 4.
- Champ légal obligatoire vide au déploiement : `company:check` échoue et `deploy.sh` signale l'échec → test en Task 3 et appel en Task 8.

---

### Task 1: Projet de base

**Files:**
- Create: projet Laravel 13 complet dans `~/DevMeb/laravel-socle` (le dossier contient déjà `docs/`)
- Modify: `composer.json`, `config/app.php`, `config/inertia.php`, `bootstrap/app.php`, `vite.config.js`, `resources/js/app.js`, `resources/views/app.blade.php`, `routes/web.php`
- Create: `lang/fr/validation.php` (repris de MBK), `resources/js/pages/Home.vue`, `.gitignore` (défaut Laravel + `.superpowers/`)
- Test: `tests/Unit/DefaultLocaleTest.php` (repris de MBK), `tests/Feature/HomePageTest.php`, `tests/Feature/TrustProxiesTest.php`

**Interfaces:**
- Produces: route nommée `home` (GET `/`) → composant Inertia `Home` ; `bootstrap/app.php` avec `trustProxies(at: '*')` et `HandleInertiaRequests` dans le groupe web.

- [ ] **Step 1:** Créer le projet dans un dossier temporaire puis le déplacer à côté de `docs/` : `cd ~/DevMeb && dphp composer create-project laravel/laravel socle-tmp` puis `cp -a socle-tmp/. laravel-socle/ && rm -r socle-tmp` ; `git init` ; installer inertia-laravel, @inertiajs/vue3, vue, @vitejs/plugin-vue, @fontsource/<police choisie> (versions courantes). Mettre `"php": "^8.4.27"`.
- [ ] **Step 2:** Écrire les tests :
  - `DefaultLocaleTest` : `config('app.locale') === 'fr'` et `config('app.fallback_locale') === 'fr'` sans variable d'environnement.
  - `HomePageTest::test_home_renders()` : `get('/')` → 200, `assertInertia(component('Home'))`.
  - `TrustProxiesTest::test_forwarded_proto_produces_https_urls()` : requête avec `X-Forwarded-Proto: https` et `X-Forwarded-For: 10.0.0.1` sur une route de test qui renvoie `url('/')` → commence par `https://`.
- [ ] **Step 3:** `npm run build && dphp php artisan test` → les trois échouent (composant absent, locale `en`, URL `http`).
- [ ] **Step 4:** Mettre en place Inertia v3 (middleware, `app.js`, `vite.config.js` avec `vue()`), pages en minuscule, `Home.vue` minimal, locale `fr`, `trustProxies`.
- [ ] **Step 5:** `npm run build && dphp php artisan test` → PASS ; `dphp ./vendor/bin/pint --test` → OK.
- [ ] **Step 6:** Commit `init: laravel 13 + inertia v3 + vue 3 + tailwind v4` (inclut `docs/`).

### Task 2: Mise en page publique, thème neutre, erreurs et SEO

**Files:**
- Create: `resources/css/app.css` (`@theme` neutre), `resources/js/layouts/PublicLayout.vue`, `resources/js/components/layout/{Header,Footer}.vue`, `resources/js/components/ui/{Button,Input,Select,Textarea,Toast}.vue` (repris de MBK), `resources/js/pages/Errors/{NotFound,ServerError}.vue`, `resources/js/pages/Exemple.vue`, `config/site.php`, `public/images/og-default.png` (image neutre 1200×630)
- Modify: `bootstrap/app.php` (rendu des erreurs, repris de MBK), `app/Http/Middleware/HandleInertiaRequests.php`, `resources/views/app.blade.php`, `routes/web.php`
- Test: `tests/Feature/ErrorPagesTest.php` (repris de MBK), `tests/Feature/SeoMetaTest.php`, `tests/Feature/PublicPagesTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `config('site.name')` (env `APP_NAME`), `config('site.description')` (env `SITE_DESCRIPTION`) ; props partagées `site.name`, `flash.success` ; route `exemple` (GET `/exemple`) → `Exemple` ; `PublicLayout` avec slot par défaut et liens de pied de page fournis par Task 3 et 4.

- [ ] **Step 1:** Tests :
  - `ErrorPagesTest` : les trois tests de MBK (404 Inertia `Errors/NotFound`, 500 `Errors/ServerError` si `app.debug=false`, 404 JSON).
  - `SeoMetaTest::test_home_has_server_rendered_meta()` : avec `config(['site.name' => 'Site Test', 'site.description' => 'Desc test'])`, la réponse contient `name="description" content="Desc test"`, `property="og:title"`, `property="og:site_name" content="Site Test"`, `property="og:image"`.
  - `PublicPagesTest` : `/` et `/exemple` → 200 avec composant attendu et prop `site.name`.
- [ ] **Step 2:** Lancer → échecs attendus.
- [ ] **Step 3:** Implémenter. Thème : jetons `--color-primary-*`, `--color-secondary-*`, `--color-neutre-*` (gris/bleu-gris sobres), `--font-sans` sur la police @fontsource choisie, rayons ; commentaire en tête de `app.css` : « Thème neutre du squelette : à remplacer par l'identité du client ». Contrastes texte/fond et boutons ≥ 4,5:1 mesurés avec `scripts/check-contrast.mjs` (repris de MBK, adapté aux nouveaux jetons). Header : lien d'évitement, menu mobile, focus visible. Blade : titre, description, OG depuis `config('site.*')`, favicon générique.
- [ ] **Step 4:** `npm run build && dphp php artisan test` → PASS ; `node scripts/check-contrast.mjs` → toutes les paires ≥ 4,5 ; Pint OK.
- [ ] **Step 5:** Commit `feat: mise en page publique, thème neutre, erreurs et seo`.

### Task 3: Informations entreprise et pages légales

**Files:**
- Create: `config/company.php`, `app/Legal/Http/Controllers/LegalController.php`, `app/Legal/Console/CheckCompanyCommand.php`, `resources/js/pages/Legal/{Mentions,Confidentialite}.vue`
- Modify: `routes/web.php`, `HandleInertiaRequests.php` (prop `company`), `Footer.vue` (liens)
- Test: `tests/Feature/Legal/LegalPagesTest.php`, `tests/Feature/Legal/CheckCompanyCommandTest.php`

**Interfaces:**
- Consumes: Task 2 (`PublicLayout`, `site.name`).
- Produces: clés `company.{name,legal_form,capital,address,siret,rcs,vat,publication_director,email,phone}` (env `COMPANY_NAME`, `COMPANY_LEGAL_FORM`, `COMPANY_CAPITAL`, `COMPANY_ADDRESS`, `COMPANY_SIRET`, `COMPANY_RCS`, `COMPANY_VAT`, `COMPANY_PUBLICATION_DIRECTOR`, `COMPANY_EMAIL`, `COMPANY_PHONE`) et `company.host.{name,address,phone}` avec valeurs par défaut IONOS (vérifier la mention légale exacte d'IONOS France sur son site au moment de l'écrire) ; `CheckCompanyCommand::REQUIRED = ['name','legal_form','address','siret','publication_director','email']` ; commande `company:check` (code 0 si complet, 1 sinon avec la liste des clés manquantes) ; routes `legal.mentions` (`/mentions-legales`), `legal.privacy` (`/confidentialite`) ; prop partagée `company` (mêmes clés, sans `host`).

- [ ] **Step 1:** Tests :
  - `LegalPagesTest` : les deux routes → 200, composants `Legal/Mentions` et `Legal/Confidentialite`, props `company.name` et `company.host.name` présentes ; la page mentions contient le SIRET configuré.
  - `CheckCompanyCommandTest::test_fails_listing_missing_fields()` : `config(['company.siret' => null, 'company.publication_director' => ''])` → `artisan('company:check')` code 1, sortie contient `siret` et `publication_director`.
  - `test_passes_when_complete()` : toutes les clés de `REQUIRED` remplies → code 0.
- [ ] **Step 2:** Lancer → échecs.
- [ ] **Step 3:** Implémenter. Textes des deux pages : modèles standards en français (éditeur, hébergeur, propriété intellectuelle ; responsable de traitement, données du formulaire de contact — finalité « répondre à la demande », conservation 12 mois, destinataire l'entreprise —, cookies techniques session/CSRF, droits RGPD et contact CNIL). La section « mesure d'audience » est rendue seulement si la prop `analytics.enabled` (Task 5) est vraie : la prévoir dès maintenant derrière `v-if`. Un champ vide s'affiche « [à compléter] » visible.
- [ ] **Step 4:** Tests → PASS ; Pint OK.
- [ ] **Step 5:** Commit `feat: pages légales et contrôle des informations entreprise`.

### Task 4: Formulaire de contact

**Files:**
- Create: migration `create_contact_messages_table` (`id`, `name`, `email`, `phone` nullable, `message` text, `timestamps`), `app/Contact/Models/ContactMessage.php` (`Prunable`, > 12 mois), `app/Contact/Http/Requests/StoreContactMessageRequest.php`, `app/Contact/Actions/SubmitContactMessage.php`, `app/Contact/Mail/NewContactMessageMail.php`, `app/Contact/Http/Controllers/ContactController.php`, `resources/views/emails/contact-message.blade.php`, `resources/js/pages/Contact.vue`
- Modify: `routes/web.php`, `routes/console.php` (`Schedule::command('model:prune')->daily()`), `Header.vue`/`Footer.vue` (lien Contact)
- Test: `tests/Feature/Contact/SubmitContactMessageTest.php`, `tests/Unit/Contact/NewContactMessageMailTest.php`

**Interfaces:**
- Consumes: Task 2 (ui/, `flash.success`), Task 3 (`config('company.email')` = destinataire).
- Produces: `App\Contact\Models\ContactMessage` (fillable `name,email,phone,message`) ; `SubmitContactMessage::handle(array $data): ContactMessage` ; routes `contact.create` (GET `/contact`) et `contact.store` (POST `/contact`, `throttle:5,1`) ; champ piège nommé `site_web` ; message flash `Merci, votre message a bien été envoyé.`

- [ ] **Step 1:** Tests (`Mail::fake()`, `RefreshDatabase`) :
  - `test_valid_message_is_stored_and_mail_queued` : POST valide → redirection `contact.create`, flash attendu, 1 ligne `contact_messages`, `NewContactMessageMail` mis en file vers `company.email`, `replyTo` = email du visiteur.
  - `test_validation_messages_are_french` : POST vide → erreurs sur `name`, `email`, `message` contenant « nom », « adresse e-mail », « message ».
  - `test_honeypot_filled_is_silently_ignored` : `site_web` rempli → même redirection et même flash, 0 ligne, aucun mail.
  - `test_message_kept_when_mail_queue_fails` : `Mail::shouldReceive('to')->andThrow(new \RuntimeException)` → redirection succès, 1 ligne en base, l'exception est journalisée (`Log::spy`).
  - `test_throttled_after_five_posts` : 6e POST en une minute → 429.
  - Unit `NewContactMessageMailTest` : `$tries === 3`, `$backoff === 60`, implémente `ShouldQueue`, sujet contient `site.name`.
- [ ] **Step 2:** Lancer → échecs.
- [ ] **Step 3:** Implémenter (l'Action enregistre d'abord, envoie ensuite dans un `try/catch` qui journalise ; le contrôleur ignore la soumission si `site_web` est rempli). `Contact.vue` : états envoi (bouton désactivé + libellé), succès (Toast), erreurs par champ ; champ piège caché visuellement et hors tabulation, `autocomplete="off"`.
- [ ] **Step 4:** Tests → PASS ; Pint OK.
- [ ] **Step 5:** Commit `feat: formulaire de contact enregistré en base et envoyé en file`.

### Task 5: Emplacement statistiques

**Files:**
- Create: `config/analytics.php`
- Modify: `resources/views/app.blade.php`, `HandleInertiaRequests.php`
- Test: `tests/Feature/AnalyticsSlotTest.php`

**Interfaces:**
- Produces: `config('analytics.script_url')` (env `ANALYTICS_SCRIPT_URL`), `config('analytics.site_id')` (env `ANALYTICS_SITE_ID`) ; prop partagée `analytics.enabled` (bool, vrai si les deux sont renseignés) ; balise rendue : `<script defer src="{script_url}" data-website-id="{site_id}"></script>`.

- [ ] **Step 1:** Tests : sans config → la page d'accueil ne contient pas `data-website-id` et `analytics.enabled` vaut `false` ; avec `config(['analytics.script_url' => 'https://stats.example.com/script.js', 'analytics.site_id' => 'abc'])` → la balise exacte est présente, `analytics.enabled` vaut `true`, et `/confidentialite` (Task 3) reçoit `analytics.enabled = true`.
- [ ] **Step 2:** Lancer → échecs.
- [ ] **Step 3:** Implémenter (valeurs échappées dans le Blade).
- [ ] **Step 4:** Tests → PASS.
- [ ] **Step 5:** Commit `feat: emplacement statistiques désactivé par défaut`.

### Task 6: Brique comptes et admin

**Files:**
- Create: `config/admin.php`, `app/Auth/Http/Controllers/LoginController.php`, `app/Auth/Http/Requests/LoginRequest.php`, `app/Admin/Http/Controllers/ContactMessageController.php`, `app/Admin/Policies/ContactMessagePolicy.php`, `database/seeders/AdminUserSeeder.php`, `routes/admin.php`, `resources/js/layouts/AdminLayout.vue`, `resources/js/pages/Auth/Login.vue`, `resources/js/pages/Admin/Messages/{Index,Show}.vue`
- Modify (lignes terminées par `// @admin`) : `routes/web.php` (`require __DIR__.'/admin.php'; // @admin`), `database/seeders/DatabaseSeeder.php` (`$this->call(AdminUserSeeder::class); // @admin`), `app/Providers/AppServiceProvider.php` (`RateLimiter::for('login', …)` et enregistrement de la policy, chaque ligne marquée)
- Test: `tests/Feature/Admin/LoginTest.php`, `tests/Feature/Admin/ContactMessagesAdminTest.php`, `tests/Feature/Admin/AdminUserSeederTest.php`

**Interfaces:**
- Consumes: Task 4 (`ContactMessage`).
- Produces: `config('admin.accounts')` = liste de `['name','email','password']` construite depuis `ADMIN_NAME`/`ADMIN_EMAIL`/`ADMIN_PASSWORD` et `CLIENT_NAME`/`CLIENT_EMAIL`/`CLIENT_PASSWORD` (compte client omis si `CLIENT_EMAIL` vide) ; routes `login` (GET/POST `/login`, POST limité par `throttle:login` = 5 essais/minute par email+IP), `logout` (POST `/logout`), `admin.messages.index` (`/admin/messages`), `admin.messages.show` (`/admin/messages/{message}`), `admin.messages.destroy` (DELETE) — groupe `auth`, préfixe `/admin` ; `/admin` redirige vers `admin.messages.index` ; `AdminUserSeeder::WEAK_PASSWORDS = ['', 'changeme', 'password', 'admin', 'admin123', 'secret']`.

- [ ] **Step 1:** Tests :
  - `LoginTest` : invité sur `/admin/messages` → redirigé vers `/login` ; bons identifiants → redirigé vers `/admin/messages` ; mauvais → erreur en français sur `email`, non connecté ; 6e essai en une minute → message de blocage ; déconnexion → invité.
  - `ContactMessagesAdminTest` : connecté, l'index liste les messages (prop paginée, plus récent d'abord), le détail affiche le message, la suppression retire la ligne ; `GET /register` → 404.
  - `AdminUserSeederTest` : deux comptes créés avec les deux jeux de variables ; relancé → toujours 2 utilisateurs et mots de passe inchangés (`firstOrCreate`) ; sans `CLIENT_EMAIL` → 1 compte ; `app()->detectEnvironment(fn () => 'production')` + `ADMIN_PASSWORD=changeme` → `RuntimeException` dont le message cite `ADMIN_PASSWORD`.
- [ ] **Step 2:** Lancer → échecs.
- [ ] **Step 3:** Implémenter (pas d'inscription ni de réinitialisation ; `AdminLayout` avec lien de déconnexion, focus visible, état vide « Aucun message pour l'instant »).
- [ ] **Step 4:** `npm run build && dphp php artisan test` → PASS ; Pint OK.
- [ ] **Step 5:** Commit `feat: brique admin optionnelle (connexion, comptes, messages de contact)`.

### Task 7: Script de retrait de l'admin

**Files:**
- Create: `scripts/retirer-admin.sh`
- Test: `tests/scripts/retirer-admin.test.sh`

**Interfaces:**
- Consumes: Task 6 (liste exacte de ses fichiers, marqueur `// @admin`).
- Produces: `bash scripts/retirer-admin.sh` — supprime `config/admin.php`, `app/Auth`, `app/Admin`, `routes/admin.php`, `database/seeders/AdminUserSeeder.php`, `resources/js/layouts/AdminLayout.vue`, `resources/js/pages/Auth`, `resources/js/pages/Admin`, `tests/Feature/Admin`, les lignes contenant `// @admin`, les variables `ADMIN_*`/`CLIENT_*` des `.env*.example`, puis se supprime lui-même et son test ; code 1 sans rien modifier si un fichier attendu manque (projet déjà retiré ou modifié).

- [ ] **Step 1:** Écrire `retirer-admin.test.sh` : copie du dépôt dans un dossier temporaire (`git worktree` ou `cp -a` sans `vendor/node_modules`), exécute le script, vérifie : aucun fichier listé restant, `grep -rn "@admin\|AdminUserSeeder\|App\\\\Admin\|App\\\\Auth" app routes database resources tests` vide ; second lancement → code 1 et arbre inchangé (comparaison `git status --porcelain` avant/après).
- [ ] **Step 2:** Lancer le test → échec (script absent).
- [ ] **Step 3:** Écrire le script (`set -euo pipefail` autorisé : script installé, pas collé par Mehdi ; vérifie la présence de chaque cible avant de toucher à quoi que ce soit).
- [ ] **Step 4:** Test → PASS ; dans la copie retirée : `dphp composer dump-autoload && npm run build && dphp php artisan test && dphp ./vendor/bin/pint --test` → verts.
- [ ] **Step 5:** Commit `feat: script de retrait de la brique admin pour les sites vitrines`.

### Task 8: Déploiement et CI

**Files:**
- Copy from `~/.claude/templates/laravel-docker/` : `docker/`, `.dockerignore`, `docker-compose.prod.yml`, `deploy.sh`, `scripts/smoke-test-deploy.sh`, `.github/workflows/{ci,deploy}.yml`, `deploy/proxy/__DOMAINE__.conf`, `deploy/README.md`, `.env.production.example`
- Modify: `deploy.sh` (appel `company:check`), `scripts/smoke-test-deploy.sh` (sections « À ADAPTER »), `.env.example`, `.env.production.example`, `.github/workflows/ci.yml` (job variante vitrine)

**Interfaces:**
- Consumes: Task 3 (`company:check`), Task 4 (route `/contact`, `NewContactMessageMail`), Task 6 (variables `ADMIN_*`/`CLIENT_*`), Task 7 (script).
- Produces: `.env.example` et `.env.production.example` listant `SITE_DESCRIPTION`, `COMPANY_*`, `ANALYTICS_*`, `ADMIN_*`, `CLIENT_*` (lignes ADMIN/CLIENT reconnues par le script de Task 7) ; job CI `tests-vitrine` qui lance `bash scripts/retirer-admin.sh` puis Pint, build et tests.

- [ ] **Step 1:** Copier les fichiers en gardant les repères (le squelette n'est jamais déployé tel quel).
- [ ] **Step 2:** `deploy.sh` : après les seeders, `artisan company:check` ; en cas d'échec, message « Informations légales incomplètes (config/company.php) » et code de sortie non nul.
- [ ] **Step 3:** Smoke test : section 2 → compter `users` (2 avec ADMIN+CLIENT renseignés dans le `.env` de test) et l'absence de doublon au 2e déploiement ; section 4 → POST `/contact` (`name`, `email`, `message`) et attente de `NewContactMessageMail.*DONE` dans les logs de `__PREFIX___queue`, `contact_messages` = 1. Les `COMPANY_*` du `.env` de test sont remplis ; ajouter un cas où `COMPANY_SIRET` est vidé → `deploy.sh` échoue.
- [ ] **Step 4:** Lancer le smoke test sur une copie où les repères sont remplacés par des valeurs de test (`__PROJET__`→`socle-test`, `__PREFIX__`→`sct`, `__PROJET_DB__`→`socle_test`, `__DOMAINE__`→`socle.test`, `__NOM_SITE__`→`SOCLE TEST`) : `bash scripts/smoke-test-deploy.sh` → tous les contrôles verts. Noms de containers préfixés `sct_` : aucun conflit avec les vrais containers.
- [ ] **Step 5:** CI : ajouter le job `tests-vitrine` (mêmes actions épinglées par SHA que les jobs existants). `deploy.yml` reste gardé par `vars.DEPLOY_ENABLED` (jamais activé sur le squelette).
- [ ] **Step 6:** Commit `chore: fichiers de déploiement et ci (deux variantes)`.

### Task 9: Guide de démarrage, nettoyage et publication

**Files:**
- Create: `NOUVEAU-PROJET.md`, `README.md` (remplace celui de Laravel), `tests/Unit/NoMbkLeftoversTest.php`
- Modify (hors dépôt, après accord de Mehdi déjà donné) : `~/.claude/CLAUDE.md` (sections « Modèle de déploiement », « Initialisation d'un projet », checklist « Fichiers issus de… »), `~/.claude/templates/laravel-docker/` réduit à un `README.md` de renvoi

**Interfaces:**
- Consumes: tout ce qui précède.

- [ ] **Step 1:** Test `NoMbkLeftoversTest` : aucun fichier de `app`, `config`, `resources`, `routes`, `database`, `public`, `tests` (hors ce test) ne contient `MBK`, `mbkisolation`, `calorifuge`, `marine-`, `accent-`, `Barlow` (insensible à la casse) → lancer, corriger ce qui reste, PASS.
- [ ] **Step 2:** `NOUVEAU-PROJET.md` pour Claude, dans l'ordre : (0) mettre à jour les dépendances du squelette, CI verte ; (1) demander à Mehdi nom, domaine, préfixe des containers, vitrine ou application ; (2) `gh repo create DevMeb/<nom> --private --template DevMeb/laravel-socle --clone` dans `~/DevMeb` (si refusé par les permissions : donner la commande à Mehdi) ; (3) remplacer les repères (commande `grep -rl … | xargs sed` du README du modèle) et traiter chaque `À ADAPTER` ; (4) vitrine → `bash scripts/retirer-admin.sh` ; (5) `.env` local, `dphp composer install`, `npm install && npm run build`, `dphp php artisan migrate --seed`, tests ; (6) premier commit ; (7) enchaîner sur `superpowers:brainstorming` pour l'identité visuelle et le métier, remplacer le thème neutre et l'image OG ; (8) rappels : pages légales à faire relire, `company:check`, mise en service selon `deploy/README.md`.
- [ ] **Step 3:** `README.md` : à quoi sert le dépôt, contenu, règle d'entretien (spec §10), lien vers `NOUVEAU-PROJET.md`.
- [ ] **Step 4:** Vérification finale locale : `npm run build && dphp php artisan test && dphp ./vendor/bin/pint --test` verts ; `bash tests/scripts/retirer-admin.test.sh` vert. Commit `docs: guide de démarrage et readme`.
- [ ] **Step 5:** Publication : `gh repo create DevMeb/laravel-socle --private --source . --push` puis `gh repo edit DevMeb/laravel-socle --template` (si les permissions le refusent, donner les deux commandes à Mehdi). Attendre la CI : `gh run watch` → jobs lint, tests, tests-vitrine verts.
- [ ] **Step 6:** CLAUDE.md global : « Modèle de déploiement » → dépôt `DevMeb/laravel-socle` (source unique, fichiers de déploiement inclus) ; « Initialisation d'un projet » → « suivre `NOUVEAU-PROJET.md` du dépôt `DevMeb/laravel-socle` (clone local `~/DevMeb/laravel-socle`) » ; checklist « Fichiers issus de `~/.claude/templates/laravel-docker/` » → « issus du squelette ». Remplacer le contenu de `~/.claude/templates/laravel-docker/` par un `README.md` de renvoi (après avoir vérifié que chaque fichier du modèle a son équivalent dans le squelette : `diff -r` sur les fichiers de déploiement, écarts expliqués par Task 8 seulement).
