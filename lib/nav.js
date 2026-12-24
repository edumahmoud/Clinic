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
  { key: "records", label: "ملاحظات الزيارات", href: "/app/records", group: "clinical" },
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
 * The one place a screen is named.
 *
 * The sidebar reads its labels from here, and so does the h1 of the screen itself: a
 * screen cannot be called one thing in the nav and another in its own title, which is
 * how «السجلات الطبية» opened a screen headed «ملاحظات اليوم». Where a name really does
 * depend on who is reading it, it depends on it here, once - never in roles.ts, which
 * answers what a role may do, not what a screen is called.
 */
export const SCREEN_NAMES = Object.fromEntries(NAV_ITEMS.map((item) => [item.key, item.label]));

/** A screen's own name, for the h1 that prints it. */
export function screenName(key, profile) {
  const item = NAV_ITEMS.find((one) => one.key === key);

  if (item === undefined) return "";
  return navLabel(item, profile);
}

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

  switch (screen) {
    case "dashboard":
    case "notifications":
    case "account":
      return true;
    // Booking for a patient is the one grant that is not a role: the desk's role and
    // the phone line's role are the same role, so the screen follows the capability.
    case "book":
      return supervisor || canCapability(profile, "booking");
    case "calls":
      return supervisor || CALL_VIEW_CAPABILITIES.some((one) => profile.capabilities.includes(one));
    case "desk":
      return supervisor || canCapability(profile, "operations");
    case "appointments":
      return supervisor || canCapability(profile, "operations") || canCapability(profile, "clinical");
    case "patients":
      return supervisor || canCapability(profile, "operations") || canCapability(profile, "clinical");
    case "records":
      return supervisor || canCapability(profile, "clinical");
    case "doctors":
      return supervisor || canCapability(profile, "clinical") || canCapability(profile, "operations");
    case "schedule":
      return supervisor || canCapability(profile, "clinical") || canCapability(profile, "operations");
    case "specialties":
      // The list the doctor form reads: the same people who may write the catalogue
      // maintain it, because a doctor cannot be filed under a name nobody keeps.
      return supervisor || canCapability(profile, "staff") || canCapability(profile, "clinical");
    case "services":
      return (
        supervisor ||
        canCapability(profile, "staff") ||
        canCapability(profile, "clinical") ||
        canCapability(profile, "operations")
      );
    case "finance":
    case "reports":
      return (
        supervisor ||
        profile.roles.includes("accountant") ||
        canCapability(profile, "reports") ||
        canCapability(profile, "finance")
      );
    case "team":
      return supervisor || canCapability(profile, "staff");
    case "settings":
      return supervisor || canCapability(profile, "staff");
    // The places the centre books into: the people who may write the catalogue keep them.
    case "branches":
      return supervisor || canCapability(profile, "staff");
    default:
      return false;
  }
}


/** The sidebar an account sees: the same rules the screens ask about. */
export function visibleNav(profile) {
  return NAV_ITEMS.filter((item) => canScreen(profile, item.key));
}
