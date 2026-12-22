# Deployment

## Vercel

- Vercel serves the Laravel API through the PHP runtime and routes in `vercel.json`.
- Keep the Vercel Framework Preset set to **Other** so the project uses `vercel.json`.
- Vercel does not apply Laravel migrations as part of this configuration. Database migrations must be run separately through the approved database procedure below.
- Behind the platform proxy, set `TRUSTED_PROXIES` to the platform's documented proxy range. Do not assume proxy addresses are fixed.

## Render

- `render.yaml` deploys the `main` branch automatically and builds the repository-root `Dockerfile`.
- The root `Dockerfile` starts the service through `docker/start.sh`. The alternate `docker/Dockerfile` also delegates to the same script.
- A normal Render deploy must **not** apply database migrations. `docker/start.sh` runs `php artisan migrate --force` only when `RUN_MIGRATIONS=true` is explicitly set. The default is false.
- Do not set `RUN_MIGRATIONS=true` in the Render Blueprint. Use a controlled, approved migration operation instead.

## Production migration procedure

A merge that adds migrations is not approval to apply them. Before a production migration:

1. Review every new migration's `up()` and `down()`, affected tables, constraints, indexes, triggers, lock behavior, and expected runtime.
2. Confirm the target production database and current migration status with `php artisan migrate:status`.
3. Take a full MySQL backup immediately before the change. Use a secure shell or database console; never put credentials or backup files in Git.
   ```bash
   mysqldump --host="$DB_HOST" --port="${DB_PORT:-3306}" --user="$DB_USERNAME" --password \
     --single-transaction --routines --triggers --events \
     --default-character-set=utf8mb4 "$DB_DATABASE" > clinic-before-migrations.sql
   ```
4. Verify the backup is non-empty and perform a restore rehearsal into an isolated database. Record the backup location and timestamp.
5. Obtain explicit owner approval, then run the reviewed migrations from a controlled Render Shell or database runner:
   ```bash
   php artisan migrate:status
   php artisan migrate --force
   php artisan migrate:status
   ```
6. Verify the application health endpoint `/up`, authentication, booking, patient-file access rules, and runtime logs.

## Rollback

- First roll back the application deployment to the last known-good commit so the running code no longer expects the new schema.
- Review each migration's `down()` before running it. Only use `php artisan migrate:rollback --step=N --force` when the rollback is known to be safe and no new data would be lost.
- If a migration is destructive, has already accepted writes, or cannot be safely reversed, restore the verified pre-migration backup to a separate database and switch the application only after validation. Do not improvise a rollback against production.
- Keep the backup until the new deployment and data integrity checks have passed.

## Secrets and configuration

- Keep `APP_KEY`, database passwords, Firebase service-account credentials, and other private keys in the hosting provider's secret environment settings only.
- Never commit service-account JSON files or private signing keys.
- Public mobile Firebase client configuration is not a substitute for the server-side Firebase service-account credentials.
