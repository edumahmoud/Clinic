# ClinicFlow — Phase 1 Foundation

**Status:** implemented on `feat/phase-0-repo-audit`
**Date:** 2026-12-18
**Scope:** the Phase 1 items in `docs/GLM_EXECUTION_MASTER_PROMPT.md` §12 — repository structure, Laravel application, MySQL 8.4/InnoDB schema foundation, CI, environment examples — narrowed by the owner to: CI on MySQL 8.4, `.gitignore`, `phpunit.xml`, the first migrations, and this document.

Nothing in this phase adds frontend code, product endpoints, seed data or mock business logic. Every table and every test here runs against a real MySQL 8.4 server.

---

## 1. What exists after Phase 1

| Path | Purpose |
|---|---|
| `artisan`, `bootstrap/`, `config/`, `public/`, `routes/`, `storage/` | Laravel 13 application skeleton (PHP 8.4) |
| `config/database.php` | MySQL connection only; SQLite, PostgreSQL and SQL Server are deliberately absent |
| `app/Models/User.php` | Global identity model, UUID keys, `account_status` |
| `app/Providers/AppServiceProvider.php` | Strict models outside production; destructive migrations refused in production |
| `routes/web.php` | `GET /` readiness endpoint reporting engine and server version |
| `database/migrations/2026_12_18_000001_create_identity_tables.php` | `users`, `password_reset_tokens`, `sessions` |
| `database/migrations/2026_12_18_000002_create_provider_tenancy_tables.php` | `providers`, `branches`, `provider_memberships`, `provider_role_assignments`, `provider_capability_assignments` |
| `phpunit.xml` | Four suites (Unit, Feature, Database, Concurrency), MySQL forced, no SQLite fallback |
| `phpstan.neon` | Level 6 over `app`, `routes`, `database` |
| `.github/workflows/ci.yml` | MySQL 8.4 service container, version assertion, Pint, PHPStan, PHPUnit |
| `tests/` | Readiness, engine configuration, tenancy integrity and InnoDB locking contract tests |

## 2. Local setup on VS Code (Windows or macOS)

