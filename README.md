# Le Longchamp

Application privée de gestion du Longchamp. Premier module : l'**hôtel social** (chambres, locataires, factures, encaissements, CAF). Bar, Tabac et PMU viendront ensuite, chacun dans son module séparable.

Laravel 13 (PHP ≥ 8.4.27) · Inertia v3 · Vue 3 · TypeScript strict · Tailwind v4 · MySQL 8.4. Projet issu de `DevMeb/laravel-socle`. Conventions et règles du projet : [`CLAUDE.md`](CLAUDE.md).

## Développer

```bash
make dev      # démarre tout ; http://localhost:8000
make fresh    # base de dev neuve, avec un compte FICTIF affiché à la fin
make test     # tests PHP (et front)
make browser  # tests dans un vrai navigateur, ordinateur et téléphone
make lint     # Pint, Larastan, Rector, vue-tsc ; `make fix` corrige
```

Port occupé par un autre projet : `DEV_PORT_MAIL=8026 make dev` (ou `DEV_PORT_APP`, `DEV_PORT_VITE`).

**Jamais de donnée réelle** (nom, loyer, pièce d'identité) dans le code, les seeders, les tests ou les captures.

## Comptes

Pas d'inscription ni de « mot de passe oublié » à l'écran. Création d'un compte, ou nouveau mot de passe :

```bash
php artisan compte:definir patron@exemple.fr --nom="Prénom Nom" --role=patron
```

Pour un compte existant, l'adresse suffit (son nom et son rôle sont gardés). Le mot de passe est demandé au clavier (14 caractères au moins, avec majuscule, minuscule et chiffre). Les appareils déjà connectés sont déconnectés. Rôles et permissions : `config/roles.php`.

## Mettre en ligne

[`deploy/README.md`](deploy/README.md). Avant chaque première mise en ligne ou changement des fichiers de déploiement : `bash scripts/smoke-test-deploy.sh` (pile de production jetable, en local).
