# Corrections FrankenPHP — branche `feat/frankenphp-docker`

Revue du 14 décembre 2026, faite sur l'image prod construite en local
(FrankenPHP 1.14.1, PHP 8.4.28, Caddy 2.11.9).
Elle compare la branche à [symfony-docker](https://github.com/dunglas/symfony-docker)
et à la doc [frankenphp.dev](https://frankenphp.dev/docs/).

La branche est conforme. Les corrections ci-dessous ont été appliquées et vérifiées
sur une pile prod locale (tests PHPUnit : 23 tests, 99 assertions).

## 1. Activer le preloading OPcache

`config/preload.php` existe, mais `opcache.preload` est vide dans l'image prod.

Fichier `frankenphp/conf.d/20-app.prod.ini` :

```ini
; https://symfony.com/doc/current/performance.html#use-the-opcache-class-preloading
opcache.preload_user = www-data
opcache.preload = /app/config/preload.php
; https://symfony.com/doc/current/performance.html#don-t-check-php-files-timestamps
opcache.validate_timestamps = 0
```

## 2. Compléter `frankenphp/conf.d/10-app.ini`

| Directive | Valeur actuelle | Valeur upstream | Effet |
| --- | --- | --- | --- |
| `opcache.interned_strings_buffer` | 8 (défaut) | 32 | Évite la saturation du tampon de chaînes |
| `opcache.max_accelerated_files` | 20000 | 32531 | Marge pour vendor et cache Symfony |
| `opcache.enable_file_override` | absent | 1 | `file_exists` et `is_file` servis par OPcache |
| `session.use_strict_mode` | absent | 1 | Refuse les identifiants de session non émis par le serveur |
| `zend.detect_unicode` | absent | 0 | Pas de détection de BOM à chaque fichier |

Fichier complet :

```ini
date.timezone = Europe/Brussels
expose_php = Off
session.use_strict_mode = 1
zend.detect_unicode = 0

; https://symfony.com/doc/current/performance.html
realpath_cache_size = 4096K
realpath_cache_ttl = 600
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 32531
opcache.memory_consumption = 256
opcache.enable_file_override = 1
```

## 3. Persister les sessions

`session.save_path` est vide : les sessions vont dans le `/tmp` du conteneur.
Chaque redéploiement ou redémarrage déconnecte les administrateurs.

Option retenue ici : des fichiers dans `var/sessions` sur un volume.

`config/packages/framework.yaml` :

```yaml
framework:
    session:
        save_path: '%kernel.project_dir%/var/sessions/%kernel.environment%'
        cookie_secure: auto
        cookie_samesite: lax
```

`compose.yaml`, service `php` :

```yaml
    volumes:
      - sessions:/app/var/sessions
# ...
volumes:
  sessions:
```

`Dockerfile`, étapes `frankenphp_dev` et `frankenphp_prod_builder` : créer le dossier
avant le `chown`, pour que le volume hérite des droits de `www-data` :

```dockerfile
mkdir -p var/sessions
```

Autre option : stocker les sessions en base avec `PdoSessionHandler`, sur la
connexion MariaDB existante. Il n'y a alors pas de volume à gérer, mais il faut
une table de plus.

## 4. En-têtes HTTP et cache des assets

Ajoutés dans `frankenphp/Caddyfile`, avec des valeurs par défaut que l'application peut remplacer :

- `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: browsing-topics=()` ;
- `Cache-Control: public, max-age=31536000, immutable` sur les fichiers existants sous `/assets/`
  (noms versionnés par AssetMapper). Un asset absent garde la réponse 404 de Symfony, sans cache long ;
- `/.well-known/*` n'est plus bloqué par la règle des fichiers cachés et passe à Symfony.

HSTS (`Strict-Transport-Security: max-age=31536000`) n'est envoyé qu'en production, via
`CADDY_SERVER_EXTRA_DIRECTIVES` dans `compose.prod.yaml`, pour ne jamais figer HTTPS sur `localhost`.
`includeSubDomains` n'est pas activé tant que tous les sous-domaines ne sont pas en HTTPS.

## Vérification

```sh
export COMPOSE_FILE=compose.yaml:compose.prod.yaml
docker compose --env-file .env.docker.local build --pull php
docker compose --env-file .env.docker.local run --rm --no-deps --entrypoint sh php -c \
  'php -i | grep -E "opcache.preload|interned_strings|enable_file_override|use_strict_mode"'
```

Résultat attendu : `opcache.preload => /app/config/preload.php`,
`interned_strings_buffer => 32`, `enable_file_override => On`, `use_strict_mode => 1`.
Après un `up -d --wait`, se connecter à l'admin, redémarrer le service `php` et
vérifier que la session est conservée.

## Optionnel

- **Assets précompressés :** activer la précompression d'AssetMapper, puis `file_server { precompressed zstd br gzip }`.
- **Image par digest :** `dunglas/frankenphp@sha256:…` pour des builds reproductibles.
- **Mémoire :** avec une limite mémoire, régler `GOMEMLIMIT` et garder `max_threads` × `memory_limit` sous la RAM.
- **Mode worker :** passer `igor-php` avant de l'activer. Symfony 7.4 le gère nativement.
