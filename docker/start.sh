#!/bin/sh
set -eu

php artisan config:cache
chown -R www-data:www-data bootstrap/cache

# Production migrations are an explicit, separately approved operation.
# A normal application restart must never apply a pending database migration by surprise.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "RUN_MIGRATIONS=true: applying approved database migrations."
    php artisan migrate --force
else
    echo "Skipping automatic migrations. Apply them manually after backup and approval."
fi

PORT="${PORT:-8080}"

# The local/CLI images ship without nginx or php-fpm; keep them usable.
if ! command -v nginx >/dev/null 2>&1 || ! command -v php-fpm >/dev/null 2>&1; then
    echo "nginx/php-fpm not present in this image; falling back to the dev server."
    exec php artisan serve --host 0.0.0.0 --port "${PORT}"
fi

# The platform hands us the public port; nginx takes it, php-fpm stays on loopback.
sed "s/__PORT__/${PORT}/g" /etc/nginx/conf.d/app.conf.template > /etc/nginx/conf.d/default.conf
rm -f /etc/nginx/sites-enabled/default

php-fpm --daemonize

exec nginx -g 'daemon off;'
