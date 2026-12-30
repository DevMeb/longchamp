# Mise en service du Longchamp sur le VPS

Guide **à suivre une seule fois** (étape 5 du lot 1), exécuté par Mehdi, sur le VPS avec le compte `mehdi`. Ensuite, un déploiement = `bash /var/www/longchamp/deploy.sh`, ou le CD (partie 6).

**Ne pas confondre avec l'ancienne application**, qui reste en ligne : dossier `/var/www/hotel-longchamp`, containers `longchamp_app`, `longchamp_nginx`, `longchamp_mysql`, site `hotel-longchamps.fr`.

| | Ancienne application | Nouvelle application |
|---|---|---|
| Dossier | `/var/www/hotel-longchamp` | `/var/www/longchamp` |
| Projet Compose | `hotel-longchamp` | `longchamp` |
| Containers | `longchamp_*` | `lgc_app`, `lgc_web`, `lgc_queue`, `lgc_scheduler`, `lgc_db` |
| Adresse | `hotel-longchamps.fr` | `longchamp.devmeb.com` |

Chaque bloc se colle tel quel. Il s'arrête sur `STOP` à la première erreur, sans fermer la session.

## 1. Avant de commencer

- DNS : enregistrement A `longchamp.devmeb.com` → `87.106.98.119`. Vérifier : `getent hosts longchamp.devmeb.com`.
- Snapshot IONOS, et `copie-sauvegardes-vps` sur le PC.
- `bash scripts/smoke-test-deploy.sh` à 0 échec **sur le PC** (il refuse de tourner sur le serveur).

## 2. Code et `.env`

```bash
etape2() {
  [ -e /var/www/longchamp ] && { echo "STOP : /var/www/longchamp existe déjà"; return 1; }
  git clone git@github.com:DevMeb/longchamp.git /var/www/longchamp || { echo "STOP : clone refusé (clé GitHub du serveur)"; return 1; }
  cd /var/www/longchamp || return 1
  install -m 600 .env.production.example .env || { echo "STOP : .env"; return 1; }
  for cle in DB_PASSWORD DB_ROOT_PASSWORD; do
    sed -i "s|^$cle=.*|$cle=$(openssl rand -hex 32)|" .env || { echo "STOP : $cle"; return 1; }
  done
  echo "OK étape 2"
}; etape2
```

Attendu : `OK étape 2`. Les mots de passe de la base sont générés sans être affichés. `APP_KEY` reste vide : `deploy.sh` la crée. Les valeurs d'e-mail se remplissent au § 5 bis.

> **Garder une copie de `APP_KEY`** (gestionnaire de mots de passe) après le premier déploiement : sans elle, les données chiffrées d'une sauvegarde sont illisibles.

## 3. Certificat et proxy

Suivre le skill `proxy-certificat`. Un seul nom, sans `www` :

```bash
etape3() {
  P="docker compose -f /var/www/proxy/docker-compose.yaml run --rm certbot certonly --webroot -w /var/www/certbot -d longchamp.devmeb.com"
  $P --dry-run || { echo "STOP : essai du certificat refusé"; return 1; }
  $P || { echo "STOP : certificat refusé"; return 1; }
  cp /var/www/longchamp/deploy/proxy/longchamp.devmeb.com.conf /var/www/proxy/conf.d/ || { echo "STOP : copie"; return 1; }
  if docker exec nginx_proxy nginx -t; then
    docker exec nginx_proxy nginx -s reload && echo "OK étape 3"
  else
    rm /var/www/proxy/conf.d/longchamp.devmeb.com.conf
    echo "STOP : configuration refusée, fichier retiré, les autres sites ne sont pas touchés"; return 1
  fi
}; etape3
```

Attendu : `OK étape 3`. `https://longchamp.devmeb.com` répond 502 jusqu'à l'étape suivante : normal.

Retour arrière : `rm /var/www/proxy/conf.d/longchamp.devmeb.com.conf && docker exec nginx_proxy nginx -t && docker exec nginx_proxy nginx -s reload`

