# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.4-trixie AS frankenphp_base

WORKDIR /app

RUN install-php-extensions apcu intl opcache pdo_mysql zip

FROM frankenphp_base AS frankenphp_builder
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock symfony.lock ./
RUN --mount=type=cache,target=/root/.composer/cache \
    composer install --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress --no-interaction

# Build against the target platform without any credentials or a running database.
ENV APP_ENV=prod APP_DEBUG=0 locale=fr_BE \
    DATABASE_URL="mysql://database/app?serverVersion=10.11.20-MariaDB&charset=utf8mb4" \
    MESSENGER_TRANSPORT_DSN=doctrine://default MAILER_DSN=null://null
COPY --exclude=tests --exclude=.env.test --exclude=phpunit.xml.dist --exclude=frankenphp . ./
RUN set -eux; \
    composer dump-autoload --classmap-authoritative --no-dev; \
    composer dump-env prod --empty; \
    composer run-script --no-dev post-install-cmd; \
    php bin/console tailwind:build --minify

FROM frankenphp_builder AS frankenphp_dev
ENV APP_ENV=dev APP_DEBUG=1
COPY .env.test phpunit.xml.dist ./
COPY tests/ tests/
RUN --mount=type=cache,target=/root/.composer/cache \
    set -eux; \
    rm .env.local.php; \
    touch .env; \
    mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"; \
    composer install --prefer-dist --no-scripts --no-progress --no-interaction; \
    php bin/console assets:install public; \
    mkdir -p var/sessions public/uploads; \
    chown -R www-data:www-data var public/images public/uploads /data /config
COPY frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY frankenphp/conf.d/10-app.ini $PHP_INI_DIR/conf.d/
USER www-data
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--watch"]

FROM frankenphp_builder AS frankenphp_prod_builder
RUN set -eux; \
    php bin/console asset-map:compile; \
    rm -rf var/tailwind var/cache var/log; \
    mkdir -p var/cache var/log var/sessions public/uploads

FROM frankenphp_base AS frankenphp_prod
ENV APP_ENV=prod APP_DEBUG=0 locale=fr_BE
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY frankenphp/conf.d/ $PHP_INI_DIR/conf.d/
COPY --chmod=755 frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --from=frankenphp_prod_builder /app /app
RUN chown -R www-data:www-data var public/images public/uploads /data /config
USER www-data
ENTRYPOINT ["docker-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
