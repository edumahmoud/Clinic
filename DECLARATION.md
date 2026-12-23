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
| First run | `/` → `/setup` | **wired** | `GET /api/v1/setup/status` decides: with no account in the database the root sends the person to the screen that makes the first one, and every install after that opens on sign-in. `POST /api/v1/setup/admin` (through `POST /api/session/onboarding`) creates that account, and the flow continues to `/start` for the centre. `/setup` itself is guarded on the server (`ui/src/proxy.ts`): once the deployment is set up, the page is never sent - a stranger gets `/`, a signed-in account gets its own home |
| Sign in | `/` | **wired** | `POST /api/v1/auth/login` (through `POST /api/session`), then `GET /api/v1/auth/me` and `GET /api/v1/me/memberships`. An account that owes its first steps is sent to `/onboarding` instead of being refused |
| First sign-in: the number | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/phone` (when a session exists), then `POST /api/v1/auth/onboarding/code`. A code that did not leave the server (`error: code_not_sent`, 502) is shown as a failure, never as "sent" |
| First sign-in: the code | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/verify`; its token is kept in the `clinic_onboarding` cookie by `POST /api/session/onboarding` |
| First sign-in: the password | `/onboarding` | **wired** | `POST /api/v1/auth/onboarding/password` (the onboarding token is the bearer), then the working token replaces it in `clinic_session` |
| Create the centre | `/start` | **wired** | `POST /api/v1/providers` (the account becomes its supervisor), then `POST /api/v1/providers/{id}/logo` when a logo was chosen. The screen only finishes after the session reads back the new centre: a membership that does not appear is shown as a failure, never as a finished setup. `/start` is guarded on the server: no session gets `/`, an account that already works in a centre gets `/app` |
| Home | `/app` | **wired** | `GET /api/v1/providers/{provider}/appointments` (today, in the branch's own timezone), `GET .../reports/appointments` and `.../reports/revenue` (last seven days), and the staff transitions `POST .../appointments/{appointment}/check-in`, `/start`, `/complete`. Two panels stay demo and carry a "تجريبي" tag: the activity feed and the team's presence strip |
| Desk | `/app/desk` | **wired** | the same `GET /api/v1/providers/{provider}/appointments` list, narrowed to the desk's branch; arriving a patient and starting or finishing a visit call `POST .../appointments/{appointment}/check-in`, `/start`, `/complete`. Printing the day's list is the browser's own print, not a claim that a sheet was produced. Collection stops at what is owed and sends the desk to finance |
| Appointments | `/app/appointments` | **wired** | `GET /api/v1/providers/{provider}/appointments` for the day, with the branch filter the screen applies itself and the doctor scope the API applies. The drawer moves a visit through `check-in`, `start`, `complete` and `no-show` (the last one needs its reason, which the API enforces), and the export is a CSV built from the rows on screen. The state-history timeline is gone rather than invented: the API writes that history and does not expose it yet |
| Patients | `/app/patients` | **wired** | `GET /api/v1/providers/{provider}/patients` with the API's own `q` (the search is server-side, debounced) and its `meta.total`. A row is the API's `patient_id`, `display_name`, `phone` and `appointment_count`, nothing else: the endpoint carries no balance and no clinical record, so the screen shows neither, and the export is a CSV of the rows on screen |
| Team | `/app/team` | **wired** | `GET /api/v1/providers/{provider}/members` (the supervisor's route): each card is a membership's own name, email, job title, specialty, status, roles and the capabilities the server granted it. There is no invite: `POST .../members` exists but adding staff is not wired in this UI yet, so no button promises it. A caller the route refuses sees that the list is the centre manager's |
| Finance | `/app/finance` | **wired** | `GET /api/v1/providers/{provider}/reports/revenue` for today, per currency (collected, refunded, net - the ledger), the appointments list for what today's visits still owe (`amount_due_minor`), and the obligation behind each one (`appointments/{appointment}/obligation`). A payment or a refund is recorded against that obligation (`obligations/{obligation}/payments`, `/refunds`) with an idempotency key. The desk records the payment at the visit; finance keeps the ledger, the receipts and the refunds |
| Reports | `/app/reports` | **wired** | `GET .../reports/appointments` (totals, by status, by day), `GET .../reports/rates` (no-show and cancellation rates) and `GET .../reports/revenue`, for today, seven days or thirty. `.../reports/appointments/export?format=csv|pdf` downloads the file the server built from the same report |
| Records | `/app/records` | **wired** | the day's visits from `GET providers/{provider}/appointments`, then `GET .../appointments/{appointment}/medical-record` (the note, its history and the corrections) and `GET .../appointments/{appointment}/orders` for what the doctor asked for. There is no route that lists records across visits, so the list is the visits and the note is read per visit. Writing a note is closed on the server (gate G-05) |
| Doctors | `/app/doctors` | **wired** | `GET providers/{provider}/catalogue` - its `doctors`, with each one's services, branches and lowest price worked out from the same answer's `offerings`. The catalogue returns a doctor's name and id only (no speciality, licence or picture), so the cards say that instead of showing a blank |
| Week schedule | `/app/schedule` | **wired** | `GET providers/{provider}/doctors/{doctor}/availability` - the branch, the weekdays, the window on each and the break inside it, which are the rules the slots are generated from. A day with no rule is drawn as a day off. Editing the week has a route (`PUT .../availability`, staff) that this screen does not offer yet |
| Services and prices | `/app/services` | **wired** | `GET providers/{provider}/catalogue` - services with their offerings: doctor, branch, duration, price, currency, booking mode and collection policy. Reading only; the write routes exist (`PATCH .../services/{service}`, `.../offerings/{offering}`) and are not wired here |
| Settings | `/app/settings` | **wired** | `GET providers/{provider}` for the centre's name, phone, address and branches; `PATCH providers/{provider}` saves them and the screen reports what the server answered. The logo route (`POST .../logo`) takes a file and is not wired |
| Notifications | `/app/notifications` | **wired** | `GET me/notifications` (with `meta.unread`), `POST me/notifications/{id}/read`, `POST me/notifications/read-all`, and the preferences matrix at `GET`/`PATCH auth/me/notifications/preferences` (five events x two channels, saved on every toggle) |
| Account | `/app/account` | **wired** | `GET auth/me` for the account, `PATCH auth/me` for the name, `POST auth/password` for the password (with the API's own 12-character rule), and the memberships the session already holds. The account picture has a route that takes a file and is not wired |
| Platform console | `/platform`, `/platform/providers`, `/platform/activations` | **wired** | `GET platform/providers` (a centre with its members and branches) and `POST providers/{provider}/status` for the decision - the same call behind the overview, the providers list and the activations queue (which is the `pending` slice) |
| Platform audit | `/platform/audit` | **wired** | `GET platform/audit-log` - the trail across every centre, with filters for centre, action, entity type, actor and date |
| Platform settings | `/platform/settings` | **wired (read-only by design)** | `GET platform/settings` answers every launch gate with its state and the reason it is closed; the API itself says `editable: false`, because a gate is opened in the deployment's configuration once the decision it waits for is recorded |
| Booking | `/app/book` | **wired** | the patient list (`providers/{provider}/patients`), the patient-facing catalogue (`marketplace/providers/{provider}/offerings`, `/branches`, `/specialties`), the doctor's week (`marketplace/offerings/{offering}/availability`) and `POST appointments` with an idempotency key. Shown only to a member holding the `booking` grant |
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

## This batch: money, exports, booking, the catalogue, the console

Five gaps were closed after the screens went live, and one rule was settled in the repo
as `docs/booking-spec.md`.

**Money is recorded, not just reported.** `POST providers/{provider}/obligations/{obligation}/payments`
and `/refunds` were already there behind the `finance` capability; the web now drives them.
The dialog reads the visit's own obligation first, so the amount it offers is the amount
the API says is left, and every attempt carries an `Idempotency-Key` the proxy forwards.
The settled shape has no gateway: the patient sees the price, pays at the centre, and
**reception's confirmation at the desk** is what closes the obligation - so the desk
records the payment on the visit, and finance keeps the ledger, the receipts and the
refunds.

**Report files download.** `api/proxy` passes a non-JSON answer through with its own
content type and file name, so `reports/{report}/export` arrives as the CSV or PDF the
server built from the same report the screen reads. The reports screen has both buttons.

**Booking belongs to a capability.** `booking` joins the capability set (migration
`2026_12_21_000066`), granted per member by the centre's manager. It is not a role and not
a job title: the desk and the phone line share the role `booking_employee`, and the
supervisor's "everything by role" is exactly what this rule must not inherit.
`AppointmentController::actorRole` requires the grant on the slot's branch, and a refusal
is `403 booking_capability_required`. The phone line books from `/app/book`: patient,
branch, speciality, doctor, service, slot. The nav entry and the screen follow the grant.

**A doctor carries their own facts.** `providers/{provider}/catalogue` now answers each
doctor's speciality (the centre's speciality, with the profile's own text as the fallback),
licence number, licence authority, verification state and picture, instead of
`specialty: null`.

**The platform console reads its own data.** `GET platform/audit-log` reads
`provider_audit_log` across every centre, with the centre's name on each row and filters
for centre, action, entity type, actor and date. `GET platform/settings` answers every
launch gate with its state and the reason it is closed, and says `editable: false` with the
reason: a gate opens in the deployment's configuration once the decision it waits for is
recorded, not from a screen. The console's two screens read both instead of stating a gap.

The capability middleware now takes a comma-separated list (`operations,booking`), so the
patient list - the booking screen's first step - is one route the desk and the phone line
both reach.

## What the API does not offer yet

Each gap is named on the screen that would use it, and none is filled with invented data.

1. **A visit's state history.** The API writes it on every transition and does not expose
   it, so the appointment drawer has no timeline rather than an invented one.
2. **A patient's balance and clinical record.** `providers/{provider}/patients` returns who
   the patient is and how many visits they had, and nothing more.
3. **Records across visits.** The clinical note is read per appointment; a list of a day's
   or a patient's records in one call does not exist.
4. **Presence.** There is no "who is online" signal, so the home screen's team-presence
   strip was removed rather than simulated.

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

### The wizard doors are closed before the page is drawn

Hiding a finished wizard in the browser is not a rule: a bookmark, a reload or a link still
opens it. Both first-run screens are therefore guarded in `ui/src/proxy.ts`, which runs on
the server before the page is sent. It asks the API the same questions the screens ask and
redirects instead of drawing a step that has nothing left to do:

| Request | Deployment | Account | Answer |
| --- | --- | --- | --- |
| `/setup` | no account exists | anyone | the setup screen |
| `/setup` | set up | signed out | `302` to `/` |
| `/setup` | set up | signed in, works in a centre | `302` to `/app` |
| `/setup` | set up | signed in, no centre | `302` to `/start` |
| `/setup` | set up | signed in, platform grant, no centre | `302` to `/platform` |
| `/start` | any | signed out | `302` to `/` |
| `/start` | any | works in a centre | `302` to `/app` |
| `/start` | any | signed in, no centre | the centre form |

The rule is written once, in `ui/src/lib/first-run.js`, and the screens and the guard read
the same function. The deployment's state is the database's (`users` rows), never local
storage: the last step writes the provider, the membership and the supervisor grant in one
transaction (`ProviderOnboarding`), and a failed write leaves nothing behind. `npm test`
covers the decision table above. The API's own door stays shut whatever the browser does:
`POST setup/admin` answers `403 setup_complete` from the moment an account exists.

## Controls removed, not left dead

The z.ai sign-in screen carried a "forgot your password" link and a "remember me on this
device" checkbox. Nothing behind them existed in the old app either (there is no password
reset endpoint, and the cookie's life is fixed at eight hours), so they are gone rather
than left promising something that does not happen.

## The confirmation call (call centre)

**Done and real**

- The visit carries a confirmation state of its own: `booked`, `confirmed`,
  `not_confirmed`, `cancelled` (`confirmation_state`, `confirmation_updated_at`,
  `confirmation_updated_by_user_id`, migration `2026_12_21_000067`). It is not the visit's
  lifecycle: the visit is still a booking, and the state only records the call.
- `POST providers/{provider}/appointments/{appointment}/confirm-booking` and
  `/not-confirmed`, both gated on the `booking` grant on the visit's own branch, both
  writing an audit line (`appointment.confirmation.confirmed|not_confirmed`). Cancel sets
  `cancelled` and frees the slot; confirm and not-confirmed leave it closed.
- The decision is a compare-and-set on the state it read: a second decision on the same
  visit writes nothing and answers `409 confirmation_already_decided`, so two employees
  cannot both win. Two tests hold it.
- `GET providers/{provider}/appointments?confirmation_state=` reads the day by state, and
  `/app/calls` is the call-centre screen with the three buttons; the desk shows each row's
  confirmation state. Nav and screens follow the capability, not the role.
- Member creation offers a preset (reception -> operations + finance, call centre ->
  booking) in the form only. Nothing is gated on it.
- Every recorded action has a label on the screen; an action a newer build records falls
  back to a neutral sentence instead of printing its key. The launch gates carry Arabic
  names and closure reasons (`lang/ar/gates.php`), and a closed gate refuses in the
  account's language.

**The call lists are private to the employee**

- Each call carries an owner (`confirmation_owner_user_id`, migration
  `2026_12_21_000068`). `POST providers/{provider}/appointments/{appointment}/claim` takes
  the call with an explicit استلام, a compare-and-set on "unclaimed": the second employee
  to press it is refused with `409 claim_taken`.
- `/app/calls` shows **لم يتم استلامها** (the shared pool) and **قائمتي** (mine); a row a
  colleague claimed is in neither list. The three decision buttons answer only the
  employee's own calls (`409 claim_required` when unclaimed, `403 not_your_call` when a
  colleague holds it), and a booking is decided once (`409 confirmation_already_decided`).
- A cancellation releases the claim with the state.
- The screen is three tabs - **طلبات الحجز** (the shared queue), **كل الطلبات** (every
  booking this employee may see, with its state) and **قائمتي** (his claims) - and a link
  can open one (`/app/calls?tab=mine`). Whether reception reads these tabs, and whether it
  may claim and decide, is one switch in `ui/src/lib/permissions.ts`
  (`CALL_VIEW_CAPABILITIES`, `CALL_CLAIM_CAPABILITIES`); the API still requires the
  `booking` grant for the claim and the decisions.
- The counters on the call screen are built from what the employee can see - the shared
  pool and his own calls - so a row a colleague claimed is not counted in his totals.
- A visit the ledger holds no obligation for shows no amount on either screen that lists
  visits: the call list and the desk row say "بلا استحقاق" instead of printing a price.
  Zero owed is read with the obligation beside it, because zero means paid, voided or
  never billed, and only the obligation tells those apart.

**What is still not built**

- There is no way to hand a claim back without cancelling the visit: release-on-demand is
  not built, because the product has not said who may take a call off a colleague.
- The supervisor's own call-centre view (every list, to balance the load) is not built;
  the supervisor sees the day list the desk sees, not each employee's list.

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

## The institution is the centre, and the money is the centre's

- **The platform's name is gone from inside a centre.** The sidebar, the mobile header
  and the tab title drew «ClinicFlow / إدارة العيادات» in every workspace. They draw the
  centre's own record now: its name (`name_ar`, else `display_name`), its logo when it has
  one, and its initial when it does not. `GET providers/{provider}` answers `name_ar`,
  `name_en`, `brand_color`, `has_logo`, `logo_url` and `currency`; the interface had none
  of them before.
- **The centre's colour drives the interface.** The colour collected at `/start` was
  stored in `providers.brand_color` and never read back. The shell writes it into
  `--brand`, `--brand-dark` and `--brand-soft`, and `.btn-primary` takes its fill from
  `--brand` instead of a fixed teal.
- **The currency is the centre's own.** `money()` printed a hardcoded «ج.م» for every
  amount that arrived without a currency, and the dashboard chart's tooltip and subtitle
  named the Egyptian pound in words. The symbol table now lives in `ui/src/lib/currency.js`
  alone, fed by the code the API sent with the amount or by the centre's
  `providers.default_currency`; a code with no known symbol prints the code itself rather
  than another country's glyph. The weekly revenue line also no longer adds rows of
  different currencies together: it draws one currency and names it.
- **Today is today.** `TODAY` (a fixed `2026-12-21`) and `TODAY_LABEL` are gone;
  `todayLabel()` reads the clock in the centre's timezone. `relativeDay()` no longer says
  «ديسمبر» for every date.

**Removed with the demo dataset** (`ui/src/lib/data.ts`, 1208 lines, deleted):

- Six sample people behind the role catalogue - a manager, a doctor, two desk employees,
  an accountant and a platform admin, each with a name, phone, email, initials and colour.
  A role now carries what it may do and nothing about who holds it (`ui/src/lib/roles.ts`);
  the person on the screen is the account the API answered for.
- The whole sample centre: 18 appointments, the patient list, the service catalogue with
  prices, the branches, the doctors, the medical records, the payments and receipts, the
  notifications and the audit trail. Every screen reads the API; where the API has nothing,
  the screen shows an empty state.
- The sample notifications' bodies, which named amounts and receipt numbers.

**Guards, so it cannot come back**

- `tests/Feature/UiScreensCarryNoDemoDataTest.php` fails the Laravel suite if the sample
  dataset file returns, if a sample person's name or the fixed date appears anywhere in
  `ui/src`, if «ClinicFlow» appears outside the three door files, or if a currency glyph is
  written anywhere but `ui/src/lib/currency.js`.
- `ui/tests/*.test.mjs` (`npm test` in `ui/`, `node --test`) holds the same rule from the
  interface side, and formats money for a non-EGP centre: SAR, AED and USD each print their
  own symbol, an unknown code prints its code, and the centre's setting is what an amount
  without a code is said in.

## Doctors and the team

- **Adding a member** (`/app/team`): name, email, phone, temporary password, post and the
  grants the post carries, branch, then the grants stay editable one by one; suspend and
  activate. Writes go to `POST/PATCH providers/{provider}/members` and the suspend/activate
  pair, so the server still decides who may hold what.
- **Adding a doctor** (`/app/doctors`): the same members route with `role=doctor` and
  `preset=doctor`, plus the syndicate number and speciality. The syndicate number is
  required on this screen because `recordDoctor()` only creates the `doctor_profiles` row
  when a licence number arrives - without it the person is a member with no doctor profile
  and never appears in the doctors list.
- **A doctor's week** (`/app/doctors` → «أسبوعه»): read and written through
  `GET/PUT providers/{provider}/doctors/{doctor}/availability`, per branch - the days, the
  window on each, the break, and the consultation length. This is the same week the app
  generates bookable slots from, so the screen says so.
- **What the API cannot answer here**: a doctor's daily appointment cap
  (`doctor_profiles.daily_limit`) is read by the booking engine and written only by the
  doctor's own `PATCH me/doctor`; a supervisor has no route to set it for a doctor, so this
  screen does not draw a field for it. A week can only be saved for a branch where the
  doctor already has an active offering; the screen says that instead of offering a save
  the API would refuse.

## The button audit

Every control on the staff screens was checked against the route that answers it. Nothing
here is a placeholder: a control either writes through the API, reads through it, or moves
the person to a screen that does. Where the API has no route, the control is gone and the
gap is written below.

| Screen | Control | What it does |
| --- | --- | --- |
| `/app` | حضور / بدء / إتمام on a visit row | `POST providers/{p}/appointments/{a}/{action}` (`check-in`, `start`, `complete`) |
| `/app` | تحصيل دفعة | opens the payment dialog on the visit's own obligation |
| `/app` | إجراءات سريعة | moves to the screen the action names; تحصيل opens the first visit that owes money |
| `/app` | إعادة المحاولة | refetches the visits |
| `/app/desk` | طباعة | the browser's print, on the desk sheet |
| `/app/desk` | حضور / بدء / إتمام / تحصيل | the same transitions and payment dialog |
| `/app/appointments` | تصدير | builds a CSV of the filtered rows in the browser |
| `/app/appointments` | عرض, then حضور / بدء / إتمام / لم يحضر | the transitions route, with the no-show reason |
| `/app/book` | اختيار المريض والخدمة والطبيب والفرع والوقت, ثم تأكيد الحجز | `POST appointments` on the chosen slot |
| `/app/calls` | استلام | `POST .../appointments/{a}/claim` |
| `/app/calls` | تأكيد / لم يتأكد / إلغاء | the confirmation decision route |
| `/app/doctors` | أضف طبيبًا | `POST providers/{p}/members` with `role=doctor` |
| `/app/doctors` | أسبوعه → احفظ الأسبوع | `PUT providers/{p}/doctors/{d}/availability` |
| `/app/team` | أضف عضوًا | `POST providers/{p}/members` |
| `/app/team` | الصلاحيات → احفظ | `PATCH providers/{p}/members/{m}` |
| `/app/team` | إيقاف / تفعيل | `POST .../members/{m}/suspend` and `/activate` |
| `/app/finance` | تسجيل دفعة | `POST providers/{p}/obligations/{o}/payments` (or `/refunds`) |
| `/app/services` | تعديل السعر | `PATCH providers/{p}/offerings/{o}` - price, visit length, booking mode, collection policy |
| `/app/schedule` | اسم الطبيب | switches the week drawn |
| `/app/schedule` | عدّل الأسبوع من شاشة الأطباء | moves to the screen that writes it |
| `/app/reports` | المدى | refetches the three reports |
| `/app/reports` | تصدير CSV / PDF | `GET providers/{p}/reports/{report}/export?format=…` |
| `/app/patients` | تصدير | builds a CSV of the list |
| `/app/records` | صف الزيارة | opens that visit's record |
| `/app/notifications` | تعليم الكل مقروء | `POST me/notifications/read-all` |
| `/app/notifications` | تعليم مقروء | `POST me/notifications/{id}/read` |
| `/app/notifications` | مفتاح التفضيل | `PATCH auth/me/notifications/preferences` |
| `/app/account` | حفظ الاسم | `PATCH auth/me` |
| `/app/account` | تغيير كلمة المرور | `POST auth/password` |
| `/app/account` | الصورة | `POST auth/me/photo` |
| `/app/settings` | حفظ | `PATCH providers/{p}` |
| `/platform` | تغيير حالة مزوّد | `POST providers/{p}/status` |

**What the audit found and changed**

- A dead branch in the dashboard's quick actions answered a `book` key that no quick action
  ever produces, with a toast saying the API has no staff booking route. The route exists
  (`POST appointments`) and `/app/book` drives it, so the branch is gone.
- The services screen labelled a booking mode `instant` as «موعد محدد» and a collection
  policy `online_required` as «الدفع عند الحجز», neither of which is what the API means.
  The labels now say what the API says, and the price is editable where the API keeps it.
- The finance screen still described itself as not driving the payments flow; it does.
  Its per-currency rows printed the centre's active currency instead of the row's own.
- The schedule screen said the week is edited "from the app"; the doctors screen edits it.
  It links there now.

**Gaps the audit leaves, with no control drawn for them**

- The centre's logo has a route (`POST providers/{p}/logo`) and no upload control on the
  web yet. Its name, Arabic and English, and its colour are written from the settings
  screen now.
- `/app/settings` had never rendered against the real API: it read `providers/{p}`'s
  `branches` field as a list, and the API answers a count there. The screen crashed on
  load. It reads the branches from `providers/{p}/branches` now.
- A doctor's daily appointment cap is written only by the doctor (`PATCH me/doctor`).
- A member's password can be reset by the API (`POST .../members/{m}/reset-password`) and
  no screen offers it; the temporary password is only set when the member is added.

## The centre's mark

- The tile beside the centre's name took the first character on its own, and one Arabic
  letter alone loses the shape it has inside a word: «إ» read as punctuation. The mark is
  the first two letters now, in their joined form - «إت» for إتقان, «آف» for آفاق, «It» for
  a centre named in English - and a name with no letters at all falls back to the building
  icon rather than a broken glyph.
- A centre that has uploaded a logo wears the logo, in the sidebar, the mobile header and
  the tab icon. The API serves the logo on its own origin and the browser talks to this
  app's origin, so the bytes come through the proxy that carries the session; a logo that
  will not load falls back to the letters instead of a broken image.

## The centre's second colour, its own door, and its printed head

- **A second colour from the first.** `ui/src/lib/palette.ts` rotates the centre's colour
  165° round the wheel and pushes the result until it stands away from both the page and
  the centre's own colour (3:1 against the page, 1.6:1 against the base), then exposes it
  as `--color-secondary` with a soft tint and a readable on-colour. It is a token, not a
  value in a screen: the appointment sparkline and the `.chip-secondary` class read it.
- **The centre's own sign-in page: `/c/{code}`.** `providers.public_code` is a short code
  (migration `2026_12_21_000069`, backfilled from the id for existing centres), and
  `GET /api/v1/centres/{code}` answers the centre's face - name, colour, logo, status - to
  somebody who is not signed in, with nothing about its patients, staff or money. The page
  draws that face and posts to the same session route the deployment's door uses, so
  onboarding, setup and the workspace behave identically. An id still resolves, so links
  built before codes existed keep working.
- **The printed sheet carries the centre.** The desk's print view opens with the centre's
  logo, its name, the day and the branch, drawn only on paper.
- **The sidebar** is one shape: no header block (the centre's name is in the top bar), a
  flat list with the icon on the reading side, faint group headings, and the active item on
  a lighter panel of the centre's colour. The centre's mark lives in the tab icon and the
  mobile top bar, not in the panel.

**Still open**

- The mobile drawer lists the items without the group headings the desktop panel shows.
- The logo on the deployment's own sign-in page (`/`) still comes from the deployment, not
  from a centre: a centre's door is `/c/{code}`.
