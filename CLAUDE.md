# CLAUDE.md — projet issu du squelette `DevMeb/laravel-socle`

Conventions techniques communes à tous les projets DevMeb. Les règles générales (langue, `dphp`, workflow, VPS en lecture seule, format des commandes pour Mehdi) sont dans `~/.claude/CLAUDE.md` ; les procédures serveur dans les skills `vps-intervention`, `proxy-certificat`, `mail-domaine`, `mise-en-production`, `nouveau-projet`.

## Ce projet

- **Nom affiché / domaine / préfixe des containers** : Le Longchamp / longchamp.devmeb.com / `lgc`. ⚠️ Les containers `longchamp_app`, `longchamp_nginx`, `longchamp_mysql` du VPS sont l'**ancienne** application (`hotel-longchamps.fr`, projet Compose `hotel-longchamp`) : ne jamais y toucher sans l'accord de Mehdi.
- **Type** : application privée (une connexion, aucune page à référencer) : sans SSR, sans SEO, sans pages publiques, `noindex`.
- **Spécifications (elles font foi)** : `~/DevMeb/docs/specs/hotel-LIRE-EN-PREMIER.md`, puis `hotel-social-plan-lots.md` pour l'étape en cours. Maquettes : `specs/hotel-maquettes/ecrans/` (libellés à reprendre tels quels).
- **Domaine métier** : hôtel social de 15 chambres. Vocabulaire du patron, à l'écran comme dans les messages : locataire, chambre, faire entrer, faire sortir, encaisser, doit, payé, CAF. Jamais : bail, statut, brouillon.
- **Modules** (`app/<Module>/`) :
  - socle commun : `Auth` (connexion), `Accounts` (comptes, rôles, permissions), `Activity` (journal : `LogActivity`, dans la même transaction que le changement), `Money` (lecture et affichage des montants), `Numbering` (numéros sans trou), `Settings` (établissement), `Documents` (PDF archivés), `Alerts` (alertes par personne : `SyncAlerts`), `Monitoring` (e-mail à Mehdi en cas de panne technique : `ReportFailure`) ;
  - `Hotel` : tout passe par `HotelServiceProvider` (routes `/hotel`, permission `hotel.acceder`), tables préfixées `hotel_`. Le socle ne dépend **jamais** de lui (`ArchitectureTest`) : Bar, Tabac et PMU viendront, et chaque module doit pouvoir être retiré.
