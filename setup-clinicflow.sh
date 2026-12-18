#!/usr/bin/env bash
#
# setup-clinicflow.sh — check a machine for everything ClinicFlow needs, install what
# is missing, and prepare the project so `php artisan serve` and `npm run dev` work.
#
#   ./setup-clinicflow.sh --check     report only, change nothing
#   ./setup-clinicflow.sh             install and prepare (asks before each sudo step)
#   ./setup-clinicflow.sh --yes       same, without the questions (for CI or a fresh box)
#
# Safe to run more than once: every step looks at the machine first and skips what is
# already right. It never prints a password: the database password is generated once,
# written to .env, and reused after that.
#
set -euo pipefail

MODE="apply"
ASSUME_YES="no"
for arg in "$@"; do
  case "$arg" in
    --check) MODE="check" ;;
    --yes|-y) ASSUME_YES="yes" ;;
    --help|-h)
      sed -n '3,12p' "$0" | sed 's/^# \{0,1\}//'
      exit 0
      ;;
    *)
      echo "unknown option: $arg (try --help)" >&2
      exit 2
      ;;
  esac
done

PROJECT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
WEB_DIR="$PROJECT_DIR/web"
PHP_VERSION_WANTED="8.4"
PHP_EXTENSIONS=(mbstring xml pdo_mysql intl bcmath curl sodium fileinfo tokenizer openssl ctype dom filter hash)
NODE_MAJOR_WANTED="22"

# Findings are collected and printed at the end.
DID=()          # things that were missing and got fixed
HAVE=()         # things that were already right
TODO=()         # things this run could not do, and why
SKIPPED=()      # steps deliberately not run

if [ -t 1 ]; then
  bold() { printf '\033[1m%s\033[0m\n' "$*"; }
  ok()   { printf '  \033[32m✓\033[0m %s\n' "$*"; }
  miss() { printf '  \033[33m•\033[0m %s\n' "$*"; }
  bad()  { printf '  \033[31m✗\033[0m %s\n' "$*"; }
else
  bold() { printf '%s\n' "$*"; }
  ok()   { printf '  ok   %s\n' "$*"; }
  miss() { printf '  need %s\n' "$*"; }
  bad()  { printf '  FAIL %s\n' "$*"; }
fi
say()  { printf '%s\n' "$*"; }

have() { command -v "$1" >/dev/null 2>&1; }

# Ask before anything that needs root. In --check nothing is ever run.
announce() {
  bold "→ $*"
  if [ "$MODE" = "check" ]; then
    return 1
  fi
  if [ "$ASSUME_YES" != "yes" ] && [ -t 0 ]; then
    local answer=""
    read -r -p "  Continue? [y/N] " answer
    case "$answer" in
      y|Y|yes|YES) ;;
      *) SKIPPED+=("$*"); say "  skipped."; return 1 ;;
    esac
  fi
  return 0
}

as_root() {
  if [ "$(id -u)" -eq 0 ]; then "$@"; else sudo "$@"; fi
}

can_sudo() {
  if [ "$(id -u)" -eq 0 ]; then return 0; fi
  have sudo && sudo -n true 2>/dev/null
}

# ---------------------------------------------------------------------------
# 1. The machine
# ---------------------------------------------------------------------------
bold "Machine"
if [ -r /etc/os-release ]; then
  # shellcheck disable=SC1091
  . /etc/os-release
  DISTRO="${ID:-unknown}"
  DISTRO_VERSION="${VERSION_ID:-unknown}"
  DISTRO_LIKE="${ID_LIKE:-}"
else
  DISTRO="unknown"; DISTRO_VERSION="unknown"; DISTRO_LIKE=""
fi
say "  distro: ${PRETTY_NAME:-$DISTRO $DISTRO_VERSION}"
case "$DISTRO $DISTRO_LIKE" in
  *ubuntu*|*debian*) APT="yes" ;;
  *) APT="no" ;;
esac
if [ "$APT" = "no" ]; then
  bad "this script knows apt (Ubuntu/Debian) only; on this distro install PHP $PHP_VERSION_WANTED, Composer, Node $NODE_MAJOR_WANTED and MySQL by hand."
  TODO+=("distro $DISTRO is not Ubuntu/Debian: automatic package installs are off")
fi
if ! can_sudo; then
  TODO+=("no passwordless sudo: system packages cannot be installed by this run")
fi

# ---------------------------------------------------------------------------
# 2. PHP and its extensions
# ---------------------------------------------------------------------------
bold "PHP $PHP_VERSION_WANTED"
php_ready="no"
if have php; then
  current="$(php -r 'echo PHP_VERSION;' 2>/dev/null || echo unknown)"
  say "  found PHP $current"
  case "$current" in
    8.4.*) php_ready="yes" ;;
    *) miss "PHP $current is not $PHP_VERSION_WANTED" ;;
  esac
