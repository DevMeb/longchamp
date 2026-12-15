# Démarrer un projet à partir du squelette

Guide pour Claude. Mehdi ouvre une session et dit « nouveau projet X, site vitrine » ou « nouvelle appli Y » : suivre ces étapes dans l'ordre, sans en sauter. Règles générales : `~/.claude/CLAUDE.md` (commandes données à Mehdi sans `set -e` et avec le résultat attendu). Conventions techniques : `CLAUDE.md` de ce dépôt, copié dans le projet.

## 0. Squelette à jour

Dans `~/DevMeb/laravel-socle` :

```bash
git pull
docker compose -f docker-compose.dev.yml run --rm --no-deps app composer update
npm update
make boost              # consignes et skills Laravel Boost à jour (relire le diff)
make test && make lint   # tests (Pest, architecture) ; Pint, Larastan, Rector
bash tests/scripts/retirer-admin.test.sh
bash tests/scripts/retirer-ssr.test.sh
```

Tout doit être vert. Vérifier aussi que les images du Dockerfile et de `docker-compose.prod.yml` (PHP ≥ 8.4.27, nginx, mysql, node, composer) n'ont pas de correctif de sécurité en attente. Commiter, pousser, attendre la CI verte (`gh run watch`), tests navigateur compris (job `tests-navigateur`). Ce n'est qu'ensuite qu'on crée le projet.

## 1. Questions à poser à Mehdi

- nom du projet (dossier et dépôt, ex. `boulangerie-martin`) et nom affiché du site (ex. `Boulangerie Martin`) ;
- domaine principal, sans `www` (ex. `boulangerie-martin.fr`) ;
- préfixe des containers, 2 à 6 lettres, unique sur le VPS (ex. `bm` → `bm_app`, `bm_web`…) — vérifier avec `~/vps-audit/vps 'docker ps -a --format "{{.Names}}"'` ;
- **site vitrine** (pas d'espace admin) ou **application** (connexion, espace `/admin`) ;
- pour une application : **des pages publiques doivent-elles être trouvées sur Google** (accueil, tarifs, fonctionnalités) ? Oui → on garde le rendu serveur (SSR), limité aux pages publiques ; non → on le retire (§4) ;
- **référencement** : le métier et les mots-clés que les clients tapent sur Google, et la zone visée (ville, département, ou travail à distance). Ne jamais supposer une zone : elle finit dans les titres et les données structurées ;
- informations légales de l'entreprise si elles sont déjà connues (sinon, plus tard : `company:check` bloquera la mise en production tant qu'elles manquent).

## 2. Création du dépôt

```bash
cd ~/DevMeb
gh repo create DevMeb/<nom> --private --template DevMeb/laravel-socle --clone
mv <nom> <NomEnCamelCase>   # convention des dossiers de ~/DevMeb, ex. BoulangerieMartin
```

Si les permissions de la session refusent `gh repo create`, donner la commande à Mehdi.

## 3. Repères à remplacer

À la racine du nouveau projet :

```bash
grep -rl -I "longchamp\|lgc\|longchamp\|longchamp.devmeb.com\|Le Longchamp" . --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=.git \
  | xargs sed -i -e 's/longchamp/<nom_base>/g' -e 's/longchamp/<nom>/g' -e 's/lgc/<prefixe>/g' \
                 -e 's/longchamp.devmeb.com/<domaine>/g' -e 's/Le Longchamp/<Nom affiché>/g'
mv deploy/proxy/longchamp.devmeb.com.conf deploy/proxy/<domaine>.conf
grep -rn "À ADAPTER" --exclude-dir=vendor --exclude-dir=node_modules .   # traiter chaque occurrence
```

`<nom_base>` : nom MySQL en minuscules avec `_` (ex. `boulangerie_martin`).

Dans `CLAUDE.md`, remplir la section « Ce projet » (type, domaine métier, modules, décisions) et retirer la remarque propre au squelette. Le compléter à l'étape 7, une fois les modules métier définis : c'est lui que Claude lit à chaque session dans ce projet.

Retirer le test propre au squelette (il traque des noms de MBK et donnerait de faux positifs, ex. utilitaire Tailwind `accent-*`) :

```bash
git rm -q tests/Unit/NoMbkLeftoversTest.php
```

## 4. Retirer ce qui ne sert pas : brique admin ou rendu serveur

| Projet | Brique admin | Rendu serveur (SSR) |
|---|---|---|
| Site vitrine | `bash scripts/retirer-admin.sh` | gardé (référencement) |
| Application avec pages publiques à référencer | gardée | gardé, limité aux pages publiques (`app/Seo/ServiceSsr.php`) |
| Application sans pages à référencer | gardée | `bash scripts/retirer-ssr.sh` |

Le SSR fait produire le HTML de chaque page par un service Node (`<prefixe>_ssr`) : les robots qui n'exécutent pas le JavaScript (Bing, réseaux sociaux, IA) voient le contenu. Il n'apporte rien aux pages réservées aux connectés, et impose que le code Vue n'utilise `window` / `document` que dans `onMounted`.

Chaque script refuse de tourner (sans rien modifier) si ses fichiers ont été modifiés sans être commités, si un marqueur manque ou si du code l'utilise ailleurs : le lancer avant tout développement, puis supprimer le script qui n'a pas servi (et son test dans `tests/scripts/`).

```bash
bash scripts/retirer-admin.sh
```

Le script refuse de tourner (sans rien modifier) si la brique a été modifiée ou si du code l'utilise ailleurs : le lancer avant tout développement.

Pour une application, garder la brique et retirer le script, devenu inutile :

