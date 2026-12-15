# Mise en service de __NOM_SITE__ sur le VPS

Guide **à suivre une seule fois**. Ensuite, chaque push sur `main` est déployé automatiquement (CI puis CD).

Prérequis à vérifier avant de commencer : DNS de `__DOMAINE__` (A, MX, SPF, DKIM, DMARC) et boîtes `contact@` / `noreply@__DOMAINE__` sur le serveur mail. Ne pas les supposer existantes : `docker exec mailserver setup email list` doit les afficher. Sinon, créer `noreply@__DOMAINE__` sans afficher le mot de passe dans le terminal ni l'historique :

```bash
read -rsp "Mot de passe noreply : " MDP; echo
docker exec mailserver setup email add noreply@__DOMAINE__ "$MDP"; unset MDP
```

Toutes les commandes se lancent **sur le VPS**, avec le compte `mehdi`, sauf mention contraire.

## 1. Accès du serveur au dépôt GitHub privé

```bash
ssh -T git@github.com
```

- Réponse `Hi DevMeb! You've successfully authenticated…` : la clé du serveur est une clé du compte GitHub, passer à l'étape 2.
- Réponse `Hi DevMeb/<autre-depot>!` ou refus : la clé est une *deploy key* propre à un autre dépôt. En créer une pour celui-ci :

```bash
ssh-keygen -t ed25519 -f ~/.ssh/__PREFIX___deploy_key -N "" -C "vps-__PROJET__"
cat ~/.ssh/__PREFIX___deploy_key.pub   # à ajouter sur GitHub : DevMeb/__PROJET__ → Settings → Deploy keys (lecture seule)
cat >> ~/.ssh/config <<'CONF'
Host github-__PREFIX__
  HostName github.com
  User git
  IdentityFile ~/.ssh/__PREFIX___deploy_key
  IdentitiesOnly yes
CONF
ssh -T git@github-__PREFIX__          # doit répondre Hi DevMeb/__PROJET__!
```

Dans ce cas, remplacer `git@github.com:` par `git@github-__PREFIX__:` à l'étape 2.

## 2. Clone et `.env` de production

```bash
git clone git@github.com:DevMeb/__PROJET__.git /var/www/__PROJET__
cd /var/www/__PROJET__
cp .env.production.example .env
chmod 600 .env
openssl rand -base64 32   # → DB_PASSWORD
openssl rand -base64 32   # → DB_ROOT_PASSWORD
nano .env                 # remplir DB_PASSWORD, DB_ROOT_PASSWORD, MAIL_PASSWORD (boîte noreply@), les COMPANY_* (deploy.sh refuse des mentions légales incomplètes), SITE_DESCRIPTION, et pour une application ADMIN_* / CLIENT_* (mots de passe : openssl rand -base64 24)
```

`APP_KEY` reste vide : `deploy.sh` la génère au premier lancement.

## 3. Certificat HTTPS

Pré-requis : `__DOMAINE__` et `www.__DOMAINE__` pointent vers le VPS (vérifier : `getent hosts __DOMAINE__ www.__DOMAINE__`). Le challenge Let's Encrypt est servi par le site par défaut du proxy (`00-default.conf`), aucun fichier provisoire n'est à poser.

```bash
# 3a. Obtention du certificat (__DOMAINE__ + www) ; --dry-run d'abord pour ne pas consommer le quota en cas d'erreur
docker compose -f /var/www/proxy/docker-compose.yaml run --rm certbot certonly --dry-run \
  --webroot -w /var/www/certbot -d __DOMAINE__ -d www.__DOMAINE__
docker compose -f /var/www/proxy/docker-compose.yaml run --rm certbot certonly \
  --webroot -w /var/www/certbot -d __DOMAINE__ -d www.__DOMAINE__

# 3b. Configuration HTTPS
cp /var/www/__PROJET__/deploy/proxy/__DOMAINE__.conf /var/www/proxy/conf.d/__DOMAINE__.conf
docker exec nginx_proxy nginx -t && docker exec nginx_proxy nginx -s reload
```

**Si `nginx -t` échoue : ne pas recharger, et retirer le fichier immédiatement**, sinon le proxy partagé refusera de redémarrer (cron des certificats à 3 h, reboot) et **tous les sites tomberont** :

