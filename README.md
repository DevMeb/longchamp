# Le Longchamp — gestion d'un hôtel social

Application web de gestion d'un **hôtel social de 15 chambres**, utilisée au quotidien par le gérant sur ordinateur et sur téléphone (PWA). Elle remplace les tableurs et la facturation à la main : environ **13 réservations par mois**, factures générées automatiquement.

> Dépôt public à titre de démonstration. Toutes les données du code, des seeders et des tests sont **fictives**.

## Fonctionnalités

- **Chambres et locataires** : entrée et sortie, changement de chambre, départ prévu, correction ou annulation d'une entrée.
- **Facturation** : factures mensuelles générées automatiquement, numérotation sans trou, avoirs et nouvelles versions (un PDF émis n'est jamais réécrit).
- **Encaissements** : paiements du locataire et de la **CAF**, répartition sur les factures, trop-perçu, caution et remboursements, avec la vue « qui doit quoi ».
- **États des lieux** sur téléphone : photos, signature, PDF archivé.
- **Alertes** (loyers en retard, CAF en retard…) recalculées chaque nuit, et **journal d'activité** de toutes les opérations.
- Comptes, rôles et permissions ; connexion sans inscription publique.

## Stack

Laravel 13 (PHP 8.4) · Inertia v3 · Vue 3 + **TypeScript strict** · Tailwind CSS v4 · MySQL 8.4 · DomPDF · Docker · GitHub Actions

## Architecture et qualité

- **Code organisé par domaine** : un module `Hotel` et un socle commun (`Accounts`, `Activity`, `Money`, `Numbering`, `Documents`, `Alerts`, `Monitoring`…). Un test d'architecture empêche le socle de dépendre d'un module, pour ajouter plus tard Bar, Tabac et PMU sans couplage.
- **Logique métier dans des Actions** (`app/Hotel/Actions` : `CheckIn`, `RecordPayment`, `IssueInvoice`, `SettleDeposit`…) : une opération = une transaction, avec verrou et journal.
- **Montants en centimes**, soldes calculés et jamais stockés ; fuseau horaire de Paris maîtrisé.
- **Tests** : plus de 280 tests Pest (feature, unitaires, architecture), tests MySQL des contraintes et des verrous, tests front Vitest, et tests navigateur (Chromium, ordinateur et mobile 375 / 390 px).
- **Analyse statique** : Larastan niveau 6, Rector, Pint, `vue-tsc`.
- **CI/CD** : lint et tests sur chaque pull request, puis déploiement automatique sur VPS (Docker Compose, Nginx) après une CI verte sur `main`.
- **Sécurité et RGPD** : aucune donnée réelle dans le dépôt, mots de passe de 14 caractères minimum, journal sans données personnelles, photos et signatures sur disque privé.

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
