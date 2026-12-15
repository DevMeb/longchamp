# Mise en service de Le Longchamp sur le VPS

Guide **à suivre une seule fois**. Ensuite, chaque push sur `main` est déployé automatiquement (CI puis CD).

Prérequis à vérifier avant de commencer : DNS de `longchamp.devmeb.com` (A, MX, SPF, DKIM, DMARC) et boîtes `contact@` / `noreply@longchamp.devmeb.com` sur le serveur mail. Ne pas les supposer existantes : `docker exec mailserver setup email list` doit les afficher. Sinon, créer `noreply@longchamp.devmeb.com` sans afficher le mot de passe dans le terminal ni l'historique :

```bash
read -rsp "Mot de passe noreply : " MDP; echo
docker exec mailserver setup email add noreply@longchamp.devmeb.com "$MDP"; unset MDP
```

Toutes les commandes se lancent **sur le VPS**, avec le compte `mehdi`, sauf mention contraire.

## 1. Accès du serveur au dépôt GitHub privé

```bash
ssh -T git@github.com
```

- Réponse `Hi DevMeb! You've successfully authenticated…` : la clé du serveur est une clé du compte GitHub, passer à l'étape 2.
- Réponse `Hi DevMeb/<autre-depot>!` ou refus : la clé est une *deploy key* propre à un autre dépôt. En créer une pour celui-ci :

```bash
ssh-keygen -t ed25519 -f ~/.ssh/lgc_deploy_key -N "" -C "vps-longchamp"
cat ~/.ssh/lgc_deploy_key.pub   # à ajouter sur GitHub : DevMeb/longchamp → Settings → Deploy keys (lecture seule)
cat >> ~/.ssh/config <<'CONF'
Host github-lgc
  HostName github.com
  User git
  IdentityFile ~/.ssh/lgc_deploy_key
  IdentitiesOnly yes
CONF
ssh -T git@github-lgc          # doit répondre Hi DevMeb/longchamp!
```

Dans ce cas, remplacer `git@github.com:` par `git@github-lgc:` à l'étape 2.

## 2. Clone et `.env` de production

```bash
git clone git@github.com:DevMeb/longchamp.git /var/www/longchamp
cd /var/www/longchamp
cp .env.production.example .env
chmod 600 .env
openssl rand -base64 32   # → DB_PASSWORD
openssl rand -base64 32   # → DB_ROOT_PASSWORD
nano .env                 # remplir DB_PASSWORD, DB_ROOT_PASSWORD, MAIL_PASSWORD (boîte noreply@), les COMPANY_* (deploy.sh refuse des mentions légales incomplètes), SITE_DESCRIPTION, et pour une application ADMIN_* / CLIENT_* (mots de passe : openssl rand -base64 24)
```

`APP_KEY` reste vide : `deploy.sh` la génère au premier lancement.

## 3. Certificat HTTPS

Pré-requis : `longchamp.devmeb.com` et `www.longchamp.devmeb.com` pointent vers le VPS (vérifier : `getent hosts longchamp.devmeb.com www.longchamp.devmeb.com`). Le challenge Let's Encrypt est servi par le site par défaut du proxy (`00-default.conf`), aucun fichier provisoire n'est à poser.

```bash
# 3a. Obtention du certificat (longchamp.devmeb.com + www) ; --dry-run d'abord pour ne pas consommer le quota en cas d'erreur
docker compose -f /var/www/proxy/docker-compose.yaml run --rm certbot certonly --dry-run \
  --webroot -w /var/www/certbot -d longchamp.devmeb.com -d www.longchamp.devmeb.com
docker compose -f /var/www/proxy/docker-compose.yaml run --rm certbot certonly \
  --webroot -w /var/www/certbot -d longchamp.devmeb.com -d www.longchamp.devmeb.com

# 3b. Configuration HTTPS
cp /var/www/longchamp/deploy/proxy/longchamp.devmeb.com.conf /var/www/proxy/conf.d/longchamp.devmeb.com.conf
docker exec nginx_proxy nginx -t && docker exec nginx_proxy nginx -s reload
```

**Si `nginx -t` échoue : ne pas recharger, et retirer le fichier immédiatement**, sinon le proxy partagé refusera de redémarrer (cron des certificats à 3 h, reboot) et **tous les sites tomberont** :

