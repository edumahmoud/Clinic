# DECLARATION — `ui/zai-redesign`

What this branch does: it puts the z.ai ClinicFlow UI (`ClinicFlow-UI-e21f731a.zip`) in
place of the previous `ui/` app, keeps the pieces that talk to the Laravel API, and wires
the first screens to real endpoints. Everything not wired below is still the z.ai demo
data, and says so.

Branch: `ui/zai-redesign`, cut from `design/web-mockups` at `14b7efd`. `main` is untouched.

## What moved, what stayed

| Item | Where it is now | Note |
| --- | --- | --- |
| The z.ai app (`src/`, Tailwind 4, Next 16) | `ui/` | the previous `ui/app/[locale]/**` screens are gone |
| Session cookie helper | `ui/src/lib/session.ts` | carried unchanged |
| API rewrite (`/api/v1` → Laravel) | `ui/next.config.ts` | carried, merged with the z.ai config |
| Server-side API helper (bearer + fixtures) | `ui/src/lib/api.ts` | carried unchanged |
| Browser → API proxy (adds the bearer) | `ui/src/app/api/proxy/[...path]/route.ts` | carried unchanged |
| Sign-in route (httpOnly cookie) | `ui/src/app/api/session/route.ts` | carried; the onboarding cookie and the `code_not_sent` answer still work |
| `API_BASE_URL` | `ui/.env.example` | carried |
| Locale routing (`/[locale]`) and `ui/i18n/*.json` | **removed** | the z.ai app is Arabic-only and RTL; see "Gaps" |
| `ui/scripts/check-locales.mjs` | **removed** | nothing left to compare; the CI locale job skips itself when the script is absent |

## Screens

