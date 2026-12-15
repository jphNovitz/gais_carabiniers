# Gais Carabiniers de Bernissart

Le site utilise Symfony 7.4 LTS, PHP 8.4 et MariaDB 10.11. Le déploiement suit
[Symfony Docker](https://github.com/dunglas/symfony-docker) et le
[guide Symfony de FrankenPHP](https://frankenphp.dev/docs/symfony/).
FrankenPHP sert `public/` en mode classique. Le mode worker reste désactivé
en attendant de vérifier l’isolation des requêtes, notamment les globals Twig.

## Développement

Docker Engine avec BuildKit et Docker Compose v2 récent ou v5 suffisent.
La première construction télécharge les dépendances Composer, CKEditor,
les modules Importmap et le binaire Tailwind.

```sh
docker compose up -d --build --wait
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

Ouvrir [le site local](https://localhost) et [Mailpit](http://127.0.0.1:8026).
La base démarre vide. Les migrations créent les tables, sans données du club.
Les ports sont limités à la machine locale. Si 80 ou 443 sont occupés,
exécuter `export HTTP_PORT=18080 HTTPS_PORT=18443` avant les commandes et
utiliser [le port 18443](https://localhost:18443). Le port Mailpit est réglable avec `MAILPIT_PORT`.

Pour vérifier HTTPS avec le certificat local sans modifier le système de confiance de l’hôte :

```sh
docker compose cp php:/data/caddy/pki/authorities/local/root.crt /tmp/gc-local.crt
curl --cacert /tmp/gc-local.crt "https://localhost:${HTTPS_PORT:-443}/sitemap.xml"
```

Les sources PHP, Twig et front sont montées en lecture seule. Les dépendances et le cache restent dans Docker.
Après modification de Composer, d’Importmap ou des fichiers publics, reconstruire avec `docker compose up -d --build --wait`.

```sh
docker compose exec php php bin/console tailwind:build --watch
docker compose exec php php bin/console messenger:consume async
docker compose logs -f php
docker compose down
```

Les commandes de surveillance s’exécutent dans des terminaux séparés.
Pour l’administration locale, fournir `ADMIN_EMAIL` et `ADMIN_PASSWORD_HASH`
à Compose. Si ces valeurs figurent déjà dans `.env.local`, utiliser
`docker compose --env-file .env.local up -d --wait`. La connexion à MariaDB
reste celle du service `database`. Aucun mot de passe admin par défaut n’est fourni.

## Tests

La pile de tests est indépendante. La commande de création du schéma
ne s’exécute qu’une fois, sur le volume de test vierge.

```sh
docker compose -f compose.test.yaml up -d --wait database
docker compose -f compose.test.yaml run --build --rm php php bin/console doctrine:schema:create
docker compose -f compose.test.yaml run --build --rm php
```

La dernière commande reconstruit l’image si nécessaire et lance PHPUnit.
La base `app_test` reste accessible depuis l’hôte sur `127.0.0.1:13307`.

## Production

Ce déploiement suppose que Caddy termine directement TLS. Faire pointer
`gc-bernissart.be`, `www.gc-bernissart.be`, `gcbernissart.be` et
`www.gcbernissart.be` vers le serveur. Libérer les ports TCP 80 et 443 ainsi
que UDP 443 pour HTTP/3. Caddy obtient et renouvelle les certificats.
Les alias et les requêtes HTTP redirigent en 301 vers `https://gc-bernissart.be`.
Le fichier Apache `public/.htaccess` reste disponible pour l’ancien hébergement
et est exclu des images.

1. Sauvegarder la base, `public/images/`, `public/uploads/`, `data/standings_2025.php`
   et les secrets du serveur actuel. Conserver le serveur d’origine pour le retour arrière.
2. Sur le nouveau serveur, copier `.env.docker.example` dans `.env.docker.local`
   et appliquer `chmod 600 .env.docker.local`. Renseigner toutes les valeurs.
   Conserver le secret applicatif et le hash existants lors du transfert.
   Générer le mot de passe MariaDB avec `openssl rand -hex 32` pour qu’il soit
   utilisable dans une URL. Garder les hash et DSN entre apostrophes.
3. Depuis la racine du projet, construire l’image et démarrer uniquement la base.

```sh
export COMPOSE_FILE=compose.yaml:compose.prod.yaml
docker compose --env-file .env.docker.local build --pull php
docker compose --env-file .env.docker.local up -d --wait database
```

4. Avant la première mise en ligne, restaurer la sauvegarde dans la base
   `app` du volume neuf, y compris l’historique Doctrine. Recopier le classement
   dans `data/` sur l’hôte. Restaurer les médias dans les volumes `images` et
   `uploads` sous `/app/public/`, avec les droits d’écriture pour `www-data`.
   Exemple pour un export SQL de la base applicative et des dossiers préparés sous `/srv/reprise` :

```sh
docker compose --env-file .env.docker.local exec -T database sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE"' < /srv/reprise/app.sql
docker compose --env-file .env.docker.local run --rm --no-deps -v /srv/reprise/images:/reprise:ro php cp -R /reprise/. public/images/
docker compose --env-file .env.docker.local run --rm --no-deps -v /srv/reprise/uploads:/reprise:ro php cp -R /reprise/. public/uploads/
```

5. Contrôler les migrations en attente, les appliquer après vérification,
   puis démarrer le site. Les redémarrages ne modifient pas le schéma.

```sh
docker compose --env-file .env.docker.local run --rm php php bin/console doctrine:migrations:status
docker compose --env-file .env.docker.local run --rm php php bin/console doctrine:migrations:migrate
docker compose --env-file .env.docker.local up -d --wait
docker compose --env-file .env.docker.local ps
```

Le service `messenger` traite les courriels asynchrones avec la même image
que le site. Compose le relance après une heure ou dès que la limite de
mémoire est atteinte. Vérifier l’accueil, le contact, la connexion,
le classement 2025, les images et `/sitemap.xml` avant de fermer l’ancien service.

Pour les mises à jour suivantes, reconstruire l’image et répéter l’étape 5.
Docker initialise les volumes de médias uniquement à leur création. Si des
images versionnées changent, copier les fichiers concernés dans le volume
`images` sans effacer les fichiers téléversés. Le volume `sessions` conserve
les sessions dans `/app/var/sessions/<environnement>` lors du remplacement
du conteneur PHP. La commande `down -v` supprimerait ce volume ainsi que
ceux de MariaDB, des médias et de Caddy.

Dans un nouveau terminal, rétablir `COMPOSE_FILE` pour les commandes de production.
Exécuter `unset COMPOSE_FILE` pour revenir à la configuration de développement.
