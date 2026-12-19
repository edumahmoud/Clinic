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
sudo service mysql start || sudo mysqld_safe --skip-grant-tables=0 &
sleep 5
sudo mysql -e "CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}'; GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;"

# 2) PHP 8.4 (static build, no apt needed)
if [ ! -x ./php ]; then
  curl -sL https://dl.static-php.dev/static-php-cli/common/php-8.4.23-cli-linux-x86_64.tar.gz | tar xz
  chmod +x ./php
fi
./php -v

# 3) Composer dependencies
if [ ! -d vendor ] || [ ! -f vendor/autoload.php ]; then
  curl -sL -o composer.phar https://getcomposer.org/composer-stable.phar
  ./php composer.phar install --no-dev --prefer-dist --no-interaction --ignore-platform-reqs --no-scripts
fi

# 4) .env
[ -f .env ] || cp .env.example .env
./php artisan key:generate --force >/dev/null 2>&1 || true
python3 - <<PY
import re
p='.env'
s=open(p).read()
vals={'APP_NAME':'ClinicFlow','APP_ENV':'production','APP_DEBUG':'false','APP_URL':'${APP_URL}','APP_LOCALE':'ar',
'TRUSTED_PROXIES':'*','DB_CONNECTION':'mysql','DB_HOST':'127.0.0.1','DB_PORT':'3306','DB_DATABASE':'${DB_NAME}',
'DB_USERNAME':'${DB_USER}','DB_PASSWORD':'${DB_PASS}','DB_CHARSET':'utf8mb4','DB_COLLATION':'utf8mb4_0900_ai_ci',
'DB_TIMEZONE':'+00:00','SESSION_DRIVER':'database','SESSION_SECURE_COOKIE':'true','CACHE_STORE':'file',
'QUEUE_CONNECTION':'database','LOG_CHANNEL':'stderr','LOG_LEVEL':'info'}
for k,v in vals.items():
    if re.search(r'^%s=.*$' % re.escape(k), s, flags=re.M):
        s=re.sub(r'^%s=.*$' % re.escape(k), '%s=%s' % (k,v), s, flags=re.M)
    else:
        s += '\n%s=%s\n' % (k,v)
open(p,'w').write(s)
PY

# 5) Migrations + admin
./php artisan config:clear >/dev/null 2>&1 || true
./php artisan migrate --force --no-interaction
./php artisan tinker --execute="if (!App\Models\User::where('email','${ADMIN_EMAIL}')->exists()) { App\Models\User::create(['name'=>'ClinicFlow Admin','email'=>'${ADMIN_EMAIL}','password'=>Illuminate\Support\Facades\Hash::make('${ADMIN_PASS}'),'account_status'=>'active']); echo 'admin created'; } else { echo 'admin exists'; }"
./php artisan platform:grant-admin "${ADMIN_EMAIL}" || true

# 6) Serve
pkill -f "artisan serve" >/dev/null 2>&1 || true
nohup ./php artisan serve --host=0.0.0.0 --port=8000 > /tmp/clinicflow-serve.log 2>&1 &
sleep 4
curl -s -o /dev/null -w "health=%{http_code}\n" http://127.0.0.1:8000/ || true
curl -s -o /dev/null -w "login=%{http_code}\n" http://127.0.0.1:8000/login || true
echo "DONE"
