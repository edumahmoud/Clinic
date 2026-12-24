/**
 * Which screens an account may open, and which it sees in the sidebar.
 *
 * The same rules the screens ask about, kept in plain JavaScript so a test can hold them
 * to account: a manager can add an employee and give them a job, and the sidebar has to
 * offer them the section that manages the rest of the team.
 */

export const NAV_ITEMS = [
  { key: "dashboard", label: "الرئيسية", href: "/app", group: "main" },
  { key: "book", label: "حجز موعد", href: "/app/book", group: "main" },
  { key: "calls", label: "مكالمات اليوم", href: "/app/calls", group: "main" },
  { key: "desk", label: "مكتب الاستقبال", href: "/app/desk", group: "main" },
  { key: "appointments", label: "المواعيد", href: "/app/appointments", group: "main" },
  { key: "patients", label: "المرضى", href: "/app/patients", group: "main" },
  { key: "records", label: "السجلات الطبية", href: "/app/records", group: "clinical" },
  { key: "doctors", label: "الأطباء", href: "/app/doctors", group: "clinical" },
  { key: "schedule", label: "الجدول الأسبوعي", href: "/app/schedule", group: "clinical" },
  { key: "services", label: "الخدمات والأسعار", href: "/app/services", group: "clinical" },
  { key: "specialties", label: "التخصصات", href: "/app/specialties", group: "clinical" },
  { key: "branches", label: "الفروع", href: "/app/branches", group: "clinical" },
  { key: "finance", label: "المالية والتحصيل", href: "/app/finance", group: "admin" },
  { key: "reports", label: "التقارير", href: "/app/reports", group: "admin" },
  { key: "team", label: "الموظفين", href: "/app/team", group: "admin" },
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

  const works = profile?.capabilities?.includes("booking") === true;

  return works ? "مكالمات الكول سنتر" : "الزيارات المؤكدة";
}

/**
 * Who works the call centre's screen, and who may act on a call.
 *
 * The screen is read by the call centre and by reception, and worked by the call centre
 * alone: `operations` opens the screen on reception's one list (today's confirmed and
 * unconfirmed visits, read-only), and `booking` is what shows the three tabs and allows a
 * claim and a decision. Adding `operations` to CALL_CLAIM_CAPABILITIES would let the desk
 * act as well; nothing else on the screen names a capability.
 */
export const CALL_VIEW_CAPABILITIES = ["booking", "operations"];
export const CALL_CLAIM_CAPABILITIES = ["booking"];

export function canCapability(profile, capability) {
  if (profile.roles.includes("provider_supervisor")) return true;
  return profile.capabilities.includes(capability);
}

export function canScreen(profile, screen) {
  if (profile.patient || profile.platform) return false;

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
      // Worked by the phone line and by it alone. The door also books, so the grant that
      // tells the two desks apart is `operations`: a member who takes arrivals works the
      // desk screen and does not read the calls queue.
      return supervisor || (has("booking") && !has("operations"));
    // Operations: the door - arrivals, no-shows, the walk-in patient.
    case "desk":
      return supervisor || has("operations");
    // The day list and the patients in it: booking works it, operations opens it, and
    // clinical is one of the three grants the API names for the patient list.
    case "appointments":
    case "patients":
      return supervisor || has("booking") || has("operations") || has("clinical");
    // The clinical note itself is decided per visit by the API, never by this id; the
    // section is offered to the grant that names the medical file and shows only what
    // the API hands back.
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
export function landingFor(profile) {
  if (canScreen(profile, "dashboard")) return "/app";
  // A desk's front door is the screen it stands at: the door works the desk, the phone
  // line works the calls.
  return canScreen(profile, "desk") ? "/app/desk" : "/app/calls";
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
