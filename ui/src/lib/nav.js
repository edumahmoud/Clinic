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
    case "dashboard":
    case "notifications":
    case "account":
      return true;
    // Booking: books, reads the day, works the calls, finds a patient.
    case "book":
      return supervisor || has("booking");
    case "calls":
      // Worked by the phone line; the desk reads its day on its own screen.
      return supervisor || has("booking");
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

/** The sidebar an account sees: the same rules the screens ask about. */
export function visibleNav(profile) {
  return NAV_ITEMS.filter((item) => canScreen(profile, item.key));
}