else
  miss "php not found"
fi

if [ "$php_ready" = "yes" ]; then
  missing_ext=()
  for ext in "${PHP_EXTENSIONS[@]}"; do
    php -m 2>/dev/null | grep -qix "$ext" || missing_ext+=("$ext")
  done
  if [ "${#missing_ext[@]}" -gt 0 ]; then
    miss "missing extensions: ${missing_ext[*]}"
    php_ready="no"
    if [ "$MODE" = "apply" ] && [ "$APT" = "yes" ] && can_sudo; then
      pkgs=()
      for ext in "${missing_ext[@]}"; do pkgs+=("php$PHP_VERSION_WANTED-$ext"); done
      if announce "install PHP extensions: ${pkgs[*]}"; then
        as_root apt-get install -y "${pkgs[@]}"
        DID+=("PHP extensions ${missing_ext[*]}")
        php_ready="yes"
      fi
    fi
  fi
fi

if [ "$php_ready" = "no" ]; then
  if [ "$MODE" = "apply" ] && [ "$APT" = "yes" ] && can_sudo; then
    if announce "add ppa:ondrej/php and install php$PHP_VERSION_WANTED with the extensions ClinicFlow uses"; then
      as_root apt-get update -qq
      as_root apt-get install -y software-properties-common ca-certificates lsb-release apt-transport-https
      as_root add-apt-repository -y ppa:ondrej/php
      as_root apt-get update -qq
      pkgs=("php$PHP_VERSION_WANTED-cli")
      for ext in "${PHP_EXTENSIONS[@]}"; do pkgs+=("php$PHP_VERSION_WANTED-$ext"); done
      as_root apt-get install -y "${pkgs[@]}"
      if have php && php -r 'exit(version_compare(PHP_VERSION, "8.4.0", ">=") ? 0 : 1);'; then
        DID+=("PHP $PHP_VERSION_WANTED + extensions")
        php_ready="yes"
      else
        TODO+=("PHP $PHP_VERSION_WANTED still not active after install; check 'php -v' and update-alternatives")
      fi
    fi
  else
    TODO+=("PHP $PHP_VERSION_WANTED missing: run without --check to install it")
  fi
fi
if [ "$php_ready" = "yes" ]; then HAVE+=("PHP $(php -r 'echo PHP_VERSION;')"); fi

# ---------------------------------------------------------------------------
# 3. Composer
# ---------------------------------------------------------------------------
bold "Composer"
if have composer; then
  ok "composer $(composer --version 2>/dev/null | awk '{print $3}')"
  HAVE+=("Composer")
elif [ "$MODE" = "apply" ] && have php && announce "install Composer into /usr/local/bin (signature checked)"; then
  tmp="$(mktemp -d)"
  expected="$(curl -fsSL https://composer.github.io/installer.sig)"
  php -r "copy('https://getcomposer.org/installer', '$tmp/composer-setup.php');"
  actual="$(php -r "echo hash_file('sha384', '$tmp/composer-setup.php');")"
  if [ "$expected" != "$actual" ]; then
    bad "composer installer signature mismatch — not installing"
    TODO+=("Composer installer signature mismatch; download it by hand from getcomposer.org")
  else
    php "$tmp/composer-setup.php" --install-dir="$tmp" --filename=composer
    as_root install -m 0755 "$tmp/composer" /usr/local/bin/composer
    rm -rf "$tmp"
    DID+=("Composer")
  fi
else
  miss "composer not found"
  TODO+=("Composer missing: run without --check to install it")
fi

# ---------------------------------------------------------------------------
# 4. Node
# ---------------------------------------------------------------------------
bold "Node $NODE_MAJOR_WANTED"
node_ready="no"
if have node; then
  node_major="$(node -v | sed 's/^v\([0-9]*\).*/\1/')"
  if [ "$node_major" -ge "$NODE_MAJOR_WANTED" ]; then
    ok "node $(node -v), npm $(npm -v 2>/dev/null || echo '?')"
    HAVE+=("Node $(node -v)")
    node_ready="yes"
  else
    miss "node $(node -v) is older than $NODE_MAJOR_WANTED"
  fi
else
  miss "node not found"
fi
if [ "$node_ready" = "no" ]; then
  if [ "$MODE" = "apply" ] && [ "$APT" = "yes" ] && can_sudo && announce "add the NodeSource $NODE_MAJOR_WANTED repository and install nodejs"; then
    curl -fsSL "https://deb.nodesource.com/setup_${NODE_MAJOR_WANTED}.x" | as_root -E bash -
    as_root apt-get install -y nodejs
    DID+=("Node $(node -v 2>/dev/null || echo "$NODE_MAJOR_WANTED")")
  else
    TODO+=("Node $NODE_MAJOR_WANTED missing: install from nodejs.org or NodeSource")
  fi