## 4. Premier déploiement, puis compte du patron

```bash
bash /var/www/longchamp/deploy.sh
```

Attendu, en dernière ligne : `Déploiement terminé avec succès.` Aucun compte n'existe encore : `deploy.sh` ne lance **aucun seeder**.

```bash
docker exec -it lgc_app php artisan compte:definir ADRESSE_DU_PATRON --nom="Nom du patron" --role=patron
```

Le mot de passe est demandé deux fois, sans s'afficher (14 caractères au moins, avec majuscule, minuscule et chiffre). Attendu : `Compte créé pour …`. **Mot de passe oublié** : la même commande, sans `--nom` ni `--role`.

Retour arrière (rien d'autre n'est touché ; les volumes, donc les données, sont conservés) : `cd /var/www/longchamp && docker compose -p longchamp -f docker-compose.prod.yml down`

### Informations de l'hôtel

Imprimées sur les factures et les reçus. À saisir **avant la première facture** : un document émis n'est jamais refait.

```bash
docker exec -it lgc_app php artisan etablissement:definir
```

Demandés : raison sociale, nom commercial, adresse, SIRET (14 chiffres), IBAN (clé vérifiée), mention TVA, puis RCS, BIC, banque, téléphones et e-mail (facultatifs). Les documents impriment « RCS VILLE » et les 9 premiers chiffres du SIRET (SIREN). Attendu : `Informations de l'hôtel enregistrées.` La mention TVA est à confirmer avec le comptable. Pour la signature et le cachet (PNG ou JPEG), les copier d'abord dans le container, puis relancer avec les options (Entrée garde les valeurs déjà saisies) :

```bash
docker cp ~/signature.png lgc_app:/tmp/signature.png && docker cp ~/cachet.png lgc_app:/tmp/cachet.png
docker exec -it lgc_app php artisan etablissement:definir --signature=/tmp/signature.png --cachet=/tmp/cachet.png
docker exec lgc_app chown -R www-data:www-data storage/app/private && rm ~/signature.png ~/cachet.png
```

La personne qui signe les attestations de résidence (nom et qualité) se saisit à part ; sans elle, aucune attestation ne se fait :

```bash
docker exec -it lgc_app php artisan etablissement:definir --signataire
```

Une image enregistrée mais illisible par l'application bloque les PDF, avec une erreur dans les journaux : jamais de facture sans cachet en silence (constaté le 29/12/2026).

### Rééditer les factures à l'ancien format

Une seule fois, après la mise en ligne du cumul et du RIB : même numéro, montants du jour, ancien PDF gardé. La première commande contrôle sans rien enregistrer. Relançable sans doublon.

```bash
docker exec -u www-data lgc_app php artisan hotel:factures-reediter
docker exec -u www-data lgc_app php artisan hotel:factures-reediter --enregistrer
```

### Saisie des chambres

Une seule fois, avant d'ouvrir l'application au patron. Préparer le fichier dans un tableur (« CSV, séparateur point-virgule »), le garder **hors du dépôt**, puis le déposer sur le serveur dans `~/chambres.csv` :

```text
numero;zone;equipement;prix_seul;prix_deux
1;rdc;wc;450;530
5;prive;partage;380;
```

