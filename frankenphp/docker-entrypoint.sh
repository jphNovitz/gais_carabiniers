#!/bin/sh
set -eu

if [ "$1" = "frankenphp" ]; then
    php bin/console cache:warmup
fi

exec docker-php-entrypoint "$@"