```bash
rm /var/www/proxy/conf.d/longchamp.devmeb.com.conf && docker exec nginx_proxy nginx -t
```

Le renouvellement du certificat est ensuite assuré par la cron existante (`/usr/local/bin/renew-certbot.sh`, 3 h).

Tant que l'étape 4 n'est pas faite, `https://longchamp.devmeb.com` renvoie une erreur 502 (le container `lgc_web` n'existe pas encore) : c'est normal, et sans effet sur les autres sites (le proxy résout `lgc_web` à chaque requête, pas au démarrage).

## 4. Premier déploiement

```bash
bash /var/www/longchamp/deploy.sh
```

`deploy.sh` contrôle le domaine en passant par le proxy (`--resolve longchamp.devmeb.com:443:127.0.0.1`). Si `longchamp.devmeb.com` remplace un site existant, ce contrôle porte sur la pile servie par le proxy : vérifier d'abord la nouvelle pile directement (container `lgc_web`, par exemple depuis `sites_network`) avant de basculer le fichier du proxy.

La dernière ligne doit être `Déploiement terminé avec succès.` Le script s'arrête avec un message explicite si la base ne répond pas, si le site ne renvoie pas 200 ou si le worker des emails ne tourne pas.

## 5. Activation du déploiement automatique

Sur GitHub, dépôt `DevMeb/longchamp` → **Settings → Secrets and variables → Actions** :

Le CD utilise une **clé SSH dédiée, restreinte à `deploy.sh`** (elle ne permet ni shell, ni tunnel). Sur le VPS :

```bash
ssh-keygen -t ed25519 -f ~/.ssh/lgc_cd -N "" -C "github-cd-longchamp"
echo "command=\"bash /var/www/longchamp/deploy.sh\",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty $(cat ~/.ssh/lgc_cd.pub)" >> ~/.ssh/authorized_keys
cat ~/.ssh/lgc_cd   # à copier dans le secret VPS_SSH_KEY, puis : rm ~/.ssh/lgc_cd
```

- **Secrets** : `VPS_HOST` = `87.106.98.119`, `VPS_USERNAME` = `mehdi`, `VPS_SSH_KEY` = la clé privée ci-dessus (de `-----BEGIN` à `-----END` inclus).
- **Variables** : `DEPLOY_ENABLED` = `true`.

Pour révoquer le CD : supprimer la ligne `github-cd-longchamp` de `~/.ssh/authorized_keys` sur le VPS.

Tant que `DEPLOY_ENABLED` n'est pas défini, le workflow `Deploy` est ignoré (la CI tourne quand même).

## 6. Vérifications finales

- `https://longchamp.devmeb.com` s'affiche ; `https://www.longchamp.devmeb.com` redirige vers `https://longchamp.devmeb.com`.
- Un vrai message envoyé depuis `/contact` arrive dans la boîte `COMPANY_EMAIL` ; « Répondre » s'adresse au visiteur. Les mentions légales (`/mentions-legales`) affichent les vraies informations, relues par le client.
- Une image ajoutée depuis l'administration (ou servie par une route Laravel) s'affiche en production. En local, `php artisan serve` n'utilise pas nginx et ne montre pas ce genre de panne.
- Un commit sur `main` déclenche `CI` puis `Deploy`, tous deux verts.
- Le lendemain, `/var/backups/mysql/backup.log` contient une ligne `OK lgc_db`.

## En cas de problème

- Logs : `docker logs lgc_app`, `docker logs lgc_queue`, `docker logs lgc_scheduler`, `docker logs lgc_ssr`, `docker logs lgc_web` (ou Dozzle).
- Rendu serveur (SSR, si le projet l'a gardé) : `lgc_ssr` (Node, bundle `bootstrap/ssr/ssr.js`) produit le HTML des pages pour les robots. S'il est arrêté, le site reste en ligne sans pré-rendu (le navigateur construit la page) ; après un échec de connexion, Laravel suspend le SSR 30 s (`App\Seo\ServiceSsr`). `deploy.sh` échoue si l'accueil n'est pas pré-rendu.
- Emails / tâches en attente : `docker exec lgc_app php artisan queue:failed`.
- Le déploiement n'affecte que les containers `lgc_*` ; le proxy n'est jamais rechargé par `deploy.sh`.