`zone` : `rdc`, `1er`, `prive`, `2e`. `equipement` : `wc` (dans la chambre), `partage` (cuisine et WC partagés), `aucun`. `prix_deux` peut rester vide. (Valeurs d'exemple fictives.)

Contrôle, sans rien enregistrer :

```bash
docker exec -i lgc_app php artisan chambres:saisir < ~/chambres.csv
```

Attendu : le tableau des chambres avec l'effet de chaque ligne (`nouvelle`), puis `Chambres correctes : 15. Rien n'a été enregistré`. Relire chaque ligne : **numéro, étage et équipement ne se modifient plus** une fois la chambre louée. Puis :

```bash
docker exec -i lgc_app php artisan chambres:saisir --enregistrer < ~/chambres.csv
```

Attendu : `Chambres enregistrées : 15.`

**Se corriger** (tant que les chambres n'ont jamais été louées) : relancer les deux commandes avec le fichier corrigé. Les prix changés entre-temps dans l'application sont remplacés par ceux du fichier : la colonne « Effet » l'annonce. Une chambre saisie avec un mauvais numéro se retire en ajoutant `--retirer-absentes`.

Puis supprimer le fichier du serveur : `rm ~/chambres.csv`

**Changer un numéro**, même si la chambre est louée (dans l'ordre : `1=RDC` libère le 1 pour `2=1`). Les factures du locataire présent prennent le nouveau numéro, l'ancien PDF est gardé. Sans `--enregistrer` : contrôle seul.

```bash
docker exec -u www-data lgc_app php artisan chambres:renommer 1=RDC 2=1
```

## 5. Sauvegarde de nuit (base et documents, 14 jours)

```bash
sudo -v
```

```bash
etape5() {
  S=/var/www/longchamp/deploy/sauvegarde
  sudo install -o root -g root -m 755 $S/backup-longchamp.sh /usr/local/bin/backup-longchamp.sh || { echo "STOP : script"; return 1; }
  sudo install -o root -g root -m 644 $S/backup-longchamp.cron /etc/cron.d/backup-longchamp || { echo "STOP : cron"; return 1; }
  sudo /usr/local/bin/backup-longchamp.sh || { echo "STOP : première sauvegarde en échec"; cat /var/backups/longchamp/backup.log; return 1; }
  tail -n 1 /var/backups/longchamp/backup.log
}; etape5
```

Attendu : une ligne `OK     base …, documents …`. Ensuite chaque nuit à 3 h 20.
La sauvegarde commune `backup-mysql.sh` (2 h 30, 7 jours) prend aussi `lgc_db` automatiquement.

Retour arrière : `sudo rm /etc/cron.d/backup-longchamp /usr/local/bin/backup-longchamp.sh`

**Ces copies sont sur le même disque que l'application** : elles ne protègent pas d'une perte du VPS.

### Restaurer une sauvegarde

Remplace la base et les documents actuels : d'abord un snapshot IONOS et une sauvegarde fraîche (`sudo /usr/local/bin/backup-longchamp.sh`). Remplacer `AAAAMMJJ-HHMM` par la date voulue (`ls /var/backups/longchamp`).

```bash
restaurer() {
  D=/var/backups/longchamp; Q=AAAAMMJJ-HHMM
  gzip -t $D/base-$Q.sql.gz && gzip -t $D/documents-$Q.tar.gz || { echo "STOP : archives introuvables ou illisibles"; return 1; }
  docker exec lgc_app php artisan down || { echo "STOP : mise en maintenance"; return 1; }
  docker stop lgc_queue lgc_scheduler || { echo "STOP : arrêt"; return 1; }
  gzip -dc $D/base-$Q.sql.gz | docker exec -i lgc_db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$MYSQL_DATABASE"' || { echo "STOP : base"; return 1; }
  docker exec lgc_db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$MYSQL_DATABASE" -e "DELETE FROM sessions; UPDATE users SET remember_token = NULL"' || { echo "STOP : connexions"; return 1; }
  docker exec lgc_app sh -c 'mv storage/app/private storage/app/private.avant-restauration' || { echo "STOP : mise de côté des documents"; return 1; }
  docker exec -i lgc_app tar xzf - -C storage/app < $D/documents-$Q.tar.gz || { echo "STOP : documents"; return 1; }
  docker exec lgc_app chown -R www-data:www-data storage/app || { echo "STOP : droits"; return 1; }
  docker start lgc_queue lgc_scheduler && docker exec lgc_app php artisan up && echo "OK restauration"
}; restaurer
```

Attendu : `OK restauration`. Tous les appareils sont déconnectés. **Si le mot de passe a changé depuis la date de la sauvegarde** (téléphone perdu…), relancer `compte:definir` : l'ancien mot de passe est revenu avec la base.

Les documents remplacés sont gardés dans `storage/app/private.avant-restauration`. Une fois la restauration vérifiée, les supprimer (ils contiennent des données personnelles) : `docker exec lgc_app rm -r storage/app/private.avant-restauration`

Chaque sauvegarde réussie est notée dans l'application (`sauvegarde:noter`). À 7 h UTC, elle vérifie qu'il y en a eu une depuis 26 heures ; sinon, e-mail à Mehdi (§ 5 bis).

## 5 bis. E-mail à Mehdi en cas de panne

Prévenu si une tâche de nuit, une tâche en file ou la sauvegarde échoue : un e-mail par panne et par heure, sans aucune donnée de l'hôtel. Dans `/var/www/longchamp/.env`, avec un éditeur, remplir `TECH_ALERT_EMAIL` et les lignes `MAIL_*` (`MAIL_MAILER=smtp`, explications dans `.env.production.example`), puis relancer `bash deploy.sh` pour que l'application les lise. Essai :

```bash
docker exec lgc_app php artisan technique:essai
```

Attendu : `E-mail d'essai envoyé.`, sans ligne « aucun e-mail ne part vraiment », et l'e-mail reçu (regarder aussi les indésirables).

Limite : si le VPS entier ou le container `lgc_scheduler` est arrêté, rien ne part.

## 5 ter. Retour arrière après une migration ratée

Avant chaque migration, `deploy.sh` copie la base dans `~/longchamp-avant-migration` (5 dernières copies). Si la copie échoue, rien ne migre. Remplacer `FICHIER` (donné par le message d'erreur) et `COMMIT` (version d'avant : `git -C /var/www/longchamp log --oneline -5`).

```bash
retour() {
  F=FICHIER; C=COMMIT
  gzip -t "$F" || { echo "STOP : copie illisible"; return 1; }
  cd /var/www/longchamp || return 1
  git rev-parse --verify "$C^{commit}" || { echo "STOP : version inconnue"; return 1; }
  docker stop lgc_web lgc_queue lgc_scheduler || { echo "STOP : arrêt"; return 1; }
  docker exec lgc_db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -e "DROP DATABASE \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\`"' || { echo "STOP : base"; return 1; }
  gzip -dc "$F" | docker exec -i lgc_db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$MYSQL_DATABASE"' || { echo "STOP : restauration"; return 1; }
  git checkout --detach "$C" || { echo "STOP : code"; return 1; }
  SKIP_GIT_PULL=1 bash deploy.sh
}; retour
```

Attendu : `Déploiement terminé avec succès.` Tout ce qui a été saisi depuis la copie est perdu. Avant le prochain déploiement : `git -C /var/www/longchamp checkout main`.

## 6. Déploiement automatique (plus tard, sur décision)

Tant que la variable GitHub `DEPLOY_ENABLED` n'existe pas, rien ne se déploie tout seul. Pour l'activer, clé SSH dédiée, limitée à `deploy.sh` :

```bash
ssh-keygen -t ed25519 -f ~/.ssh/lgc_cd -N "" -C "github-cd-longchamp"
echo "command=\"bash /var/www/longchamp/deploy.sh\",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty $(cat ~/.ssh/lgc_cd.pub)" >> ~/.ssh/authorized_keys
```

Dépôt `DevMeb/longchamp` → Settings → Secrets and variables → Actions : secrets `VPS_HOST`, `VPS_USERNAME`, `VPS_SSH_KEY` (contenu de `~/.ssh/lgc_cd`, à supprimer ensuite du serveur), variable `DEPLOY_ENABLED` = `true`.

## 7. Contrôles

- `https://longchamp.devmeb.com` ouvre la page de connexion ; le patron se connecte sur son téléphone et ajoute l'application à l'écran d'accueil.
- `hotel-longchamps.fr` et les autres sites répondent toujours.
- Le lendemain : une ligne `OK` datée dans `/var/backups/longchamp/backup.log`, et `OK lgc_db` dans `/var/backups/mysql/backup.log`.

Journaux : `docker logs lgc_app`, `lgc_queue`, `lgc_scheduler`, `lgc_web` (ou Dozzle).
