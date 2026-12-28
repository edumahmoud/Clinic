# ClinicFlow

Healthcare marketplace connecting patients with independent doctors, clinics and medical
centres. Egypt first (`EG`), designed for more countries later.

**Status:** the repository holds three parts that ship together — the backend API at
the root, the staff console in `ui/`, and the patient/doctor app in `mobile/`. The API is
complete under `/api/v1`, green on MySQL 8.4 in CI, with a scripted end-to-end journey
(`scripts/smoke-journey/run.sh`) that walks the whole flow over real HTTP without seeding
anything.

| Part | Path | Stack | Run it |
| --- | --- | --- | --- |
| API | `/` | Laravel 13, PHP 8.4, MySQL 8.4 | `php artisan serve` (below) |
| Staff console | `ui/` | Next 16.5, React 19.3, TypeScript, Tailwind | `cd ui && npm install && npm run dev` |
| Patient and doctor app | `mobile/` | Flutter (Dart) | `cd mobile && flutter run` (see `mobile/SETUP-LOCAL.md`) |

The database those three read is described as it actually is — tables, columns, keys,
indexes and constraints read out of `information_schema` — in
[docs/database/erd-current-state.md](docs/database/erd-current-state.md) and
[docs/database/data-dictionary-current-state.md](docs/database/data-dictionary-current-state.md).
Both are generated from the live schema, not written by hand, and are regenerated when the
schema changes.

## How changes land

Work accumulates on a branch and reaches `main` once. Commits are saved to the branch as
they happen, and nothing is deployed from it: no preview build, no production build. When
the batch is finished the whole branch is merged into `main` in one merge, and that merge
is the single deploy.

Both `vercel.json` and `ui/vercel.json` carry `git.deploymentEnabled` with `main` only, so
Vercel builds `main` and nothing else. Keep it that way when adding projects or branches.

A merge is not approval to run migrations: the production migration procedure in
`DEPLOYMENT.md` still applies to every migration a merge brings.

## Exports and their limits

The three reports export as CSV and PDF from the same service the JSON uses, so a file
can never disagree with the screen it came from.

- **CSV** is UTF-8 with a byte-order mark, so a spreadsheet opens Arabic correctly, and it
  carries every row of every section.
- **PDF** is written by a small dependency-free writer (`app/Reports/ReportExporter.php`)
  using the built-in Helvetica font. Helvetica is Latin-only, so a PDF renders non-Latin
  text as `?`; the CSV is the format to use when Arabic values must be read. Rendering
  Arabic in PDF needs an embedded font, which means a PDF library and a dependency we have
  not added.

## What is built

| Area | What works |
| --- | --- |
| Identity | register, sign in, bearer token and SPA session from the same endpoints, `me`, logout; patient and doctor self-service profiles (`/me/patient`, `/me/doctor`) |
| Tenancy | providers, branches, memberships, role and capability grants, tenant integrity through composite foreign keys |
| Staff | add a member, change role and capabilities, suspend and activate; `staff` capability delegation; nobody edits their own authority and the last supervisor is protected |
| Catalogue | branches, services, offerings (price, duration, booking mode, collection policy), weekly doctor schedules and idempotent slot generation |
| Scheduling | slot generation from a schedule version, availability reads, DST-safe branch-local service dates |
| Booking | atomic booking under per-doctor/per-date guard rows, idempotency keys, holds and expiry sweep, cancel and reschedule, short readable booking reference (`CF-7K3M9A`) |
| Lifecycle | check-in, collect, start, complete, no-show, with an append-only status history. A booking is confirmed on the spot: there is no approval step, and collection comes before the visit starts (G-06, decided 19 December 2026): `start` is refused with `409 payment_not_collected` until the visit's obligation is paid |
| Payments | obligations derived from an append-only cash ledger, payments, refunds, void before money |
| Marketplace | public provider directory, offerings and availability for any signed-in patient |
| Medical record | one diagnosis/notes note per visit, immutable, corrected by new rows, with database-enforced author and patient |
| Notifications | transactional outbox, in-app inbox, read state; the delivery channel is not built |
| Reports | appointments by day/doctor/status, revenue from the ledger per branch and currency, no-show and cancellation rates — all in the branch's local days |
| Platform | platform-admin grant, pending-provider queue, activation and suspension of providers |

Design decisions and their reasons are in [docs/execution/DECISIONS.md](docs/execution/DECISIONS.md);
the API shape is in [docs/execution/API_CONTRACT.md](docs/execution/API_CONTRACT.md).

## Demo ceilings

The credential doors are rate-limited: every auth route per address, self-registration
per address and per number, and sign-in codes per number. The ceilings live in
`config/throttles.php` and can be raised from the environment (`AUTH_THROTTLE_PER_MINUTE`,
`PATIENT_REGISTER_PER_HOUR`, `PATIENT_REGISTER_IP_PER_HOUR`,
`PATIENT_REGISTER_NUMBER_PER_HOUR`, `PATIENT_CODES_PER_HOUR`,
`PATIENT_RESEND_COOLDOWN_SECONDS`) for a demo period. **Demo values are raised
temporarily and returned to their defaults before real use.**

## Running it locally