| Screen | Route | State | Endpoints |
| --- | --- | --- | --- |
| First run | `/` → `/setup` | **wired** | `GET /api/v1/setup/status` decides: with no account in the database the root sends the person to the screen that makes the first one, and every install after that opens on sign-in. `POST /api/v1/setup/admin` (through `POST /api/session/onboarding`) creates that account, and the flow continues to `/start` for the centre |
| Sign in | `/` | **wired** | `POST /api/v1/auth/login` (through `POST /api/session`), then `GET /api/v1/auth/me` and `GET /api/v1/me/memberships`. An account that owes its first steps is sent to `/onboarding` instead of being refused |
| First sign-in: the number | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/phone` (when a session exists), then `POST /api/v1/auth/onboarding/code`. A code that did not leave the server (`error: code_not_sent`, 502) is shown as a failure, never as "sent" |
| First sign-in: the code | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/verify`; its token is kept in the `clinic_onboarding` cookie by `POST /api/session/onboarding` |
| First sign-in: the password | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/password` (the onboarding token is the bearer), then the working token replaces it in `clinic_session` |
| Create the centre | `/start` | **wired** | `POST /api/v1/providers` (the account becomes its supervisor), then `POST /api/v1/providers/{id}/logo` when a logo was chosen |
| Home | `/app` | **wired** | `GET /api/v1/providers/{provider}/appointments` (today, in the branch's own timezone), `GET .../reports/appointments` and `.../reports/revenue` (last seven days), and the staff transitions `POST .../appointments/{appointment}/check-in`, `/start`, `/complete`. Two panels stay demo and carry a "تجريبي" tag: the activity feed and the team's presence strip |
| Desk | `/app/desk` | **wired** | the same `GET /api/v1/providers/{provider}/appointments` list, narrowed to the desk's branch; arriving a patient and starting or finishing a visit call `POST .../appointments/{appointment}/check-in`, `/start`, `/complete`. Printing the day's list is the browser's own print, not a claim that a sheet was produced. Collection stops at what is owed and sends the desk to finance |
| Appointments | `/app/appointments` | **wired** | `GET /api/v1/providers/{provider}/appointments` for the day, with the branch filter the screen applies itself and the doctor scope the API applies. The drawer moves a visit through `check-in`, `start`, `complete` and `no-show` (the last one needs its reason, which the API enforces), and the export is a CSV built from the rows on screen. The state-history timeline is gone rather than invented: the API writes that history and does not expose it yet |
| Patients | `/app/patients` | **mock** | — |
| Team | `/app/team` | **mock** | — |
| Finance | `/app/finance` | **mock** | — |
| Reports | `/app/reports` | **mock** | — |
| Records, doctors, schedule, services, settings, notifications, account | `/app/*` | **mock** | — |
| Platform console | `/platform` | **mock** | — |
| Patient portal | — | **removed** | the web is the staff's surface. A patient's account opens in the ClinicFlow app; the API keeps serving that app unchanged |

The role, the centre and the capabilities are real: `SessionProvider` reads
`/auth/me` and `/me/memberships`, keeps only active memberships, and hands the screens
the capabilities the API returned, so a screen the API would refuse is not offered.

## Screens of the old app with no counterpart here

| Old screen | Where it went |
| --- | --- |
| The doctor's week (`/centre/doctors/[doctor]`, doctor-week, doctor-offering) | **not carried**. The API endpoints remain; no screen here yet. |
| Centre tabs (offers, broadcast, audit, services, schedule) | replaced by the z.ai screens of the same purpose, all mock for now. |
| The visit screen and its actions | replaced by `/app/appointments` (mock). |

## Gaps to decide

1. **Locale routing is gone.** The z.ai app is Arabic-only and has no `/ar` and `/en`
   routes and no i18n dictionaries. Anything that links to `/<locale>/...` (the old
   deep links, the API's locale-aware redirects) will not resolve. Carrying i18n into
   this app is a separate piece of work.
2. **The first sign-in is Arabic-only and carries no locale in its path.** The old flow
   lived at `/<locale>/onboarding` and `/<locale>/start`; these live at `/onboarding` and
   `/start`, so a bookmarked old link does not resolve.
3. **Everything but the door is demo data.** The screens are laid out and permission-
   checked, but the rows are the z.ai fixtures.

Money on the home screen follows one rule: what was **collected** comes from the
provider's revenue report (the ledger finance reads), and what is **still owed** comes from
the visit's own `amount_due_minor`. The screen never subtracts one from the other: the API
reports a remaining amount of zero for a paid visit, a voided charge and a visit that was
never billed alike, so a row with nothing due says "لا مستحق" rather than "مدفوع".

The home screen's collect dialog used to answer "تم تسجيل الدفعة" with a receipt number
the server never issued. Money is the finance screen's work, so the dialog now shows what
the visit owes and sends the desk to finance; nothing is recorded from it.

The approval buttons on the home screen went the same way: `approve` and `reject` are
retired from the state machine and no route offers them, so a pending row now says it
needs the desk's review instead of offering two buttons that could not work.

## Saying which sign-in failed

`POST /api/v1/auth/login` used to answer every refusal with `422 auth.failed`, so a person
who mistyped their password and a person whose address was never registered read the same
sentence. It now answers `reason: account_not_found` or `reason: bad_password` (both 422,
`errors.email` kept as before, `auth.failed` still the fallback for anything else), and the
sign-in screen says "لا يوجد حساب بهذا البريد الإلكتروني" or "كلمة المرور غير صحيحة".

This does tell a caller whether an address has an account. That is the trade the product
asked for, and the refusal stops there: it names no role, no centre and no membership. On a
deployment with nobody in it, an unknown address is not a mistake at all - the screen sends
the person to `/setup` instead.

## Who the web is for

The web is for a centre's staff and the platform's administrators. A patient signs in from
the ClinicFlow app, which the API serves exactly as before: `auth/register` stays open and
untouched for that app, and no patient screen or link exists in this UI.

A patient registers **in the app**, through `auth/patient/register` and its verify step:
the number asks for a code, the code arrives on WhatsApp, and only that code makes the
account. That is the decision recorded here, and it is why the web has no patient sign-up
and why the API was left alone: `auth/register` is not a patient door and nothing in this
UI calls it for one.

The refusal is on the server and it keys on the **role**, not on the absence of a
membership: `POST /api/session` asks the API whether the account carries a patient profile
(`GET /me/patient`) and whether it belongs to a centre (`GET /me/memberships`) or holds the
platform grant. An account that is a patient and nothing else gets `403 patient_app_only`
and **no session cookie**, whatever the screen does; the sign-in screen says "حساب المريض
يُفتح من تطبيق ClinicFlow فقط، لا من الويب."

Staff without a centre get in, because they are staff: the administrator who finishes
`/setup` and leaves before `/start` keeps a usable session, signs in again, and lands on
`/start` to finish the centre - from the door, and from the panel's own guard if they walk
straight to `/app`. A doctor who is also a patient of the clinic is staff and gets in, which
is why the test is the role and not the presence of a patient profile.

## The server's setup door

`GET /api/v1/setup/status` answers one boolean - whether any account exists - and nothing
else: no count, no address, no name.

Two doors, and only one of them closes:

- `POST /api/v1/setup/admin` makes the first administrator and answers `403
  setup_complete` from the moment any account exists. This is the door `/setup` uses. It is
  closed on the server, not only on the screen.
- `POST /api/v1/auth/register` is a patient's own sign-up and never closes: the product
  needs a patient to be able to make their own account from their phone whatever the
  deployment holds. It makes a patient and nothing else - it creates no membership - and a
  `role` of anything but `patient` is refused with 422 rather than quietly ignored.

## Controls removed, not left dead

The z.ai sign-in screen carried a "forgot your password" link and a "remember me on this
device" checkbox. Nothing behind them existed in the old app either (there is no password
reset endpoint, and the cookie's life is fixed at eight hours), so they are gone rather
than left promising something that does not happen.

## Checks

- `npm run build` in `ui/`: passes.
- `npx tsc --noEmit` in `ui/`: passes.
- The first sign-in was driven end to end against a stub API through this app's own
  routes: `/api/session` answers `409 onboarding`, the code and verify steps answer, the
  password step carries the onboarding token, the working token lands in the session
  cookie, and `POST /api/v1/providers` then answers 201 with the session bearer.
- The Laravel suite, pint and phpstan are untouched by this branch (no PHP file changed).
