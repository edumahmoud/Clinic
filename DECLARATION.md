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
| Patients | `/app/patients` | **wired** | `GET /api/v1/providers/{provider}/patients` with the API's own `q` (the search is server-side, debounced) and its `meta.total`. A row is the API's `patient_id`, `display_name`, `phone` and `appointment_count`, nothing else: the endpoint carries no balance and no clinical record, so the screen shows neither, and the export is a CSV of the rows on screen |
| Team | `/app/team` | **wired** | `GET /api/v1/providers/{provider}/members` (the supervisor's route): each card is a membership's own name, email, job title, specialty, status, roles and the capabilities the server granted it. There is no invite: `POST .../members` exists but adding staff is not wired in this UI yet, so no button promises it. A caller the route refuses sees that the list is the centre manager's |
| Finance | `/app/finance` | **wired** | `GET /api/v1/providers/{provider}/reports/revenue` for today, per currency (collected, refunded, net - the ledger), and the same appointments list the desk reads for what today's visits still owe (`amount_due_minor`). Recording a payment or a refund has no route in the API yet, so the screen says the action is not wired rather than showing a button that cannot work |
| Reports | `/app/reports` | **wired** | `GET .../reports/appointments` (totals, by status, by day), `GET .../reports/rates` (no-show and cancellation rates) and `GET .../reports/revenue`, for today, seven days or thirty. The API's `.../reports/{report}/export` is not wired: the UI's proxy hands every answer back as JSON, and a CSV or PDF needs its own content type passed through |
| Records | `/app/records` | **wired** | the day's visits from `GET providers/{provider}/appointments`, then `GET .../appointments/{appointment}/medical-record` (the note, its history and the corrections) and `GET .../appointments/{appointment}/orders` for what the doctor asked for. There is no route that lists records across visits, so the list is the visits and the note is read per visit. Writing a note is closed on the server (gate G-05) |
| Doctors | `/app/doctors` | **wired** | `GET providers/{provider}/catalogue` - its `doctors`, with each one's services, branches and lowest price worked out from the same answer's `offerings`. The catalogue returns a doctor's name and id only (no speciality, licence or picture), so the cards say that instead of showing a blank |
| Week schedule | `/app/schedule` | **wired** | `GET providers/{provider}/doctors/{doctor}/availability` - the branch, the weekdays, the window on each and the break inside it, which are the rules the slots are generated from. A day with no rule is drawn as a day off. Editing the week has a route (`PUT .../availability`, staff) that this screen does not offer yet |
| Services and prices | `/app/services` | **wired** | `GET providers/{provider}/catalogue` - services with their offerings: doctor, branch, duration, price, currency, booking mode and collection policy. Reading only; the write routes exist (`PATCH .../services/{service}`, `.../offerings/{offering}`) and are not wired here |
| Settings | `/app/settings` | **wired** | `GET providers/{provider}` for the centre's name, phone, address and branches; `PATCH providers/{provider}` saves them and the screen reports what the server answered. The logo route (`POST .../logo`) takes a file and is not wired |
| Notifications | `/app/notifications` | **wired** | `GET me/notifications` (with `meta.unread`), `POST me/notifications/{id}/read`, `POST me/notifications/read-all`, and the preferences matrix at `GET`/`PATCH auth/me/notifications/preferences` (five events x two channels, saved on every toggle) |
| Account | `/app/account` | **wired** | `GET auth/me` for the account, `PATCH auth/me` for the name, `POST auth/password` for the password (with the API's own 12-character rule), and the memberships the session already holds. The account picture has a route that takes a file and is not wired |
| Platform console | `/platform`, `/platform/providers`, `/platform/activations` | **wired** | `GET platform/providers` (a centre with its members and branches) and `POST providers/{provider}/status` for the decision - the same call behind the overview, the providers list and the activations queue (which is the `pending` slice) |
| Platform audit | `/platform/audit` | **not in the API** | the per-centre trail exists (`providers/{provider}/audit-log`, supervisor only) but nothing reads every centre at once; the screen states the gap and the shape it needs |
| Platform settings | `/platform/settings` | **not in the API** | the gates live in the deployment's configuration and no route reads or writes them; the screen lists them and states the gap instead of drawing toggles that save nothing |
| Patient portal | — | **removed** | the web is the staff's surface. A patient's account opens in the ClinicFlow app; the API keeps serving that app unchanged |

The role, the centre and the capabilities are real: `SessionProvider` reads
`/auth/me` and `/me/memberships`, keeps only active memberships, and hands the screens
the capabilities the API returned, so a screen the API would refuse is not offered.

## Screens of the old app with no counterpart here

| Old screen | Where it went |
| --- | --- |
| The doctor's week (`/centre/doctors/[doctor]`, doctor-week, doctor-offering) | **not carried**. The API endpoints remain; no screen here yet. |
| Centre tabs (offers, broadcast, audit, services, schedule) | replaced by the z.ai screens of the same purpose, all mock for now. |
| The visit screen and its actions | replaced by `/app/appointments`, wired to the API. |

## Gaps to decide

1. **Locale routing is gone.** The z.ai app is Arabic-only and has no `/ar` and `/en`
   routes and no i18n dictionaries. Anything that links to `/<locale>/...` (the old
   deep links, the API's locale-aware redirects) will not resolve. Carrying i18n into
   this app is a separate piece of work.
2. **The first sign-in is Arabic-only and carries no locale in its path.** The old flow
   lived at `/<locale>/onboarding` and `/<locale>/start`; these live at `/onboarding` and
   `/start`, so a bookmarked old link does not resolve.
3. **No screen shows demo data.** Every screen the shell opens reads the API, and the
   ones the API cannot answer say so on the screen itself. The z.ai fixtures survive only
   as `ui/src/lib/data.ts`: the role catalogue and the shape of a role, never a row a
   screen displays.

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

## One list toolbar for every list

The lists that carry a filter and a search (appointments, the desk, patients, the team)
share one toolbar component, `ListToolbar` in `src/components/ui.tsx`, with `SearchInput`
beside it. On a wide screen the filters and the search sit on one row and the search takes
whatever width is left; on a narrow one the search drops to its own full-width line. The
screens do not each invent their own arrangement, so a change to the pattern is one edit.

## What the API does not offer yet

Each gap is named on the screen that would use it, and none of them is filled with invented
data. The list, with the shape the screen needs:

1. **Recording a payment or a refund.** The ledger is readable (`reports/revenue`) but
   nothing writes an entry, so finance shows what was collected and what is still owed and
   names the gap.
2. **Report files.** `reports/{report}/export` answers CSV or PDF; `api/proxy` passes every
   answer through as JSON, so a download cannot survive it. Needs the proxy to stream the
   original content type.
3. **A visit's state history.** The API writes it on every transition and does not expose
   it, so the appointment drawer has no timeline rather than an invented one.
4. **A patient's balance and clinical record.** `providers/{provider}/patients` returns who
   the patient is and how many visits they had, and nothing more.
5. **Records across visits.** The clinical note is read per appointment
   (`providers/{provider}/appointments/{appointment}/medical-record`); a list of a day's or a
   patient's records in one call does not exist.
6. **Staff-side booking.** `POST appointments` is the patient's own route (it needs a
   verified patient number), so the desk cannot book from the web. The "new appointment"
   button was removed rather than left to toast.
7. **A platform-wide audit trail.** `GET /api/v1/platform/audit-log?provider_id=&actor_user_id=&action=&entity_type=&from=&to=&per_page=` behind `platform.admin`, reading
   `provider_audit_log` and answering `{data: [{id, provider_id, actor{user_id, role}, action, entity_type, entity_id, before, after, ip_address, occurred_at}], meta}`.
8. **Platform settings.** `GET`/`PATCH /api/v1/platform/settings` behind `platform.admin`,
   answering `{gates: [{id, label, state: "open"|"closed", updated_at, updated_by}]}` and
   writing one audit row per change. Today the gate states are deployment configuration.
9. **A doctor's speciality, licence and picture in the catalogue.**
   `providers/{provider}/catalogue` answers `{id, name, specialty: null}` per doctor; the
   members endpoint has the speciality and the licence, the photo has its own public route.
   The doctors screen shows a name and says the rest is not in the catalogue.
10. **Presence.** There is no "who is online" signal, so the home screen's team-presence
    strip was removed rather than simulated; the team screen shows the members instead.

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
- Every screen was rendered against a stub API at 1440 and 390 pixels and the screenshots
  inspected: home, desk, appointments, patients, records, doctors, schedule, services,
  finance, reports, team, settings, notifications, account and the platform console.
- The Laravel suite, pint and phpstan are untouched by this branch (no PHP file changed).
