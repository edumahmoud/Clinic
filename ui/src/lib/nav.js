/**
 * Which screens an account may open, and which it sees in the sidebar.
 *
 * The same rules the screens ask about, kept in plain JavaScript so a test can hold them
 * to account: a manager can add an employee and give them a job, and the sidebar has to
 * offer them the section that manages the rest of the team.
 */

export const NAV_ITEMS = [
  { key: "dashboard", label: "الرئيسية", href: "/app", group: "main" },
  // «الحجز والمواعيد» is one section with three jobs: take a booking, make the calls the
  // bookings still owe, and read the diary they produced.
  { key: "book", label: "حجز موعد", href: "/app/book", group: "booking" },
  { key: "calls", label: "تأكيد الحجز", href: "/app/calls", group: "booking" },
  { key: "appointments", label: "المواعيد المؤكدة", href: "/app/appointments", group: "booking" },
  // The patients in the clinic now, on their own entry: a visit is started from here,
  // so it is the doctor's second screen rather than a row inside the day list.
  { key: "waiting", label: "في الانتظار", href: "/app/appointments/waiting", group: "booking" },
  { key: "archive", label: "أرشيف المواعيد", href: "/app/archive", group: "booking" },
  { key: "desk", label: "مكتب الاستقبال", href: "/app/desk", group: "main" },
  { key: "patients", label: "المرضى", href: "/app/patients", group: "main" },
  { key: "records", label: "السجلات الطبية", href: "/app/records", group: "clinical" },
  { key: "doctors", label: "الأطباء", href: "/app/doctors", group: "clinical" },
  { key: "schedule", label: "الجدول الأسبوعي", href: "/app/schedule", group: "clinical" },
  { key: "services", label: "الخدمات والأسعار", href: "/app/services", group: "clinical" },
  { key: "specialties", label: "التخصصات", href: "/app/specialties", group: "clinical" },
  { key: "branches", label: "الفروع", href: "/app/branches", group: "clinical" },
  { key: "finance", label: "المالية والتحصيل", href: "/app/finance", group: "admin" },
  { key: "reports", label: "التقارير", href: "/app/reports", group: "admin" },
  // Who changed what. The API keeps the log for the supervisor alone, so the rail
  // offers it to the same person and to nobody the API would refuse.
  { key: "audit", label: "سجل النشاط", href: "/app/audit", group: "admin" },
  { key: "team", label: "الموظفين", href: "/app/team", group: "admin" },
  { key: "messages", label: "رسالة للمرضى", href: "/app/messages", group: "admin" },
  { key: "settings", label: "إعدادات المركز", href: "/app/settings", group: "admin" },
  { key: "notifications", label: "الإشعارات", href: "/app/notifications", group: "personal" },
  { key: "account", label: "حسابي", href: "/app/account", group: "personal" },
];

/**
 * What a sidebar entry is called for the person reading it.
 *
 * The calls screen is one screen with two jobs: the phone line works it, and the desk
 * reads what the calls decided. One name for both told the desk it had calls to make.
 */
export function navLabel(item, profile) {
  if (item.key !== "calls") return item.label;

  const works = profile?.capabilities?.includes("calls") === true;

  return "تأكيد الحجز";
}

/**
 * Who works the call centre's screen, and who may act on a call.
 *
 * `calls` is the grant, on its own. Booking means "can book an appointment" and both desks
 * hold it, so it cannot say who works the phones; and gating the queue on the absence of
 * `operations` made the screen something a member lost by being given more. A member who
 * holds `calls` works the queue; a member who does not, does not.
 */
export const CALL_VIEW_CAPABILITIES = ["calls"];
export const CALL_CLAIM_CAPABILITIES = ["calls"];

/**
 * Whether this member works the queue rather than reading it.
 *
 * The `calls` grant says it for an employee, and the supervisor works it by role - the
 * same way the API's capability gate answers: `EnsureProviderCapability` asks the
 * `provider_capability` Gate, and that gate lets `provider_supervisor` through every
 * grant (AppServiceProvider). Reading the grant list alone here put the centre's owner on
 * the desk's timetable instead of the phone line's list: a follow-up was counted in the
 * header and then never drawn, with no way to take the call.
 */
export function worksCalls(profile) {
  if (profile?.roles?.includes("provider_supervisor") === true) return true;

  return profile?.capabilities?.includes("calls") === true;
}

export function canCapability(profile, capability) {
  if (profile.roles.includes("provider_supervisor")) return true;
  return profile.capabilities.includes(capability);
}

/**
 * Whether this member may take a payment.
 *
 * Taking money is the `collection` grant's, and `finance` is accepted beside it - the
 * same two names the API's pay route answers to ("the same act under the two names the
 * grants already use"). A refund and the price itself are `finance`'s alone, and ask
 * `canCapability` for it directly.
 */
export function canTakePayment(profile) {
  if (profile.readOnly) return false;

  return canCapability(profile, "finance") || canCapability(profile, "collection");
}

