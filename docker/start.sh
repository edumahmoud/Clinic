#!/bin/sh
# Boot the container: cache the configuration, bring the schema up to date, serve.
set -e

php artisan config:cache
php artisan migrate --force
php artisan serve --host 0.0.0.0 --port "${PORT:-8080}"
