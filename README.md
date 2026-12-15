# laravel-socle

Squelette des projets DevMeb : sites vitrines et applications web déployés sur le VPS IONOS derrière le reverse proxy nginx partagé. Il porte le socle technique validé en production (extrait de MBK ISOLATION), **sans identité visuelle ni métier**.

**Démarrer un projet : suivre [`NOUVEAU-PROJET.md`](NOUVEAU-PROJET.md).**

## Contenu

- **Stack** : Laravel 13 (PHP ≥ 8.4.27), Inertia v3, Vue 3 `<script setup>`, Tailwind v4 (`@theme`), police auto-hébergée.
- **Socle** : français par défaut (validation comprise), `trustProxies` derrière le proxy, pages d'erreur 404/500, meta SEO et Open Graph rendues par le serveur, layout public accessible (lien d'évitement, menu mobile, focus visible), composants `ui/` (Button, Input, Select, Textarea, Toast), thème neutre à remplacer.
- **Pages légales** : mentions légales et politique de confidentialité alimentées par `config/company.php` ; `php artisan company:check` (appelé par `deploy.sh`) bloque une mise en production incomplète.
- **Contact** : formulaire enregistré en base puis envoyé par mail en file d'attente, champ piège anti-robots, limite d'envoi, purge après 12 mois.
- **Statistiques** : emplacement désactivé par défaut (`ANALYTICS_SCRIPT_URL`, `ANALYTICS_SITE_ID`), prévu pour un outil auto-hébergé sans cookie.
- **Brique admin (optionnelle)** : connexion limitée en tentatives, deux comptes (`ADMIN_*` et `CLIENT_*`) créés par seeder, espace `/admin` avec la liste des messages de contact. Retrait pour un site vitrine : `bash scripts/retirer-admin.sh`.
- **Référencement** : titre et description de chaque page dans `app/Seo/Pages.php` (rendus par le serveur, contrôlés par les tests), sitemap avec `lastmod`, données structurées, `/index.php` en 301. **Rendu serveur (SSR)** par un service Node : gardé pour les vitrines et les pages publiques à référencer, retiré d'une application sans pages à référencer par `bash scripts/retirer-ssr.sh`.
- **Développement local** : `make dev` démarre PHP 8.4.27 (même base que l'image de prod), MySQL 8.4, Mailpit et Vite dans `docker-compose.dev.yml` ; `make test`, `make lint`, `make fresh`, `make shell` (`make` pour la liste). Pas de compose par défaut, volontairement.
- **Qualité** : tests en Pest 5, dont des tests d'architecture (modules indépendants, contrôleurs minces, `env()` dans `config/`, ni `dd` ni `dump`) ; Larastan niveau 6, Rector et TypeScript strict (`vue-tsc`), vérifiés par `make lint` et la CI ; `make fix` corrige. Tests front Vitest (`make test`) et tests navigateur Pest browser sur ordinateur et mobile (`make browser`).
- **Navigateur piloté par Claude** (dev) : serveur MCP `playwright` en conteneur isolé (`make mcp-navigateur`), limité au site local, pour ouvrir et capturer les pages construites.
- **Laravel Boost** (dev) : serveur MCP `laravel-boost` lancé dans le conteneur (`make mcp`, déclaré dans `.mcp.json`), consignes dans `CLAUDE.md` et skills dans `.claude/skills/`, mises à jour par `make boost`.
- **Déploiement** : Dockerfile 5 stages (dont `ssr`), `docker-compose.prod.yml` (app, web, queue, scheduler, ssr, db), `deploy.sh`, smoke test local, CI (variantes complète, vitrine et application sans SSR) et CD GitHub Actions, gabarit du reverse proxy, guide de mise en service (`deploy/README.md`).

Les fichiers de déploiement gardent des repères (`__PROJET__`, `__PREFIX__`, `__PROJET_DB__`, `__DOMAINE__`, `__NOM_SITE__`) remplacés à la création d'un projet.

## Vérifier le squelette

```bash
make test && make lint
bash tests/scripts/retirer-admin.test.sh
bash tests/scripts/retirer-ssr.test.sh
node scripts/check-contrast.mjs
```

Le smoke test de déploiement (`scripts/smoke-test-deploy.sh`) se lance sur une copie dont les repères sont remplacés (voir `NOUVEAU-PROJET.md`, étape 3), avec des noms de containers qui n'existent pas sur la machine.

## Entretien

- Avant chaque nouveau projet : dépendances à jour et CI verte (étape 0 du guide).
- Toute amélioration validée sur un projet est reportée ici avec ses tests.
- Ce dépôt est la source unique des fichiers de déploiement : `~/.claude/templates/laravel-docker/` ne fait que renvoyer ici.
- Conception et plan : `docs/superpowers/`.