```bash
git rm -q scripts/retirer-admin.sh tests/scripts/retirer-admin.test.sh
```

Comptes admin d'une application : ils sont définis par le `.env` (`ADMIN_*`, `CLIENT_*`) et alignés à chaque déploiement. Changer un mot de passe dans le `.env` puis redéployer l'applique ; vider `CLIENT_EMAIL` puis redéployer supprime le compte du client. En production, mots de passe d'au moins 12 caractères (`openssl rand -base64 24`) : `deploy.sh` refuse sinon.

## 5. Installation locale

```bash
make dev
```

Au premier lancement, `make dev` copie `.env.example` en `.env`, installe les dépendances Composer et npm, construit l'image de dev (même PHP que la prod), démarre PHP, MySQL 8.4, Mailpit et Vite, génère la clé et migre. Ensuite :

- renseigner dans `.env` : `APP_NAME`, `SITE_DESCRIPTION` et, pour une application, `ADMIN_EMAIL` / `ADMIN_PASSWORD` (+ `CLIENT_*` si le client a son compte), puis `make fresh` (le seeder refuse un mot de passe vide) ;
- site : http://localhost:8000, mails : http://localhost:8025 (Mailpit), rechargement à chaud actif ; le formulaire de contact écrit à `COMPANY_EMAIL` : la renseigner (même fictive) pour voir ses mails dans Mailpit ;
- vérifier : `make test && make lint`, puis `make browser` (tests navigateur ; la première fois, construction de l'image, ≈ 2 min) ;
- Laravel Boost et navigateur piloté : ouvrir Claude Code dans le projet, accepter d'approuver le dossier, puis `/mcp` doit montrer `laravel-boost` (9 outils, dont `database-schema` et `search-docs`) et `playwright` (navigateur : ouvrir et capturer les pages de `make dev`) connectés. Les deux passent par les conteneurs : `make dev` d'abord ; ports changés : `DEV_PORT_*` dans `.env` ;
- un autre projet occupe un port : `DEV_PORT_APP=8001 DEV_PORT_MAIL=8026 DEV_PORT_VITE=5174 make dev`.

Les `DB_*` et `MAIL_*` du `.env` local ne servent pas dans le conteneur (ils viennent de `docker-compose.dev.yml`) ; les tests tournent toujours sur SQLite en mémoire, jamais sur la base de dev. Arrêt : `make stop` (la base est conservée). Liste des commandes : `make`.

## 6. Premier commit

```bash
git add -A && git commit -m "init: projet <nom> depuis le squelette laravel-socle"
git push
```

## 7. Identité visuelle et métier

Enchaîner sur `superpowers:brainstorming` (identité, contenu, modules métier), puis `superpowers:writing-plans`. À remplacer obligatoirement :

- le thème neutre de `resources/css/app.css` (jetons `primary`, `secondary`, `neutre`, police) puis `node scripts/check-contrast.mjs` avec les paires réellement utilisées ;
- `public/images/og-default.png` (1200 × 630) et `public/favicon.ico`, en incrémentant `?v=` dans `resources/views/app.blade.php` ;
- les pages `Home` et `Exemple`, les liens de `Header.vue` et `Footer.vue` (en TypeScript strict : une prop ajoutée côté Laravel se déclare dans `resources/js/types/global.d.ts` ou dans le `defineProps` de la page) ;
- `app/Seo/Pages.php` : titre et description de **chaque** page publique (le titre de l'accueil porte le métier, et la zone s'il y en a une), sitemap et dates ; une page Vue ne définit jamais son titre elle-même. `tests/Feature/Seo/MetaPagesTest` échoue si une route publique n'y figure pas ;
- `app/Seo/DonneesStructurees.php` : type d'entreprise schema.org, zone servie, données par page (offres, fil d'Ariane).

Chaque module métier va dans `app/<Module>/` : `tests/Unit/ArchitectureTest.php` le soumet d'office à ses règles (pas de dépendance vers un autre module, contrôleurs minces, `env()` seulement dans `config/`). Si un module doit en utiliser un autre, déclarer la dépendance dans `DEPENDANCES_ENTRE_MODULES`. Un fichier créé par `php artisan make:…` atterrit dans `app/Models` ou `app/Http/…` : le déplacer dans son module, namespace compris. Avant chaque commit : `make lint && make test` (`make fix` corrige le formatage et applique Rector). Chaque page clé ou formulaire du projet reçoit son test navigateur dans `tests/Browser/` (ordinateur et mobile), vérifié par `make browser`.

Les textes des mentions légales et de la politique de confidentialité sont des modèles : les faire relire par le client, et les compléter si le projet collecte d'autres données que le formulaire de contact.

## 8. Mise en production

Suivre `deploy/README.md` (DNS, mail du domaine, `.env` du VPS avec les `COMPANY_*`, certificat, premier déploiement, CD). Vérifier l'hébergeur indiqué dans `config/company.php` sur les mentions légales actuelles d'IONOS.

Une fois en ligne, contrôler le HTML réellement envoyé (sans JavaScript) sur chaque page : `curl -s https://<domaine>/<page>` doit contenir un seul `<title>`, une seule `meta description`, une seule canonical, et pour un site avec SSR le `<h1>` de la page ; `curl -sI https://<domaine>/index.php` → 301. Puis déclarer le site et son `sitemap.xml` dans Google Search Console.

## Améliorer le squelette

Toute amélioration validée sur un projet (correctif de déploiement, composant réutilisable, réglage de sécurité) est reportée ici, avec ses tests, puis poussée : la CI vérifie les variantes application et vitrine.