You need PHP 8.4, Composer, and MySQL 8.4.

```bash
composer install
cp .env.example .env
php artisan key:generate

# create the databases first, for example:
#   CREATE DATABASE clinicflow CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
#   CREATE DATABASE clinicflow_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

php artisan migrate
php artisan serve            # http://127.0.0.1:8000
```

`DB_*` in `.env` points at your MySQL 8.4 instance; `DB_TEST_DATABASE` is the database
the test suite uses. Triggers are created by the migrations, so the database user needs
`TRIGGER` (on a managed MySQL that means `SET GLOBAL log_bin_trust_function_creators = 1`
or the equivalent grant).

Background work runs from the scheduler:

```bash
php artisan schedule:work    # releases expired holds and drains the outbox every minute
```

To make an account a platform administrator (the first grant is deliberately not an
HTTP route):

```bash
php artisan platform:grant-admin you@example.com
```

The console and the app talk to the same API: point the console at it with
`API_BASE_URL` (`.env.local` in `ui/`), and the app at it with `API_BASE_URL` in
`mobile/` (see `mobile/SETUP-LOCAL.md`). Neither one holds its own data.

## Checks

```bash
./vendor/bin/pint --test          # code style
./vendor/bin/phpstan analyse      # static analysis
php artisan test                  # the whole suite, on MySQL 8.4
```

CI runs the same three steps plus the smoke journey:

```bash
BASE_URL=http://127.0.0.1:8000 ./scripts/smoke-journey/run.sh
```

That script registers accounts, onboards a provider, builds its catalogue, publishes a
schedule, generates slots, books as a patient, races a duplicate booking, replays an
idempotency key, checks the patient in as the clinic, reads both inboxes and reads the reports —
printing every status code and the fields that matter.

## Not built

- Any external notification channel (email, SMS, push). The outbox is the seam.
- Payment gateways and webhooks: the ledger records what staff take at the desk.
- Provider self-verification: a provider stays `pending` until a platform admin opens it.
- The launch gates G-01..G-07 in [docs/execution/OPEN_GATES.md](docs/execution/OPEN_GATES.md),
  which wait on commercial, legal and clinical decisions.

## Documentation

The database as it is (generated from `information_schema`, current state):

- [ERD — current state](docs/database/erd-current-state.md) — the 78 tables grouped by domain, with their relations.
- [Data dictionary — current state](docs/database/data-dictionary-current-state.md) — every table: purpose, keys, indexes, constraints and columns.
- Comparison with the proposed design in PR #1 is the closing section of that dictionary — what exists, what the proposal adds, and what exists here and is not in it.

Execution records (start here):

- [API Contract](docs/execution/API_CONTRACT.md) — every route, its guard and its errors.
- [Decisions](docs/execution/DECISIONS.md) — the choices made while building, with reasons.
- [GLM Final Review](docs/execution/GLM_FINAL_REVIEW.md) — the ordered review list and the open questions.
- [GLM Autonomy and Pre-Authorization](docs/execution/GLM_AUTONOMY_AND_PREAUTHORIZATION.md) — standing task-scoped authorization and safety boundaries.
- [Open Gates](docs/execution/OPEN_GATES.md) — what still needs an owner decision.
- Phase notes: `docs/execution/PHASE_1..PHASE_13`.

Design package:

- [Database Engine Decision — MySQL 8.4 LTS/InnoDB](docs/architecture/database-engine-decision-mysql-84.md)
- [Physical Database Design v2](docs/database/physical-database-design-v2.md)
- [Data Dictionary v2](docs/database/data-dictionary-v2.md)
- [Authorization Matrix v1](docs/security/authorization-matrix-v1.md)
- [Booking State Machine and Concurrency Plan v1](docs/booking/booking-state-machine-and-concurrency-v1.md)
- [API Contract Catalogue v1](docs/api/api-contract-catalogue-v1.md)
- [Hybrid Medical Record Access Model](docs/security/hybrid-medical-record-access-model-v1.md)
- [Threat Model and Security Go-Live Gate v1](docs/security/threat-model-and-go-live-gate-v1.md)
- [Architecture Decisions](docs/architecture/architecture-decisions.md)
- [Egypt-First Rollout Baseline](docs/product/egypt-first-rollout.md)
- [Egypt Regulatory & Commercial Research v1](docs/compliance/egypt-regulatory-commercial-research-v1.md)
- [Deployment, SRE and Runbooks v1](docs/operations/deployment-sre-and-runbooks-v1.md)
- [End-to-End Delivery Plan v1](docs/planning/end-to-end-delivery-plan-v1.md)
- [Complete System Architecture v1](docs/architecture/system-architecture-v1.md)

## Architecture direction

| Area | Decision |
| --- | --- |
| Backend | Laravel modular monolith, PHP 8.4 |
| Database | MySQL 8.4 LTS (InnoDB) |
| API | versioned REST under `/api/v1` |
| Booking consistency | transactions, guard rows, generated-column unique constraints, idempotency keys |
| Authorization | RBAC + ABAC, enforced server-side from the database |
| Events | transactional outbox |
| Clients | Next console in `ui/`, Flutter app in `mobile/`, both on the same `/api/v1` |
