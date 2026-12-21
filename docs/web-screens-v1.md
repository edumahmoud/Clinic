# The web screens, as they are wired today

One Laravel application serves the API and the web. The web is Livewire, and every
screen below is a full-page component reached by a GET on this host. The API stays the
app's door; these are the browser's.

| Screen | Route | URL | Who may open it |
| --- | --- | --- | --- |
| Sign in (staff) | `login` | `/login` | anyone, signed out |
| Sign in (patient) | `patient.login` | `/patient/login` | anyone, signed out |
| Workspace home | `app.home` | `/app` | any signed-in member |
| Replace a temporary password | `password.change` | `/password/change` | any signed-in account that still owes it |
| Reception desk | `desk` | `/app/desk/{provider}/{branch?}` | `operations` capability, checked inside the component |
| The clinic's own details | `settings` | `/app/settings` | `provider_staff` gate |
| The clinic's branches | `branches` | `/app/branches` | `provider_staff` gate |
| The people who work there | `team` | `/app/team` | `provider_staff` gate |
| Its specialties | `specialties` | `/app/specialties` | `provider_staff` gate |
| Its services | `services` | `/app/services` | `provider_staff` gate |
| Its reminders | `settings.notifications` | `/app/settings/notifications` | `provider_staff` gate |
| The account's own settings | `account` | `/app/account` | the account itself |
| Money | `finance` | `/app/finance/{provider}/{branch?}` | `provider_reports` gate |
| Doctor's own list | `doctor.panel` | `/app/doctor/{provider}` | the caller's own doctor profile |
| One visit's note | `doctor.record` | `/app/doctor/{provider}/appointments/{appointment}/record` | the appointment's own doctor |
| One offering's week | `schedule` | `/app/schedule/{provider}/{offering}` | schedule editing on that offering |
| Booking a visit | `book` | `/book/{provider}` | any signed-in patient |
| The patient's visits | `patient.appointments` | `/patient/appointments` | the patient on the record |
| The patient's own booking | `patient.book` | `/patient/book` | the patient on the record |

`/` redirects to `/app` when signed in and to `/login` when not. `/health` answers
without a session.

Every screen in the table after the two sign-in pages is behind `auth`, `account.active`
and `password.fresh`: an account whose password was chosen by an administrator is held
on `/password/change` until it replaces it.
