#!/usr/bin/env bash
set -x
cd "$(dirname "$0")/.." || exit 1

APP_URL="https://${CODESPACE_NAME}-8000.app.github.dev"
DB_NAME=clinicflow
DB_USER=cf
DB_PASS=cfpass12345
ADMIN_EMAIL=admin@clinicflow.demo
ADMIN_PASS=ClinicFlow2026!

# 1) MySQL 8
if ! command -v mysqld >/dev/null 2>&1; then
  sudo apt-get update -qq
  sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mysql-server
fi
sudo service mysql start || true
for i in $(seq 1 30); do sudo mysqladmin ping >/dev/null 2>&1 && break; sleep 2; done
sudo mysql -e "CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
sudo mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
sudo mysql -e "GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;"

# 2) PHP 8.4 static build
if [ ! -x ./php ]; then
  curl -sL https://dl.static-php.dev/static-php-cli/common/php-8.4.23-cli-linux-x86_64.tar.gz | tar xz
  chmod +x ./php
fi
./php -v

# 3) Composer dependencies
if [ ! -f vendor/autoload.php ]; then
  curl -sL -o composer.phar https://getcomposer.org/composer-stable.phar
  ./php composer.phar install --no-dev --prefer-dist --no-interaction --ignore-platform-reqs --no-scripts
fi

# 4) .env (written in full every run)
# TRUSTED_PROXIES covers the Codespaces proxy so url() and asset() emit the
# public https address instead of the internal localhost one.
cat > .env <<ENVEOF
APP_NAME=ClinicFlow
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=${APP_URL}
ASSET_URL=${APP_URL}
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=file
TRUSTED_PROXIES=0.0.0.0/0,::/0
SESSION_SECURE_COOKIE=true
BCRYPT_ROUNDS=12
LOG_CHANNEL=stderr
LOG_LEVEL=error
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASS}
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
ENVEOF

./php artisan key:generate --force
./php artisan config:clear >/dev/null 2>&1 || true
./php artisan migrate --force --no-interaction
./php artisan tinker --execute="if (!App\Models\User::where('email','${ADMIN_EMAIL}')->exists()) { App\Models\User::create(['name'=>'ClinicFlow Admin','email'=>'${ADMIN_EMAIL}','password'=>Illuminate\Support\Facades\Hash::make('${ADMIN_PASS}'),'account_status'=>'active']); echo 'admin created'; } else { echo 'admin exists'; }"
./php artisan platform:grant-admin "${ADMIN_EMAIL}" || true

# 5) Serve. nohup + setsid keeps the server alive after this task exits.
pkill -f "artisan serve" >/dev/null 2>&1 || true
sleep 1
setsid nohup ./php artisan serve --host=0.0.0.0 --port=8000 > /tmp/clinicflow-serve.log 2>&1 < /dev/null &
for i in $(seq 1 30); do
  code="$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8000/login || true)"
  [ "$code" = "200" ] && break
  sleep 2
done
curl -s -o /dev/null -w "login=%{http_code}\n" http://127.0.0.1:8000/login || true

# 6) Demo data (idempotent, safe to run on every start)
bash deploy/seed-demo.sh || true

# 7) The port has to be public for the link to open without a GitHub session.
gh codespace ports visibility 8000:public -c "${CODESPACE_NAME}" || true
echo DONE
