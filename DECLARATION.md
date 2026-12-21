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
| Sign in | `/` | **wired** | `POST /api/v1/auth/login` (through `POST /api/session`), then `GET /api/v1/auth/me` and `GET /api/v1/me/memberships` |
| Home | `/app` | **mock** (greeting and numbers) | reads the session: the name, the centre and the capabilities come from the API; the figures are demo |
| Desk | `/app/desk` | **mock** | — (queue, check-in and collection are demo rows) |
| Appointments | `/app/appointments` | **mock** | — |
| Patients | `/app/patients` | **mock** | — |
| Team | `/app/team` | **mock** | — |
| Finance | `/app/finance` | **mock** | — |
| Reports | `/app/reports` | **mock** | — |
| Records, doctors, schedule, services, settings, notifications, account | `/app/*` | **mock** | — |
| Platform console | `/platform` | **mock** | — |
| Patient portal | `/patient` | **mock** | — |

The role, the centre and the capabilities are real: `SessionProvider` reads
`/auth/me` and `/me/memberships`, keeps only active memberships, and hands the screens
the capabilities the API returned, so a screen the API would refuse is not offered.

## Screens of the old app with no counterpart here

| Old screen | Where it went |
| --- | --- |
| First sign-in flow (`/onboarding`: phone, code, password) | **not carried**. The API still serves it (`/auth/onboarding/*`), and `POST /api/session` still answers `onboarding` for an account that owes it, but this UI has no screen for that step yet. |
| The doctor's week (`/centre/doctors/[doctor]`, doctor-week, doctor-offering) | **not carried**. The API endpoints remain; no screen here yet. |
| The centre's start screen (`/start`, centre-start-form) | **not carried** (create a centre: name, logo, colour). |
| Centre tabs (offers, broadcast, audit, services, schedule) | replaced by the z.ai screens of the same purpose, all mock for now. |
| The visit screen and its actions | replaced by `/app/appointments` (mock). |

## Gaps to decide

1. **Locale routing is gone.** The z.ai app is Arabic-only and has no `/ar` and `/en`
   routes and no i18n dictionaries. Anything that links to `/<locale>/...` (the old
   deep links, the API's locale-aware redirects) will not resolve. Carrying i18n into
   this app is a separate piece of work.
2. **First sign-in has no screen.** An account that owes the phone/code/password steps
   is told so at the door (`reason: onboarding`) but has nowhere to go in this app.
3. **Everything but the door is demo data.** The screens are laid out and permission-
   checked, but the rows are the z.ai fixtures.

## Checks

- `npm run build` in `ui/`: passes.
- `npx tsc --noEmit` in `ui/`: passes.
- The Laravel suite, pint and phpstan are untouched by this branch (no PHP file changed).
