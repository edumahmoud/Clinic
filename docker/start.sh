#!/bin/sh
set -eu

php artisan config:cache

# Production migrations are an explicit, separately approved operation.
# Render deploys this service automatically from main, so a normal application
# restart must never apply a pending database migration by surprise.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "RUN_MIGRATIONS=true: applying approved database migrations."
    php artisan migrate --force
else
    echo "Skipping automatic migrations. Apply them manually after backup and approval."
fi

exec php artisan serve --host 0.0.0.0 --port "${PORT:-8080}"