Requirements: PHP 8.4 with `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `intl`; Composer 2; MySQL 8.4 (InnoDB, `utf8mb4`); Git.

1. Clone the branch and open the folder in VS Code.
   ```bash
   git clone https://github.com/edumahmoud/Clinic.git
   cd Clinic
   git checkout feat/phase-0-repo-audit
   composer install
   ```
2. Create the two databases (development and test):
   ```sql
   CREATE DATABASE clinicflow CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   CREATE DATABASE clinicflow_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   ```
3. Copy `.env.example` to `.env` and set `DB_USERNAME` / `DB_PASSWORD` for your local MySQL. Leave `DB_CONNECTION=mysql`, `DB_TIMEZONE=+00:00` and the `utf8mb4` charset as they are.
4. Generate the application key and run the migrations:
   ```bash
   php artisan key:generate
   php artisan migrate
   ```
5. Check the stack is talking to MySQL 8.4:
   ```bash
   php artisan serve
   curl http://127.0.0.1:8000/
   ```
   The response reports `engine: mysql` and the server version; if it is not 8.4 the readiness test fails on purpose.
6. Run the checks the CI runs:
   ```bash
   ./vendor/bin/pint --test
   ./vendor/bin/phpstan analyse --memory-limit=1G
   php artisan test
   ```
   `php artisan test --testsuite=Concurrency` runs only the InnoDB locking contract tests.

Recommended VS Code extensions: PHP Intelephense and EditorConfig. The repository ships `.editorconfig`, so indentation and line endings follow it automatically.

## 3. What CI enforces

`.github/workflows/ci.yml` starts a `mysql:8.4` service container, asserts the running server reports `8.4.*`, then runs Pint (style), PHPStan (level 6) and PHPUnit against that server. The test suite is forced onto MySQL by `phpunit.xml`; a run that silently used SQLite would fail `DatabaseEngineConfigTest` and `ReadinessTest`.

## 4. Schema decisions recorded in Phase 1

These are choices the design documents left open or named inconsistently. Each is a deliberate decision, recorded here so it can be reviewed and changed in one place.

| # | Decision | Why |
|---|---|---|
| D-01 | The role-grant table is `provider_role_assignments`, not `membership_roles` | `docs/database/data-dictionary-v2.md` names it `provider_role_assignments` and states `provider_memberships` has no role column. `PRE_MIGRATION_SPEC.md` is corrected to match. |
| D-02 | Capabilities live in a separate table, `provider_capability_assignments` | `docs/security/authorization-matrix-v1.md` separates broad roles from explicit capabilities (finance, collection, clinical). One table cannot express both without a nullable overload. |
| D-03 | Conditional uniqueness uses a generated `branch_scope_key` column with the sentinel UUID `00000000-0000-0000-0000-000000000000` for provider-wide grants | MySQL has no partial indexes. A nullable column inside a unique index would allow unlimited duplicates because MySQL treats NULLs as distinct. |
| D-04 | Every provider-owned table declares `UNIQUE(provider_id, id)` and children reach parents through composite foreign keys | `physical-database-design-v2.md` §1. A single-column reference to a provider-owned parent is refused by design. |
| D-05 | Identifiers are `CHAR(36)` UUIDs generated by the application | `database-engine-decision-mysql-84.md`. No `gen_random_uuid()`, no auto-increment keys on domain tables. |
| D-06 | All timestamps are `DATETIME(6)` in UTC; branch timezones are IANA names | Same decision document. `TIMESTAMP` was rejected for its 2038 range and implicit timezone conversion. |
| D-07 | `users.email` must equal `LOWER(users.email)`; `phone` must start with `+` and be 8–16 characters | Login identifiers are stored normalised, so two rows cannot differ only by case. Full E.164 validation stays in the application layer. |
| D-08 | `config/database.php` defines only the `mysql` connection, and `DatabaseEngineGuard` refuses to boot when `database.default` is not `mysql` | The engine decision is final. Laravel merges its own default connection list into the application configuration, so the config file alone cannot remove the other drivers; the boot guard turns an accidental misconfiguration into a hard failure instead of a green test on the wrong engine. |
| D-09 | Framework infrastructure tables (`cache`, `jobs`) keep the framework migration names; domain tables start at `2026_12_18_000001` | Domain migrations must run in the order set by `PRE_MIGRATION_SPEC.md` §2, and infrastructure has no foreign keys to domain tables. |
| D-10 | The application framework is Laravel 13 on PHP 8.4, not Laravel 11 | Laravel 11 is out of support and Composer refuses every 11.x release because of published security advisories (the first CI run failed exactly there). Laravel 13 is the current stable line and requires PHP 8.3+, so `composer.json` pins `php: ^8.4` to match the CI image. |

## 5. Open questions (not invented here)

These are recorded as blockers rather than guessed. Each is either answered by the owner or deferred to the phase that needs it.

| # | Question | Current state |
|---|---|---|
| Q-01 | What are the allowed `providers.provider_type` values (clinic, group practice, solo doctor, laboratory)? | Column exists without a `CHECK` constraint; the vocabulary is not defined in any design document. Adding a `CHECK` now would invent the answer. |
| Q-02 | Is the capability vocabulary exactly `finance`, `collection`, `clinical`? | `provider_capability_assignments` enforces those three because the authorization matrix uses them by name. If the matrix is finalised with more capabilities, the `CHECK` changes in one migration. |
| Q-03 | Are `pending / active / suspended / closed` the right lifecycle values for providers, branches and memberships? | Enforced by `CHECK` constraints as a first pass; the design documents describe the states in prose but never enumerate them. |
| Q-04 | Reference data (`countries`, `currencies`, `specialties`) is migration group 01 in the pre-migration spec | Not created in Phase 1. `country_code` and `default_currency` are validated by shape only until the reference tables land in Phase 2, when foreign keys can be added. |
| Q-05 | `phone_verifications` (migration group 02) | Not created; it belongs with authentication in Phase 2. |

## 6. What Phase 1 deliberately does not include

- No authentication endpoints, policies or session flows — Phase 2.
- No frontend, no Blade views beyond the framework defaults, no Next.js or Flutter.
- No seeders, factories or fake data in product paths. Tests insert real rows through the database.
- No PSP integration, no booking logic, no clinical tables.

## 7. Next phase

Phase 2 — identity and tenancy: authentication and sessions on top of these tables, capabilities and policies wired to `provider_role_assignments` / `provider_capability_assignments`, provider onboarding, branch management, memberships, doctor affiliation and verification, plus the reference-data migration group.