fi

# ---------------------------------------------------------------------------
# 5. MySQL
# ---------------------------------------------------------------------------
bold "MySQL"
MYSQL_SERVER="none"
if have mysqld || have mariadbd; then
  MYSQL_SERVER="native"
elif have mysql && mysqladmin --protocol=socket ping >/dev/null 2>&1; then
  MYSQL_SERVER="native"
elif have mysql && mysqladmin --protocol=tcp -h 127.0.0.1 ping >/dev/null 2>&1; then
  MYSQL_SERVER="native"
fi
if [ "$MYSQL_SERVER" = "native" ]; then
  version="$(mysql --version 2>/dev/null || echo 'MySQL present')"
  ok "$version"
  HAVE+=("MySQL server")
  case "$version" in
    *8.4*) ;;
    *) miss "MySQL 8.0 is accepted; 8.4 LTS is the target (same DDL, utf8mb4_0900_ai_ci)" ;;
  esac
elif [ "$MODE" = "apply" ] && [ "$APT" = "yes" ] && can_sudo && announce "install mysql-server (the version your distro ships; 8.0 works, 8.4 is the target)"; then
  as_root apt-get install -y mysql-server
  as_root systemctl enable --now mysql 2>/dev/null || true
  MYSQL_SERVER="native"
  DID+=("MySQL server")
elif [ "$MODE" = "apply" ] && have docker && announce "no MySQL on this machine: run MySQL 8.4 in Docker on port 3306"; then
  MYSQL_SERVER="docker"
  DID+=("MySQL 8.4 in Docker")
else
  miss "no MySQL server and no way to install one"
  TODO+=("MySQL missing: install mysql-server, or Docker for the container fallback")
fi

# ---------------------------------------------------------------------------
# 6. The project
# ---------------------------------------------------------------------------
bold "Project"
if [ ! -f "$PROJECT_DIR/composer.json" ]; then
  bad "no composer.json in $PROJECT_DIR — run this script from the repository root"
  exit 2
fi
say "  project: $PROJECT_DIR"

# .env
if [ ! -f "$PROJECT_DIR/.env" ]; then
  if [ "$MODE" = "apply" ]; then
    cp "$PROJECT_DIR/.env.example" "$PROJECT_DIR/.env"
    DID+=(".env created from .env.example")
  else
    miss ".env missing"
    TODO+=(".env missing: run without --check")
  fi
else
  ok ".env present"
  HAVE+=(".env")
fi

# database password: generate once, keep it in .env, never print it
DB_PASSWORD=""
if [ -f "$PROJECT_DIR/.env" ]; then
  DB_PASSWORD="$(sed -n 's/^DB_PASSWORD=//p' "$PROJECT_DIR/.env" | head -1)"
fi
if [ -z "$DB_PASSWORD" ] && [ "$MODE" = "apply" ]; then
  DB_PASSWORD="$(openssl rand -hex 16 2>/dev/null || head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')"
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD}|" "$PROJECT_DIR/.env"
  DID+=("database password generated into .env (not printed)")
  say "  database password generated and stored in .env (it is not shown here)"
fi

# APP_KEY
if [ -f "$PROJECT_DIR/.env" ]; then
  if grep -q '^APP_KEY=$' "$PROJECT_DIR/.env" || ! grep -q '^APP_KEY=base64:' "$PROJECT_DIR/.env"; then
    if [ "$MODE" = "apply" ] && have php; then
      php "$PROJECT_DIR/artisan" key:generate --force >/dev/null
      DID+=("APP_KEY")
    else
      miss "APP_KEY empty"
    fi
  else
    ok "APP_KEY set"
  fi
fi

# composer install
if [ "$MODE" = "apply" ] && have composer; then
  if [ ! -d "$PROJECT_DIR/vendor" ]; then
    bold "→ composer install"
    ( cd "$PROJECT_DIR" && composer install --prefer-dist --no-interaction --no-progress )
    DID+=("vendor/ (composer install)")
  else
    ( cd "$PROJECT_DIR" && composer install --prefer-dist --no-interaction --no-progress --no-scripts >/dev/null 2>&1 ) || true
    ok "vendor/ present"
    HAVE+=("composer dependencies")
  fi
elif [ ! -d "$PROJECT_DIR/vendor" ]; then
  miss "vendor/ missing"
  TODO+=("run composer install")
fi