export function canScreen(profile, screen) {
  if (profile.patient) return false;

  const supervisor = profile.roles.includes("provider_supervisor");
  const has = (one) => canCapability(profile, one);

  switch (screen) {
    // The dashboard is the day at a glance: visits, money, notices. The desks do not
    // work from it - the phone line works the calls page and the door works the desk -
    // so neither is offered the entry, and the root sends each to its own screen rather
    // than to an empty shell. The clinical, money and staff roles keep it.
    case "dashboard":
      return supervisor || has("clinical") || has("finance") || has("reports") || has("staff");
    case "notifications":
    case "account":
      return true;
    // Booking: books, reads the day, works the calls, finds a patient.
    case "book":
      return supervisor || has("booking");
    case "calls":
      // The queue is its own grant: the door books too, and a screen must never depend on
      // what a member does not hold.
      return supervisor || has("calls");
    // The archive of visits that are over: the manager's, and the phone line's - the two
    // the owner named. It is a record, not a list to work from.
    case "archive":
      return supervisor || has("calls");
    // Operations: the door - arrivals, no-shows, the walk-in patient.
    case "desk":
      return supervisor || has("operations");
    // The day list and the patients in it: booking works it, operations opens it, and
    // clinical is one of the three grants the API names for the patient list.
    case "appointments":
      return supervisor || has("booking") || has("operations") || has("clinical");
    // The patients section is the directory, and the directory is not the desk's: it
    // reaches one number at a time, and the API refuses it the list. The desk asked for
    // the section to be gone rather than to be refused, so it is not offered at all -
    // the patient file itself still opens from the visit that names the person.
    case "patients":
      if (profile.post === "reception") return false;

      return supervisor || has("booking") || has("operations") || has("clinical");
    // Who is in the clinic now, and the start of their visit: the clinical grant, and
    // the owner. Narrower than the day list on purpose - the desk reads the day, it does
    // not start a visit - and the API narrows it again to the doctor's own visits.
    // The clinical note itself is decided per visit by the API, never by this id; the
    // section is offered to the grant that names the medical file and shows only what
    // the API hands back.
    // The composed message is the manager's alone: an offer written by the centre is
    // the manager's word, and the API refuses everyone else on the same rule.
    case "messages":
      return supervisor;
    case "waiting":
    case "records":
      return supervisor || has("clinical");
    // The catalogue and the doctor's week are the `staff` surface, all of it.
    case "doctors":
    case "schedule":
    case "services":
    case "specialties":
    case "branches":
      return supervisor || has("staff");
    // Money is the `finance` grant; `collection` alone reaches nothing but the collect
    // action on a visit row, so it gets no rail entry of its own.
    case "finance":
      return supervisor || has("finance");
    case "reports":
      return supervisor || has("reports");
    // The activity log is the supervisor's own, exactly as the API's `provider.audit`
    // gate answers: no capability opens it, and a member who cannot read it is not
    // offered an entry that would refuse them.
    case "audit":
      return supervisor;
    case "team":
      return supervisor || has("staff");
    // The centre's own settings are the owner's alone: no capability opens them.
    case "settings":
      return supervisor;
    default:
      return false;
  }
}

/**
 * Where an account lands: the screen it actually works from.
 *
 * A role that cannot open the dashboard is not sent there to be refused; the root takes
 * it to its own front door. The booking-only phone line lands on the calls it is about
 * to make.
 */
export function homeFor(profile) {
  if (canScreen(profile, "dashboard")) return "/app";
  // A desk's front door is the screen it stands at. When a member holds both the phones
  // and the door, the phones are the narrower grant and the one their post was hired for,
  // so they land there and the desk is one press away.
  if (canScreen(profile, "calls")) return "/app/calls";
  if (canScreen(profile, "desk")) return "/app/desk";
  // A member hired for the phones alone still has a front door. Without one they were
  // sent to the dashboard and refused there, which reads as "you may open nothing" to
  // someone whose sidebar is full of the screens they may open.
  if (canScreen(profile, "book")) return "/app/book";
  if (canScreen(profile, "appointments")) return "/app/appointments";

  // No front door: the grants open no screen this member could call their own. That is a
  // broken grant set, and saying so is better than sending them somewhere they cannot go.
  return null;
}

export function landingFor(profile) {
  return homeFor(profile) ?? "/app";
}

/**
 * The sidebar an account sees: the same rules the screens ask about, with the screen the
 * role lands on at the top. The first entry is the one the person works from, so the rail
 * reads as their day and not as a list they have to search.
 */
export function visibleNav(profile) {
  const items = NAV_ITEMS.filter((item) => canScreen(profile, item.key));
  const home = landingFor(profile);
  const at = items.findIndex((item) => item.href === home);

  return at <= 0 ? items : [items[at], ...items.slice(0, at), ...items.slice(at + 1)];
}
