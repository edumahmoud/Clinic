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

The phone is the **patient app**. One gate decides what an account opens, from
`GET /me/memberships`:

| Account | Opens |
| --- | --- |
| No membership (a patient) | the app |
| `doctor` role | the agenda only: own appointments, confirm arrival, no-show |
| `doctor` + a patient record | a chooser: "my agenda" / "my bookings" |
| supervisor, front desk, `staff`/`finance`/`reports`/`operations` | the "use the web" screen, and no clinic data is fetched |

A doctor never gets the `operations` capability: the agenda calls the narrow
`GET /me/doctor/appointments` and `POST /me/doctor/appointments/{id}/confirm`
(`{"action": "check_in" | "no_show"}`), never the provider-wide appointment list
and never the gated transition table. Until that endpoint is live the screen says
so instead of failing.

The web address the staff screen points at is `WEB_APP_URL`, a build-time value
like the API base.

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