- **Règles propres au projet** :
  - **jamais de seeder en production** : `deploy.sh` n'en lance pas, `db:seed` y est interdit (`AppServiceProvider`), `DatabaseSeeder` refuse de tourner (`ProductionTest`) ;
  - **aucune donnée réelle** dans le code, les seeders, les tests, les captures ou les rapports ;
  - comptes : `php artisan compte:definir` (mot de passe demandé au clavier, 14 caractères au moins), jamais dans le `.env` ; rôles et permissions : `config/roles.php`, appliqués par `roles:synchroniser` à chaque déploiement ;
  - chambres : `php artisan chambres:saisir` (CSV fourni par Mehdi, hors du dépôt ; contrôle seul sans `--enregistrer`) ; ensuite seul le prix proposé change, et le numéro par `chambres:renommer 1=RDC 2=1` (même louée ; les factures du locataire présent suivent) ;
  - une chambre est occupée si une ligne `hotel_stay_rooms` est ouverte : toute action qui termine ou annule un séjour ferme cette ligne dans la même transaction (`to_date` = jour du départ, jamais dans le futur) ;
  - jamais de téléphone, d'e-mail ni de notes dans le journal (la purge RGPD ne les y trouverait pas) ;
  - dates de la base comparées à `HotelCalendar::today()`, jamais à `now()` (décalage d'un jour avec Paris) ;
  - écran avec un formulaire : `<HotelLayout formulaire>` (pas de barre du bas sur téléphone) ;
  - argent : toujours par une Action de `app/Hotel/Actions` (séjour verrouillé, journal, dans une transaction) ; l'argent en trop n'est jamais utilisé sans choix du patron (`DecideOverpayment`) ; une règle non respectée lève `HotelRuleException`, message affiché tel quel au patron ;
  - « qui doit quoi » : toujours `Standing::of($stay)` (séjour chargé avec `Standing::RELATIONS`), jamais facture par facture : la part CAF attendue n'est pas un retard du locataire ;
  - CAF : `CafSchedule` associe chaque versement au mois attendu le plus ancien ; un retard de la CAF (`Standing::cafLate`) n'est **jamais** présenté comme une dette du locataire ; la date d'un paiement est celle où l'argent est arrivé ;
  - montant « d'habitude » de la CAF : le plus récent entre le dernier versement et celui écrit par le patron (`ChangeUsualCaf`, colonnes `usual_caf_*` du séjour) ; ce n'est jamais un paiement ; l'écran « Sa situation CAF » passe par `UpdateCaf`, qui refait aussi les factures ouvertes dont la part CAF ou la somme à payer change (même numéro, même total, nouvelle version) ; la part CAF de la dette d'avant l'application s'y corrige (`ChangeOpeningCaf`) tant que la CAF n'a rien versé ;
  - erreur à l'entrée : `CorrectTenant` (nom, téléphone, caution, jour ; nouvelle version des PDF) ou `CancelCheckIn` (séjour `cancelled`, tant que rien d'autre n'est enregistré) ; les occupations d'une chambre se lisent avec `->real()` ;
  - réservation : séjour `planned` créé par `ReserveStay` (première facture et demande de dépôt de garantie à payer) ; sa ligne `hotel_stay_rooms` est ouverte tout de suite et tient la chambre (`Room::assertFree()`) ; `ReceiveDeposit` solde la caution, `EnterReservedStay` fait entrer une fois tout payé, `CancelReservation` note l'argent rendu ; son écran remplace la fiche (`TenantController::show`) ;
  - sortie : `CheckOut` (défaite par `ReopenStay`), aperçu et sortie calculés par le même `DeparturePlan` ; caution réglée par `SettleDeposit`, défaite par `CancelDepositSettlement` seulement ; une date future ne fait que noter un départ prévu (`PlanDeparture`) ;
  - état des lieux : un seul valable par occupation (`hotel_stay_rooms`) et par sens ; celui de sortie part de l'état d'entrée, se fait aussi chambre vide, et `ExitDifferences` en tire la facture divers (ni l'usure, ni ce qui est déjà facturé, ne sont proposés) ; clés et badges remis (`keys_count`, `badges_count`, 1 et 1 au départ), référence pour facturer plus tard ce qui est perdu ou abîmé ; contenu figé dans `print_data` par `FinishInspection`, une erreur se corrige avec `RedoInspection` (l'ancien reste lisible, ses photos sont **partagées** : un fichier ne s'efface que si aucun autre `Document` ne l'utilise) ; écritures toujours par `Inspection::locked()` ou `edited()` (verrou **avant** toute lecture ; après l'avoir modifié, lancer `tests/Manual/etat-des-lieux-simultane.php`) ; saisie enregistrée à chaque appui par `useEnregistrement` (JSON, 422 `{message}` pour une règle refusée) ; dans les tests, `entrer()` crée un état des lieux terminé et un contrat signé (`etatDesLieux: false` sinon) ;
  - photos et signatures : toujours par `StorePhoto` / `StoreSignature` (image redessinée, disque privé) ;
  - alertes : une clé stable par sujet (`loyer:{facture}`…) ; `GenerateAlerts` les recalcule la nuit et à l'ouverture de l'accueil, et éteint celles dont la cause a disparu ;
  - nouvelle tâche planifiée : toujours `->onFailure()` vers `ReportFailure`, sans donnée de l'hôtel dans le message ;
  - numéro de facture : année du **début de la période** ; un numéro se prend dans la transaction de la pièce (`TakeNextNumber`) ; après l'avoir modifié, lancer `tests/Manual/numerotation-simultanee.php` ;
  - un PDF émis n'est jamais réécrit : une correction crée une version ; son contenu est figé dans `print_data` au moment de l'émission ;
  - facture divers (`InvoiceKind::Extra`, `IssueExtraInvoice`) : perte ou dégât, avec les éléments de l'état des lieux (`ExtraCharges`), prix du patron, photos en preuve ; **jamais payée par la CAF** (`AllocatePayments`, `Standing`) ; elle s'annule, mais ne se corrige ni ne se refait ;
  - paiement : la facture la plus ancienne d'abord ; `RecordPayment` accepte la facture que le locataire dit payer (`Encaisser`, jamais pour la CAF), le surplus suit la règle habituelle ;
  - facture entièrement payée : son PDF est refait avec « PAYÉE le … » (même numéro), et remis à payer si un paiement est annulé ; tout passe par `AllocatePayments`, qui appelle `ReissueInvoices::followPayments` ;
  - facture : la dette des mois précédents est un **rappel** (`HotelDocuments::amountDue`), jamais une ligne (elle serait facturée deux fois) ; la part attendue de la CAF en est déduite ; nom du PDF et titre du partage : `Invoice::fileTitle()` ; toujours au nom du locataire, sans mention du tuteur ; un tuteur est partagé entre locataires et se choisit dans la liste de `Tuteur.vue` ; ses adresses se copient par `EnvoyerAuTuteur.vue` (le partage du téléphone n'accepte pas de destinataire) ; Safari refuse un partage ouvert quelques secondes après l'appui : le PDF se charge à l'ouverture de l'écran (`usePdfPret`) ; doit tenir sur une page (`DocumentsHotelTest`) ;
  - caution : toujours en espèces ; un nouvel arrivant a une « demande de dépôt de garantie » (`IssueDepositRequest`, numéros à part `DG-2027-0001`), jamais une facture : ce n'est pas une recette ; un locataire déjà là n'en a pas ;
  - contrat : un seul document et **une seule signature** pour le contrat, le règlement intérieur et l'état des lieux (`SignContract`, qui termine aussi l'état des lieux) ; texte unique dans `ContractText`, à l'écran comme sur le PDF ; `config/contrat.php` : signature ouverte le 30/12/2026 (`valide` ; à faux, lecture et PDF « PROJET » seulement, et l'état des lieux se signe seul) ; un mois renouvelable partout ;
  - attestation de résidence : `ResidenceCertificate` (même texte à l'écran et sur le PDF), faite par `IssueResidenceCertificate` ; période de facturation en cours, « un mois renouvelable » ; archivée sur le séjour, une version par attestation ; loyer seulement sur demande, jamais de date de naissance ; signataire : `etablissement:definir --signataire` ;
  - ouvrir un document : toujours l'écran `…/voir` (`DocumentPreviewController`, `VoirDocument.vue`, PDF.js), jamais `target="_blank"` : dans l'application installée sur un iPhone, il n'y a pas de retour ;
  - montants en centimes, soldes calculés et jamais stockés ; dates du jour en `config('site.timezone')` (Paris), horodatages en UTC ;
  - le service worker (`public/sw.js`) ne met jamais en cache une page ou une donnée de l'application ;
  - chaque nouvel écran s'ajoute à `tests/Browser/AffichageTelephoneTest.php` (375 et 390 px sans défilement horizontal).
- **Ce qui ne s'applique pas ici** dans les conventions communes ci-dessous : référencement, SSR, `company:check`, `admin:check`, `ADMIN_*` / `CLIENT_*`, formulaire de contact, seeders de production, domaine en `www`.

---

## Stack

| Couche | Technologie |
|---|---|
| Backend | Laravel 13 (PHP **8.4.27+**) |
| Frontend | Vue.js 3 — Composition API + `<script setup lang="ts">`, Inertia v3, **TypeScript strict** (6.x) |
| Style | Tailwind CSS v4 (`@theme` dans le CSS, plus de `tailwind.config.js`) |
| Build | Vite (intégré Laravel) |
| Infra | Docker + Docker Compose |
| Base de données (prod) | MySQL **8.4** (tag exact ; la 8.0 est en fin de vie depuis avril 2026) |
| Déploiement | VPS IONOS — proxy nginx partagé → containers Docker |
| Versioning | Git — commits en français, `type: description` |
| Paquets | Composer + npm |

### Développement local : `make`
Environnement identique pour Mehdi, Claude et la CI, décrit par `docker-compose.dev.yml` (cible `dev` du Dockerfile de prod : même PHP 8.4.27) :

| Commande | Effet |
|---|---|
| `make dev` | crée `.env` s'il manque, installe Composer / npm au premier lancement, démarre `app` (`artisan serve`), `db` (MySQL 8.4.13), `mailpit`, `vite`, puis migre |
| `make test` | build Vite, tests front (Vitest) puis tests PHP (conteneur jetable, pas besoin de `make dev`) |
| `make test-mysql` | tests du module Hôtel sur un MySQL 8.4.13 jetable (contraintes, colonnes calculées, verrous) : à lancer après toute migration ; fait aussi en CI |
| `make browser` | tests navigateur (Pest browser, Chromium, ordinateur et mobile) dans l'image `navigateur` (≈ 1,9 Go, construite au premier lancement) |
| `make lint` | vérifie sans rien modifier : Pint, Larastan (niveau 6), Rector (`--dry-run`) |
| `make fix` | applique Rector puis Pint ; relire le diff avant de commiter |
| `make fresh` | `migrate:fresh --seed` sur la base de dev (compte fictif affiché à la fin) |
| `make shell` / `make mysql` / `make logs` / `make stop` | shell PHP, console MySQL, journaux, arrêt (la base est conservée) |

- Site http://localhost:8000, mails capturés par Mailpit http://localhost:8025, rechargement à chaud par Vite (5173). Ports publiés sur `127.0.0.1` seulement ; si un autre projet les occupe, les déclarer **dans `.env`** (`DEV_PORT_APP=8001`, `DEV_PORT_MAIL=8026`, `DEV_PORT_VITE=5174` : Compose lit le `.env` du dossier) pour que `make dev` et le navigateur piloté (`make mcp-navigateur`, lancé par Claude Code) utilisent les mêmes ; en ligne de commande, ils ne valent que pour cette commande.
- Dans le conteneur, `DB_*` (MySQL `db`) et `MAIL_*` (Mailpit) viennent de `docker-compose.dev.yml` et priment sur le `.env` local.
- **Les tests ne touchent jamais la base de dev** : `phpunit.xml` force SQLite en mémoire, mail `array` et file `sync` (`<env force="true">` **et** `<server>` : Laravel lit `$_SERVER` en premier) ; `EnvironnementDeTestTest` échoue si cette garde saute. Les tests utilisent toujours le build, jamais le serveur Vite (`tests/TestCase.php`). Deux suites lancées en même temps partagent le disque de `Storage::fake` et se vident l'une l'autre : donner à chacune son dossier (`-v <dossier>:/var/www/html/storage/framework/testing`).
- Commande PHP ponctuelle : `docker compose -f docker-compose.dev.yml run --rm --no-deps app <commande>` (ou `exec app` si `make dev` tourne). **Jamais de `docker compose` sans `-f`** : le dépôt n'a pas de compose par défaut, volontairement.
- En CI, les mêmes cibles sans Docker : `make lint PHP= NPM=npm`, `make test PHP= NPM=npm`.

### Qualité : ce qui échoue avant les tests métier
- **Tests en Pest 5** (`tests/Pest.php`) : les nouveaux tests s'écrivent en Pest (`test()`, `it()`, `expect()`) ; les classes PHPUnit existantes restent acceptées (Pest les exécute).
- **Tests d'architecture** (`tests/Unit/ArchitectureTest.php`, dans `make test`) :
  - pas de `dd`, `dump`, `var_dump`, `die`, `print_r`… ni de fonction dangereuse (`eval`, `md5`…) ;
  - `env()` seulement dans `config/` ;
  - contrôleurs nommés `*Controller`, sans `DB`, `Mail` ni `Http` en direct (passer par une Action ou un Service) ;
  - **aucun module ne dépend d'un autre** sauf dépendance déclarée dans `DEPENDANCES_ENTRE_MODULES` (modules découverts dans `app/*`, hors `Http`, `Models`, `Providers`). Un nouveau module y est soumis d'office ; une dépendance légitime se déclare là, jamais en affaiblissant la règle.
- **Larastan niveau 6** (`phpstan.neon`, sans baseline) : types des tableaux compris (`array<string, mixed>`, formes `array{…}`, `list<…>`). Une erreur se corrige ; une exception se déclare dans `phpstan.neon`, ciblée et commentée.
- **Rector** (`rector.php` : versions PHP et Laravel de `composer.json`) : `make lint` et la CI vérifient seulement ; `make fix` réécrit en local. Règle écartée : dans `withSkip`, avec sa raison.
- **Tests front (Vitest)** : un composable ou une fonction pure a son test à côté (`useCompany.ts` → `useCompany.test.ts`), environnement `happy-dom`, Inertia simulé par `vi.mock('@inertiajs/vue3')` ; lancés par `make test`, typés par `vue-tsc`.
- **Tests navigateur** (`tests/Browser/`, Pest browser) : les parcours clés en vrai Chromium, chacun sur ordinateur **et** mobile (`->with('appareils')`, helper `ouvrir()` de `tests/Pest.php`, qui attend la fin des chargements). `RefreshDatabase`, factories et `Mail::fake()` fonctionnent : l'application tourne dans le même processus. Lancés par **`make browser`**, pas par `make test` ; en CI au lot 7.
  - Sélecteurs : Pest ne prend pour du CSS qu'un sélecteur « explicite » (qui commence par `#`, `.`, `[` ou contient `>`, `:`…) ; sinon il cherche un `id` ou un `name`. Écrire `#contenu h1`, pas `main h1`.
  - Image `navigateur` (`docker/navigateur/Dockerfile`) : PHP 8.4.27 Debian, Node 22, Chromium (Pest lance Playwright dans le même conteneur que PHP ; pas de navigateurs Playwright pour Alpine).
  - **Playwright figé à `1.63.0` exactement** (`package.json` et `PLAYWRIGHT_VERSION` de l'image, vérifiés par `make browser`) : les versions suivantes arrêtent `playwright run-server` quand son entrée standard se ferme, ce que fait Pest. À relever quand pestphp/pest-plugin-browser publiera le correctif (PR #348), puis `docker compose -f docker-compose.dev.yml build navigateur`.
  - Un parcours ajouté au projet (page clé, formulaire) a son test navigateur ; un test de la brique admin s'ajoute aussi aux `FICHIERS` de `scripts/retirer-admin.sh`.
- `~/.local/bin/dphp` (image `mbk-php-dev`) reste l'outil des **anciens projets** qui n'ont pas de `Makefile`.

### Recherche documentaire obligatoire avant de coder
Consulter la documentation officielle (WebSearch/WebFetch) pour :
- une fonctionnalité spécifique de **Tailwind CSS v4** (syntaxe, utilitaires, configuration) ;
- un paquet Laravel ou npm non trivial ;
- l'API d'un service tiers (Stripe, S3, services mail…) ;
- une fonctionnalité récente de Laravel 13, Vue 3 ou Inertia v3 ;
- une montée de version majeure de Docker / Docker Compose (ex. Docker 29 abaisse la limite `nofile` des containers à 1024) ;
- tout doute de compatibilité entre versions.

Ne jamais supposer une API ou une syntaxe — vérifier.

## Sécurité PHP — PHP2Shell (CVE-2026-109618 / CVE-2026-109619)
RCE non authentifiée (CVSS 9.2) : corruption mémoire lors de la gestion OOM (109618) et use-after-free sur un état survivant entre requêtes (109619). PHP 5.4 → 8.5 ; exploitation active (CISA KEV depuis le 26/10/2026).

| Branche | Version minimale |
|---|---|
| 8.2 | 8.2.35 |
| 8.3 | 8.3.36 |
| 8.4 | **8.4.27** |
| 8.5 | 8.5.12 |

- `Dockerfile` : **tag exact** (`php:8.4.27-fpm-alpine`, jamais `php:8.4-fpm-alpine`) **et** garde de construction : `RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.27", ">=") ? 0 : 1);'` (présente ici).
- `composer.json` : `"php": "^8.4.27"`.
- Avant tout déploiement ou reprise d'un projet existant : vérifier la version PHP de chaque container (skill `vps-intervention`).

---

## Workflow et skills

| Skill | Quand |
|---|---|
| `superpowers:brainstorming` | Avant toute création de fonctionnalité ou de composant |
| `superpowers:writing-plans` | Tâche multi-étapes, avant de toucher au code |
| `superpowers:executing-plans` | Exécuter un plan écrit, avec points de revue |
| `superpowers:subagent-driven-development` | Plan à tâches indépendantes |
| `superpowers:dispatching-parallel-agents` | 2+ tâches indépendantes sans état partagé |
| `superpowers:test-driven-development` | Avant d'écrire le code d'implémentation |
| `superpowers:systematic-debugging` | Bug ou test rouge, avant de proposer un correctif |
| `superpowers:verification-before-completion` | Avant de déclarer une tâche terminée |
| `superpowers:requesting-code-review` | Avant tout merge ou livraison |
| `superpowers:finishing-a-development-branch` | Implémentation terminée |
| `superpowers:using-git-worktrees` | Isoler une fonctionnalité du workspace courant |
| `frontend-design` | Tout composant Vue, page, layout |
| `code-simplifier` / `simplify` | Revue qualité après un module / sur le code récemment modifié |
| `security-guidance` + sous-agent `relecteur-securite` | Avant de livrer : auth, validation, exposition de données |
| `laravel-boost` (MCP) | Schéma et requêtes de la base de dev, dernière erreur, logs, doc à la version installée (`search-docs`) : voir « Laravel Boost » en fin de fichier |
| sous-agent `testeur` | Écrire et lancer les tests sans toucher au code applicatif |

Circuit d'un **nouveau module** : brainstorming → writing-plans → subagent-driven-development → scaffolding backend (models, migrations, services) → `frontend-design` → TDD → verification-before-completion → relecture sécurité → `code-simplifier`. Petite tâche : directement + tests ; fonctionnalité : mode plan.

---

## Architecture
Avant d'écrire la moindre ligne : **domaine métier** et entités, **modules** (une responsabilité chacun), **flux de données** entre modules, **points d'extension** prévisibles.
- La structure des dossiers **reflète le domaine**, pas le framework (`app/Catalog/`, `app/Orders/`, `app/Payments/`, pas `app/Models/` à plat).
- SRP strict ; dépendances vers l'intérieur (domaine indépendant du framework) ; modules faiblement couplés, hautement cohésifs.
- Pas de sur-ingénierie : la bonne complexité pour le projet.

## Backend Laravel
```
app/
├── {Module}/
│   ├── Models/
│   ├── Services/        # Logique métier complexe
│   ├── Actions/         # Opération atomique et réutilisable (une Action = un verbe métier)
│   ├── Repositories/    # Abstraction DB si la logique est complexe
│   ├── Events/
│   ├── Listeners/
│   └── Http/
│       ├── Controllers/ # Minces — délèguent aux Services/Actions
│       └── Requests/    # Validation, jamais dans le contrôleur
```
- Contrôleurs : 5 méthodes RESTful au plus, aucune logique métier.
- Validation : toujours dans les Form Requests, avec `attributes()` en français.
- Eloquent : scopes pour les requêtes récurrentes ; pas de logique dans les vues.
- Autorisation : **policies** Laravel, jamais de vérification inline.
- Queues : tout traitement lourd (email, PDF, notifications) en tâche de fond — **donc un worker en prod** (service `queue`). Les Mailables en file déclarent `$tries` et `$backoff`.
- Formulaires publics et routes qui envoient un mail : `throttle` sur la route POST, envoi unique (l'IP du VPS est sous surveillance d'Outlook : un envoi abusif bloque le mail de tous les sites).
- Tests : Feature pour les endpoints, Unit pour les Services ; en Pest pour les nouveaux (voir « Qualité »).

Paquets selon le besoin (rien par défaut) : auth `laravel/breeze` ou `laravel/jetstream` ; rôles `spatie/laravel-permission` ; médias `spatie/laravel-medialibrary` ; paiement `laravel/cashier-stripe` ; API `laravel/sanctum` ; multi-tenant `stancl/tenancy` ; PDF `barryvdh/laravel-dompdf` ; Excel `maatwebsite/excel`.

## Frontend Vue 3
```
resources/js/
├── components/
│   ├── ui/              # Atomiques (Button, Input, Modal, Badge…)
│   ├── layout/          # Header, Footer, Sidebar, Nav
│   └── {feature}/       # Composants métier
├── pages/               # Pages Inertia (une page = une route) — minuscule : défaut d'inertia-laravel (pages.paths)
├── layouts/             # Public, Auth, Admin
├── composables/         # Logique réutilisable (useCart, useToast…)
├── stores/              # Pinia — état vraiment global uniquement
└── utils/               # Fonctions pures
```
- Composition API + `<script setup lang="ts">` systématiquement ; props typées par `defineProps<{…}>()` (+ `withDefaults`), émissions par `defineEmits<{…}>()` ; pas de mutation de props.
- **TypeScript strict** (`tsconfig.json` : `strict`, `noUncheckedIndexedAccess`), vérifié par `vue-tsc` dans `make lint` et la CI. **Jamais de `any`, de `@ts-ignore` ni de `@ts-expect-error`** : typer, ou restreindre avec une garde (`instanceof`, `typeof`).
- **Types partagés dans `resources/js/types/global.d.ts`** : props partagées d'Inertia (`InertiaConfig.sharedPageProps`, alignées sur `HandleInertiaRequests::share()` et `MetaDePage`), `Entreprise` (`config/company.php`), `MessageContact`, `Pagination<T>`. **Une prop ajoutée côté Laravel se déclare ici** (prop partagée) ou dans le `defineProps` de la page, sinon `vue-tsc` échoue en l'utilisant.
- Champs de formulaire : `($event.target as HTMLInputElement).value` (la cible d'un événement n'est pas typée).
- **TypeScript 6, pas 7** : `vue-tsc` (Volar) n'est pas compatible avec le compilateur natif de TS 7 ; `package.json` le tient en `~6.0`.
- **Routes typées (Laravel Wayfinder) : pas adoptées** pour l'instant. Le plugin Vite lance `php artisan wayfinder:generate` à chaque build, or les assets se construisent sans PHP (étape `vite_builder` du Dockerfile, conteneur `vite`) ; le paquet est en bêta. Routes écrites en dur (`'/contact'`) en attendant.
- `ui/` : réutilisables, sans logique métier ; les champs de formulaire passent leurs attributs au contrôle natif (`inheritAttrs: false` + `v-bind="$attrs"`, sinon `name`/`autocomplete` tombent sur le `<label>`).
- Logique complexe dans `composables/` ; Inertia v3 pour le routage (pas de double routage) ; Pinia seulement pour l'état global (panier, utilisateur).
- Avec SSR : `window` / `document` uniquement dans `onMounted`.

## UI/UX
Interfaces distinctives, modernes, mémorables — jamais génériques. Identité propre dans le CSS principal :
```css
@import "tailwindcss";
@theme {
  --color-primary-*: /* palette complète */;
  --color-secondary-*: /* palette complète */;
  --font-sans: 'Inter Variable', sans-serif;
  --font-display: 'Cal Sans', sans-serif;
  --radius-*: /* cohérent sur tout le projet */;
}
```
- Mobile-first ; espacements Tailwind (pas de valeurs arbitraires) ; 3 niveaux typographiques au plus.
- États hover, focus, disabled, loading sur tous les éléments ; transitions 150-300 ms.
- `ui/Button.vue` avec variants (primary, secondary, ghost, danger) et tailles.
- Feedback systématique : loaders, toasts, états vides ; images absentes ou en erreur avec rendu de repli (le contenu client arrive souvent après le site).
- Accessibilité : `aria-*`, clavier, focus visible, lien d'évitement, contrastes WCAG AA **mesurés** (`node scripts/check-contrast.mjs` ; blanc sur un orange vif peut échouer).
- Polices **auto-hébergées** (`@fontsource/*` via Vite), jamais Google Fonts (RGPD).
- À éviter : interface « IA » sans personnalité, couleurs et polices par défaut, états manquants, animations lentes ou excessives.

---

## Docker
- **Tags exacts** partout (`mysql:8.4.13`, `nginx:1.30.5-alpine`, `composer:2.11.1`…), jamais `latest` ni majeur seul.
- **`.dockerignore`** : exclut `.env` et `.env.*` (sauf `.env.example`), `database/*.sqlite`, docs, scripts. Un `.env` ne va **jamais** dans une image (ancien projet qui l'y intègre encore : propriétaire `www-data` + garde qui fait échouer la construction s'il est illisible — Laravel ignore un `.env` illisible sans erreur).
- `docker-compose.prod.yml` : services `app`, `web`, `queue`, `scheduler`, `db` (+ `ssr` pour un site à référencer) ; `restart: unless-stopped` ; `container_name` explicite ; **aucun `ports:`** ; **jamais `env_file:`** (variables OS qui écrasent silencieusement le `.env` Laravel) ; secrets MySQL par substitution `${…}` depuis le `.env` du dossier.
- Réseaux : base sur un réseau interne ; **seul `web`** sur le réseau externe `sites_network`.
- Volumes nommés pour `storage` (obligatoire) et la base. **Jamais de SQLite dans un container** (effacée à chaque déploiement).
- Worker `queue` (même image que `app`, `user: www-data`, `queue:work --tries --backoff --timeout --max-time`, `stop_grace_period`) dès que `QUEUE_CONNECTION` ≠ `sync` ; l'image contient `pcntl`.
- **Pas de compose de développement dans un dossier de production** (un `docker compose up` sans `-f` lancerait phpMyAdmin, Mailpit, une base vide). En prod : `docker compose -p <projet> -f docker-compose.prod.yml`.
- Le `.env` est injecté par `deploy.sh` dans chaque container qui exécute `artisan` (`app`, `queue`, `scheduler`) avant leur démarrage (`tar | docker cp -a`).
- nginx du site → PHP-FPM : jamais `fastcgi_pass app:9000;` en dur (recréer `app` sans `web` → nouvelle IP → 502). Toujours `resolver 127.0.0.11 valid=10s ipv6=off; set $php_upstream app:9000; fastcgi_pass $php_upstream;`.
- `deploy.sh` lance `company:check` (et `admin:check` avec la brique admin) dans un container jetable **avant** `up -d` : un échec laisse l'ancienne version en ligne.
- Redis seulement si le projet le justifie. Ne jamais commiter `.env` ; `.env.example` et `.env.production.example` toujours à jour.

## Laravel en production
- **`env()` uniquement dans `config/`** (retourne `null` avec le cache de config) ; `config()` partout ailleurs.
- `LOG_CHANNEL=stderr` (logs visibles dans `docker logs` / Dozzle).
- Derrière le proxy : `$middleware->trustProxies(at: '*')` dans `bootstrap/app.php` (sinon URLs `http://` → contenu mixte, et `throttle` global sur l'IP du proxy) ; `SESSION_SECURE_COOKIE=true`.
- Locale : `APP_LOCALE=fr`, `APP_FALLBACK_LOCALE=fr`, `lang/fr/validation.php`.
- Assets statiques (images, tampons, logos) dans `public/`, pas dans `storage/` (volume vide au premier déploiement).
- Seeders de production **idempotents** : `firstOrCreate`, mots de passe via une variable déclarée dans `config/`.
  - Contenu dont le code est la seule source (sans back-office) : `updateOrCreate` sur une clé stable (`slug`) + suppression des lignes absentes du seeder ; revenir à `firstOrCreate` dès qu'un back-office l'édite.
  - Comptes admin du squelette : définis par le `.env` (`ADMIN_*`, `CLIENT_*`), alignés à chaque déploiement (mot de passe changé, compte retiré = supprimé).

### Référencement
- **Titre et description de chaque page publique dans `app/Seo/Pages.php`** (rendus par le serveur, partagés à Vue) ; jamais en dur dans une page Vue (sauf pages d'erreur). `MetaPagesTest` échoue si une route publique manque. Titre de l'accueil = le métier (+ la zone si le client en a une : la demander, ne jamais l'inventer) ; 60 caractères max avec le nom du site, description 160.
- **SSR obligatoire pour un site vitrine** et pour les pages publiques d'une application à trouver sur Google (Bing, réseaux sociaux et IA n'exécutent pas le JavaScript) : service `ssr`, repli automatique sur le rendu navigateur, admin et connexion exclues. Application sans pages à référencer : `scripts/retirer-ssr.sh`.
- Données structurées (`app/Seo/DonneesStructurees.php`) sans téléphone ni adresse par défaut ; sitemap avec `lastmod`, sans les pages légales ; `/index.php` en 301.

## CI/CD — GitHub Actions
- `ci.yml` et `deploy.yml` (`workflow_run` sur CI réussie → SSH → `deploy.sh`). La CI tourne sur `main` et sur les PR vers `main`, **par les mêmes cibles `make` qu'en local** (préfixes vidés : `PHP= NPM= NAV=`) :

  | Job | Lance |
  |---|---|
  | `lint` | `make lint` : Pint, Larastan, Rector (`--dry-run`), `vue-tsc` |
  | `tests` | `make test` : build Vite, Vitest, tests PHP (dont l'architecture) ; + tests des scripts de retrait (squelette seulement) |
  | `tests-navigateur` | `make browser` : `tests/Browser` en Chromium (Playwright 1.63.0 de `package.json`, navigateurs en cache par version) ; en cas d'échec, captures dans l'artefact `captures-tests-navigateur` (7 jours) |
  | `tests-vitrine`, `tests-application` | squelette seulement : `make lint` + `make test` après `retirer-admin.sh` / `retirer-ssr.sh` |

  Durée mesurée de bout en bout : 50 à 65 s avec le cache des navigateurs, ≈ 70 s sans (jobs en parallèle ; le plus long : les tests navigateur, dont 15 à 26 s de paquets système Chromium réinstallés à chaque run). Un nouveau push sur une PR annule le run précédent (`concurrency`) ; jamais sur `main`.
- Actions **épinglées par SHA complet** avec la version en commentaire (`uses: owner/action@<sha40> # vX.Y.Z`) ; `permissions` minimales (`contents: read` en CI, `{}` en deploy) ; `concurrency` sur le déploiement.
- Garde `vars.DEPLOY_ENABLED == 'true'` : le CD ne s'active qu'après la mise en service.
- **Clé SSH dédiée par projet, restreinte** : `command="bash /var/www/<projet>/deploy.sh",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty`. Secrets `VPS_HOST`, `VPS_USERNAME`, `VPS_SSH_KEY`.
- `deploy.sh` : contrôles de configuration avant mise en ligne, verrou `flock`, contrôle HTTP final via le proxy (`--resolve <domaine>:443:127.0.0.1`), contrôle du worker (en marche, stable, sans erreur).

---

## Checklist avant livraison

**Application**
- [ ] Architecture modulaire adaptée au domaine
- [ ] Design system dans `@theme` (couleurs, typo, espacements), polices auto-hébergées
- [ ] Tous les états UI (loading, erreur, vide, succès) ; images avec rendu de repli
- [ ] Responsive mobile-first ; contrastes WCAG AA mesurés
- [ ] Validation (messages en français) et autorisation par policies ; `throttle` sur les formulaires publics
- [ ] `.env.example` et `.env.production.example` à jour et documentés
- [ ] Migrations propres, seeders idempotents
- [ ] `env()` uniquement dans `config/`
- [ ] Assets statiques dans `public/`
- [ ] SEO : chaque page publique dans `app/Seo/Pages.php` (`MetaPagesTest` vert) ; SSR gardé pour une vitrine, retiré d'une application sans pages à référencer
- [ ] `make lint` (Pint, Larastan, Rector) et `make test` (dont l'architecture) verts

**Déploiement**
- [ ] Tous les `À ADAPTER` traités, thème neutre et image de partage remplacés, section « Ce projet » remplie
- [ ] `php artisan company:check` vert avec les vraies informations légales (relues par le client)
- [ ] Image : PHP ≥ 8.4.27 (garde), tags exacts, aucun `.env` dans l'image
- [ ] `scripts/smoke-test-deploy.sh` vert en local avant la première mise en production
- [ ] `trustProxies`, `SESSION_SECURE_COOKIE=true`, `LOG_CHANNEL=stderr` dans le `.env` de prod
- [ ] Worker `queue` en place si des jobs ou mails sont en file
- [ ] Fichier proxy avec `resolver` + `set $upstream`, `nginx -t` OK, certificat apex + www (skill `proxy-certificat`)
- [ ] Mail du domaine : SPF / DKIM / DMARC + mail-tester ≥ 9/10 ; un vrai envoi de formulaire reçu (skill `mail-domaine`)
- [ ] CI/CD : actions épinglées, clé SSH restreinte, `DEPLOY_ENABLED`, un push → CI → Deploy verts
- [ ] Base incluse dans la sauvegarde nocturne (`backup.log`)
- [ ] HTML servi contrôlé sans JavaScript : `curl -s https://<domaine>/<page>` → un seul `<title>`, une seule `meta description`, une seule canonical, titres tous différents, `<h1>` présent avec SSR ; `curl -sI https://<domaine>/index.php` → 301 ; sitemap déclaré dans Google Search Console
- [ ] Mentions légales et information RGPD présentes avant l'annonce publique

---

## Navigateur piloté par Claude (MCP Playwright)
Serveur MCP `playwright` (`.mcp.json` → `make mcp-navigateur`, pré-approuvé par `.claude/settings.json`) : Claude ouvre, clique et capture **les pages qu'il construit** dans `make dev`.
- **`make dev` d'abord**, puis `browser_navigate` vers `http://localhost:<DEV_PORT_APP>` (8000 par défaut). Sinon `/mcp` le montre en échec, avec le message « lancer d'abord : make dev ».
- **Règle** : une page, un composant ou un formulaire construit ou modifié est **ouvert et capturé** (ordinateur, puis mobile via `browser_resize` à 390 × 844) et la capture est regardée **avant d'annoncer « terminé »**. Vérifier aussi `browser_console_messages` (aucune erreur).
- Captures : appeler `browser_take_screenshot` **sans `filename`** (un nom relatif part dans le conteneur et se perd) ; le fichier arrive dans **`.playwright-mcp/`** (ignoré par Git), même si l'outil affiche le chemin du conteneur (`captures/…`). Le lire avec l'outil Read.
- **Isolé** : conteneur `navigateur-mcp` (image officielle `mcr.microsoft.com/playwright/mcp`, tag exact + digest), Chromium sans tête, profil en mémoire (`--isolated`), **seules les origines locales** autorisées (site, Vite, Mailpit ; tout autre site est bloqué : `ERR_BLOCKED_BY_CLIENT`). Pour lire une page Internet, utiliser WebFetch, pas ce navigateur.
- `docker/playwright-mcp/config.json` fait résoudre `localhost` vers la machine (`--host-resolver-rules=MAP localhost host.docker.internal`) : la page et les scripts de Vite (`http://localhost:5173`) se chargent comme dans un vrai navigateur (même `Host`, même CORS).
- **Versions indépendantes** : ce serveur embarque son propre Playwright (1.66 alpha dans `@playwright/mcp` 0.0.87). Le Playwright **1.63.0 figé** de `package.json` ne sert qu'à `make browser` (Pest) : ne pas les aligner.

## Laravel Boost (MCP et consignes)
`laravel/boost` (dev seulement : absent de l'image de prod, inactif pendant les tests).
- **Serveur MCP** `laravel-boost` : `.mcp.json` lance `make mcp`, c'est-à-dire `php artisan boost:mcp` **dans le conteneur `app`** (entrée standard transmise). Il faut donc **`make dev` d'abord** ; sinon `/mcp` le montre en échec avec le message « lancer d'abord : make dev ». Pré-approuvé par `.claude/settings.json` une fois le dossier approuvé dans Claude Code.
- Outils utiles : `database-schema` et `database-query` (base MySQL de dev), `last-error` et `read-log-entries`, `browser-logs`, `search-docs` (doc Laravel / Inertia / Tailwind à la version installée : **à consulter avant de supposer une API**), `get-absolute-url`.
- Consignes ci-dessous et skills de `.claude/skills/` **générées** par Boost : ne pas les modifier à la main. Mise à jour : `make boost` (`boost:update`), puis relire le diff. Sont exclues (`config/boost.php`, `guidelines.exclude`) les consignes qui contredisent ce fichier : Laravel Cloud, Artisan / Tinker / Pint lancés sur l'hôte, `make:` qui range hors des modules, « une seule racine » en Vue. Un fichier créé par `php artisan make:…` se déplace dans `app/<Module>/` (namespace compris).
- **Ce fichier prime sur le bloc Boost en cas de contradiction.** En particulier :
  - les commandes `php artisan …`, `composer …`, `vendor/bin/…` qu'il cite se lancent **dans le conteneur** (`make test`, `make lint`, ou `docker compose -f docker-compose.dev.yml exec -T app <commande>`), jamais sur l'hôte ;
  - formatage et analyse : `make lint` (vérifie), `make fix` (corrige) ;
  - SSR : le squelette utilise son service `ssr` et `app/Seo/ServiceSsr.php`, pas `@inertiajs/vite`.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