# database, user, trigger privilege
if [ "$MODE" = "apply" ] && have php && [ -f "$PROJECT_DIR/.env" ] && [ -n "$DB_PASSWORD" ]; then
  if [ "$MYSQL_SERVER" = "docker" ]; then
    if docker ps --format '{{.Names}}' | grep -qx clinicflow-mysql; then
      ok "container clinicflow-mysql already running"
    else
      bold "→ start MySQL 8.4 in Docker"
      docker run -d --name clinicflow-mysql \
        -e MYSQL_ROOT_PASSWORD="$DB_PASSWORD" \
        -e MYSQL_DATABASE=clinicflow \
        -e MYSQL_USER=clinicflow \
        -e MYSQL_PASSWORD="$DB_PASSWORD" \
        -p 3306:3306 mysql:8.4 >/dev/null
      DID+=("MySQL container")
      sleep 12
    fi
  elif [ "$MYSQL_SERVER" = "native" ] && can_sudo && announce "create the clinicflow database and user, and allow trigger creation (needed by the migrations)"; then
    as_root mysql <<SQL
CREATE DATABASE IF NOT EXISTS clinicflow CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS 'clinicflow'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'clinicflow'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON clinicflow.* TO 'clinicflow'@'localhost';
SET GLOBAL log_bin_trust_function_creators = 1;
FLUSH PRIVILEGES;
SQL
    DID+=("database clinicflow, user clinicflow, log_bin_trust_function_creators=1")
  fi
fi

# migrate + seed
if [ "$MODE" = "apply" ] && have php; then
  bold "→ php artisan migrate --force"
  ( cd "$PROJECT_DIR" && php artisan migrate --force )
  bold "→ php artisan demo:seed"
  ( cd "$PROJECT_DIR" && php artisan demo:seed )
  DID+=("schema migrated, demo data seeded")
else
  SKIPPED+=("migrate and demo:seed (run again without --check)")
fi

# web/.env.local
if [ -d "$WEB_DIR" ]; then
  if [ ! -f "$WEB_DIR/.env.local" ]; then
    if [ "$MODE" = "apply" ]; then
      printf 'API_BASE_URL=http://127.0.0.1:8000\n' > "$WEB_DIR/.env.local"
      DID+=("web/.env.local")
    else
      miss "web/.env.local missing"
    fi
  elif ! grep -q '^API_BASE_URL=' "$WEB_DIR/.env.local"; then
    if [ "$MODE" = "apply" ]; then
      printf 'API_BASE_URL=http://127.0.0.1:8000\n' >> "$WEB_DIR/.env.local"
      DID+=("API_BASE_URL appended to web/.env.local")
    fi
  else
    ok "web/.env.local"
    HAVE+=("web/.env.local")
  fi

  # npm ci
  if [ "$MODE" = "apply" ] && have npm; then
    if [ ! -d "$WEB_DIR/node_modules" ] || [ "$WEB_DIR/package-lock.json" -nt "$WEB_DIR/node_modules" ]; then
      bold "→ npm ci (web/)"
      ( cd "$WEB_DIR" && npm ci --no-audit --no-fund )
      DID+=("web/node_modules (npm ci)")
    else
      ok "web/node_modules present"
      HAVE+=("web dependencies")
    fi
  elif [ ! -d "$WEB_DIR/node_modules" ]; then
    miss "web/node_modules missing"
    TODO+=("run npm ci inside web/")
  fi
fi

# ---------------------------------------------------------------------------
# 7. What happened, and how to run it
# ---------------------------------------------------------------------------
say ""
bold "Result"
if [ "$MODE" = "check" ]; then
  say "  (check only — nothing on this machine was changed)"
fi
if [ "${#DID[@]}" -gt 0 ]; then
  say "  fixed:"
  for item in "${DID[@]}"; do say "   + $item"; done
elif [ "${#TODO[@]}" -eq 0 ]; then
  say "  fixed: nothing — the machine already had what ClinicFlow needs"
fi
if [ "${#TODO[@]}" -gt 0 ]; then
  say "  still to do:"
  for item in "${TODO[@]}"; do say "   - $item"; done
fi
if [ "${#SKIPPED[@]}" -gt 0 ]; then
  say "  skipped:"
  for item in "${SKIPPED[@]}"; do say "   - $item"; done
fi

say ""
bold "Run it"
cat <<'RUN'
  # terminal 1 — the API
  php artisan serve --port=8000

  # terminal 2 — the web app
  cd web && npm run dev            # http://localhost:3000/ar/providers

  # optional: the scheduler that releases expired holds
  php artisan schedule:work
RUN

say ""
bold "Demo sign-in (created by php artisan demo:seed)"
cat <<'DEMO'
  patient@demo.clinicflow.test / Demo!Passw0rd2026
  doctor@demo.clinicflow.test  / Demo!Passw0rd2026
DEMO

if [ "${#TODO[@]}" -gt 0 ]; then
  exit 1
fi
exit 0
