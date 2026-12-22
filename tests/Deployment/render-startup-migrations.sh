#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/bin"

cat > "$tmp/bin/php" <<'PHP'
#!/bin/sh
printf '%s\n' "$*" >> "$PHP_CALL_LOG"
PHP
chmod +x "$tmp/bin/php"

log="$tmp/php-calls.log"

# Default and explicit false must not apply migrations.
: > "$log"
env -u RUN_MIGRATIONS PORT=8080 PHP_CALL_LOG="$log" PATH="$tmp/bin:$PATH" sh "$root/docker/start.sh"
! grep -Fxq 'artisan migrate --force' "$log"
grep -Fxq 'artisan config:cache' "$log"
grep -Fxq "artisan serve --host 0.0.0.0 --port 8080" "$log"

: > "$log"
RUN_MIGRATIONS=false PORT=8080 PHP_CALL_LOG="$log" PATH="$tmp/bin:$PATH" sh "$root/docker/start.sh"
! grep -Fxq 'artisan migrate --force' "$log"

# Only an explicit opt-in may run the migration command.
: > "$log"
RUN_MIGRATIONS=true PORT=8080 PHP_CALL_LOG="$log" PATH="$tmp/bin:$PATH" sh "$root/docker/start.sh"
grep -Fxq 'artisan migrate --force' "$log"