```bash
rm /var/www/proxy/conf.d/__DOMAINE__.conf && docker exec nginx_proxy nginx -t
```

Le renouvellement du certificat est ensuite assuré par la cron existante (`/usr/local/bin/renew-certbot.sh`, 3 h).

Tant que l'étape 4 n'est pas faite, `https://__DOMAINE__` renvoie une erreur 502 (le container `__PREFIX___web` n'existe pas encore) : c'est normal, et sans effet sur les autres sites (le proxy résout `__PREFIX___web` à chaque requête, pas au démarrage).

## 4. Premier déploiement

```bash
bash /var/www/__PROJET__/deploy.sh
```

`deploy.sh` contrôle le domaine en passant par le proxy (`--resolve __DOMAINE__:443:127.0.0.1`). Si `__DOMAINE__` remplace un site existant, ce contrôle porte sur la pile servie par le proxy : vérifier d'abord la nouvelle pile directement (container `__PREFIX___web`, par exemple depuis `sites_network`) avant de basculer le fichier du proxy.

La dernière ligne doit être `Déploiement terminé avec succès.` Le script s'arrête avec un message explicite si la base ne répond pas, si le site ne renvoie pas 200 ou si le worker des emails ne tourne pas.

## 5. Activation du déploiement automatique

Sur GitHub, dépôt `DevMeb/__PROJET__` → **Settings → Secrets and variables → Actions** :

Le CD utilise une **clé SSH dédiée, restreinte à `deploy.sh`** (elle ne permet ni shell, ni tunnel). Sur le VPS :

```bash
ssh-keygen -t ed25519 -f ~/.ssh/__PREFIX___cd -N "" -C "github-cd-__PROJET__"
echo "command=\"bash /var/www/__PROJET__/deploy.sh\",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty $(cat ~/.ssh/__PREFIX___cd.pub)" >> ~/.ssh/authorized_keys
cat ~/.ssh/__PREFIX___cd   # à copier dans le secret VPS_SSH_KEY, puis : rm ~/.ssh/__PREFIX___cd
```

- **Secrets** : `VPS_HOST` = `87.106.98.119`, `VPS_USERNAME` = `mehdi`, `VPS_SSH_KEY` = la clé privée ci-dessus (de `-----BEGIN` à `-----END` inclus).
- **Variables** : `DEPLOY_ENABLED` = `true`.

Pour révoquer le CD : supprimer la ligne `github-cd-__PROJET__` de `~/.ssh/authorized_keys` sur le VPS.

Tant que `DEPLOY_ENABLED` n'est pas défini, le workflow `Deploy` est ignoré (la CI tourne quand même).

## 6. Vérifications finales

- `https://__DOMAINE__` s'affiche ; `https://www.__DOMAINE__` redirige vers `https://__DOMAINE__`.
- Un vrai message envoyé depuis `/contact` arrive dans la boîte `COMPANY_EMAIL` ; « Répondre » s'adresse au visiteur. Les mentions légales (`/mentions-legales`) affichent les vraies informations, relues par le client.
- Une image ajoutée depuis l'administration (ou servie par une route Laravel) s'affiche en production. En local, `php artisan serve` n'utilise pas nginx et ne montre pas ce genre de panne.
- Un commit sur `main` déclenche `CI` puis `Deploy`, tous deux verts.
- Le lendemain, `/var/backups/mysql/backup.log` contient une ligne `OK __PREFIX___db`.

## En cas de problème

- Logs : `docker logs __PREFIX___app`, `docker logs __PREFIX___queue`, `docker logs __PREFIX___scheduler`, `docker logs __PREFIX___ssr`, `docker logs __PREFIX___web` (ou Dozzle).
- Rendu serveur (SSR, si le projet l'a gardé) : `__PREFIX___ssr` (Node, bundle `bootstrap/ssr/ssr.js`) produit le HTML des pages pour les robots. S'il est arrêté, le site reste en ligne sans pré-rendu (le navigateur construit la page) ; après un échec de connexion, Laravel suspend le SSR 30 s (`App\Seo\ServiceSsr`). `deploy.sh` échoue si l'accueil n'est pas pré-rendu.
- Emails / tâches en attente : `docker exec __PREFIX___app php artisan queue:failed`.
- Le déploiement n'affecte que les containers `__PREFIX___*` ; le proxy n'est jamais rechargé par `deploy.sh`.
