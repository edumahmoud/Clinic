# Deployment (Vercel)

The web surface runs on Vercel as a PHP serverless function.

- Entry point: `api/index.php` (boots Laravel, storage under `/tmp/storage`).
- Runtime: `vercel-php@0.8.0` (PHP 8.4), configured in `vercel.json`.
- Database: managed MySQL 8.4 (Aiven). Connection comes from environment variables.
- `/` redirects to `/login`; the health check moved to `/health`.

Environment variables required: APP_ENV, APP_DEBUG, APP_KEY, APP_URL, APP_LOCALE,
APP_FALLBACK_LOCALE, APP_TIMEZONE, LOG_CHANNEL, SESSION_DRIVER, CACHE_STORE,
QUEUE_CONNECTION, DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD.
