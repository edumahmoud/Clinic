# ClinicFlow mobile (Flutter)

The patient app for ClinicFlow, on the same Laravel API the web client uses.
There is no second backend and no copied business logic: the app reads and writes
the endpoints in `routes/api.php`, and every rule (who may book, what a slot is,
what a status means) stays on the server.

## What it talks to

| Screen | Endpoint |
| --- | --- |
| Sign in with a phone | `POST /v1/auth/patient/code`, `POST /v1/auth/patient/verify` |
| Sign in with a password | `POST /v1/auth/token` |
| Create account | `POST /v1/auth/register` |
| Session at launch | `GET /v1/auth/me`, `GET /v1/me/patient` |
| Clinics | `GET /v1/marketplace/providers` |
| Clinic services | `GET /v1/marketplace/providers/{provider}/offerings` |
| Free slots | `GET /v1/marketplace/offerings/{offering}/availability?from&to` |
| Book | `POST /v1/appointments` with `Idempotency-Key` |
| My bookings | `GET /v1/me/appointments?scope=upcoming\|past` |
| One booking | `GET /v1/me/appointments/{appointment}` |
| Cancel / move | `POST /v1/appointments/{appointment}/cancel`, `/reschedule` |
| Medical record | `GET /v1/me/appointments/{appointment}/medical-record` |
| Inbox | `GET /v1/me/notifications`, `POST /v1/me/notifications/read-all` |
| Patient profile | `GET/PATCH /v1/patient/profile` |
| Patient record | `GET/POST /v1/me/patient` |

`POST /v1/auth/token` is used instead of `/auth/login` so a phone never creates a
browser session.

## Layout

```
lib/
  core/        config, theme tokens, ar/en strings, HTTP client, storage, shared widgets
  features/
    auth/      models, repository, session controller, sign-in and register screens
    marketplace/  clinics, services, slots
    booking/   slot picker, confirm, confirmation
    appointments/ my bookings, details, medical record, inbox
    profile/   account and language
    home/, shell/
```

State is plain `ChangeNotifier` plus `FutureBuilder`-style screens; dependencies
arrive through `AppScope`, so a test swaps the API for a fake and nothing else
changes.

## Configuration

The base URL is a build-time value:

```
flutter build apk --debug --dart-define=API_BASE_URL=https://api.example.com/api/v1
```

The default (`http://10.0.2.2:8000/api/v1`) is the Android emulator's alias for a
local `php artisan serve`.

## Tokens and the cache

- The bearer token lives in the platform keystore (`flutter_secure_storage`).
- The clinic list and each clinic's catalogue are cached so the app opens to
  something useful offline; the screen says when it is showing a saved copy.
- Free slots are **never** cached: a remembered slot is a booking that fails at the
  last step.

## Tests

```
flutter test              # unit, widget and golden tests
flutter test --update-goldens
```

`test/goldens/` holds one 390x844 render per screen in both languages, so a visual
change is visible in review instead of hidden in a diff.

## Who the phone is for

The phone is the **patient app**, and nothing else. One gate decides what a
signed-in account opens:

| Account | Opens |
| --- | --- |
| No staff role (an ordinary user) | the app |
| any active provider membership (doctor, supervisor, front desk, finance, operations) | the "use the web" screen |
| a platform admin | the "use the web" screen |

The staff screen names the job, points at the web client and loads no clinic data
at all — the decision is in the router, not in the screen. A suspended membership
does not close the app, because a suspended grant is not a staff role today.

A platform admin holds an account-level grant and has no provider membership, so
the membership list cannot see one; the gate asks the admin-only
`GET /platform/providers` instead. A `roles` field on `/auth/me` would remove that
extra call, and is worth asking the API for.

The web address the staff screen shows is `WEB_APP_URL`, a build-time value like
the API base.

## Sign-in

A patient signs in with a phone and a four-digit code (`/auth/patient/code` then
`/auth/patient/verify`); the code lives five minutes and the API returns it in the
response outside production only, which is why the code screen can show a test
code during development and never in production. A password door stays beside it
for accounts created on the web.

## Not built, because the API has no endpoint for it

- Forgot / reset password.
- A specialty facet for the marketplace (`Q-01` is still open in the API), so home
  lists clinics rather than a specialty grid.
- Paying online inside the app: bookings record `collection_policy`, but the
  patient payment flow lives in the web client.

Each of these is a screen the design has and the API cannot yet answer.

## One build per centre (white label)

Every centre gets its own APK from this same code: its own name, its own logo,
its own application id, so two centres can sit side by side on one phone. The
build script does the whole thing — logo, build, align, sign, checksums:

```bash
tools/build_center.sh \
  --provider d5eb2c1a-3d0f-4217-81fd-cd028ebe1760 \
  --name "عيادة النور" \
  --icon centers/nour/icon.png \
  --package com.clinicflow.itqan
```

It prints the APK path, its size and its sha256. Without `--icon` the app keeps
the neutral ClinicFlow mark.

What each flag becomes inside the app:

| flag        | becomes                                        |
|-------------|------------------------------------------------|
| `--provider`| `CENTER_PROVIDER_ID` — the app opens on this centre's services and doctors, and the marketplace tab disappears |
| `--name`    | `CENTER_NAME` — the name on the sign-in screen, before any API call |
| `--icon`    | `CENTER_ICON` — the sign-in mark, plus the launcher icon (all densities) |
| `--package` | the Android application id                      |

Two things worth knowing:

* **No logo or name can come from the API before sign-in.** A provider is only
  readable by a signed-in patient (`GET /marketplace/providers` answers 401
  without a token, and there is no public provider route), so the build carries
  the name and the logo. After sign-in the centre's own data takes over.
* **Signing** defaults to the debug keystore, which is fine for review builds.
  For a store build pass a real one:
  `KEYSTORE=~/keys/nour.jks KEYSTORE_PASS=... KEY_ALIAS=nour KEY_PASS=... tools/build_center.sh ...`

The build is obfuscated and its symbols are written to
`build/symbols/<package>/`, so a stack trace can be read back later.

Without `--provider` the app is the marketplace app it always was: a list of
clinics, search, and the five tabs.
