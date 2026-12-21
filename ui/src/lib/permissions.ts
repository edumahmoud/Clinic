import type { Capability, RoleId, RoleProfile } from "./types";
import { roles } from "./data";

export const ROLE_LABEL: Record<RoleId, string> = {
  provider_supervisor: "مدير المركز",
  doctor: "طبيب",
  booking_employee: "موظف استقبال",
  accountant: "محاسب",
  platform_admin: "مشرف المنصة",
  patient: "مريض",
};

export const CAPABILITY_LABEL: Record<Capability, string> = {
  finance: "المالية",
  collection: "التحصيل",
  clinical: "السجلات الطبية",
  staff: "إدارة الفريق",
  reports: "التقارير",
  operations: "العمليات اليومية",
  booking: "الحجز",
};

export const CAPABILITY_DESC: Record<Capability, string> = {
  finance: "عرض دفتر الحسابات والمبالغ المستحقة",
  collection: "تحصيل المدفوعات وإصدار الإيصالات",
  clinical: "قراءة وكتابة السجلات الطبية",
  staff: "إضافة الأعضاء وتعديل الصلاحيات",
  reports: "عرض تقارير المركز",
  operations: "إدارة المواعيد وتسجيل الحضور",
  booking: "إنشاء حجز لمريض — للكول سنتر وحده",
};

export type ScreenKey =
  | "dashboard"
  | "book"
  | "calls"
  | "desk"
  | "appointments"
  | "patients"
  | "records"
  | "doctors"
  | "schedule"
  | "services"
  | "finance"
  | "reports"
  | "team"
  | "settings"
  | "notifications"
  | "account";

export interface NavItem {
  key: ScreenKey;
  label: string;
  href: string;
  group: "main" | "clinical" | "admin" | "personal";
}

export const NAV_ITEMS: NavItem[] = [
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
  { key: "finance", label: "المالية والتحصيل", href: "/app/finance", group: "admin" },
  { key: "reports", label: "التقارير", href: "/app/reports", group: "admin" },
  { key: "team", label: "فريق العمل", href: "/app/team", group: "admin" },
  { key: "settings", label: "إعدادات المركز", href: "/app/settings", group: "admin" },
  { key: "notifications", label: "الإشعارات", href: "/app/notifications", group: "personal" },
  { key: "account", label: "حسابي", href: "/app/account", group: "personal" },
];

export function profileFor(role: RoleId): RoleProfile {
  return roles[role];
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
export const CALL_VIEW_CAPABILITIES: Capability[] = ["booking", "operations"];
export const CALL_CLAIM_CAPABILITIES: Capability[] = ["booking"];

export function canCapability(profile: RoleProfile, capability: Capability): boolean {
  if (profile.roles.includes("provider_supervisor")) return true;
  return profile.capabilities.includes(capability);
}

export function canScreen(profile: RoleProfile, screen: ScreenKey): boolean {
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
      return profile.capabilities.includes("booking");
    case "calls":
      return CALL_VIEW_CAPABILITIES.some((one) => profile.capabilities.includes(one));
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
    default:
      return false;
  }
}

export function isReadOnlyScreen(profile: RoleProfile, screen: ScreenKey): boolean {
  if (profile.roles.includes("provider_supervisor")) return false;
  if (profile.roles.includes("accountant")) return screen === "finance" || screen === "reports";
  if (profile.roles.includes("doctor")) return screen === "services";
  if (profile.roles.includes("booking_employee")) {
    return screen === "services" || screen === "doctors" || screen === "schedule";
  }
  return false;
}

export function visibleNav(profile: RoleProfile): NavItem[] {
  return NAV_ITEMS.filter((item) => canScreen(profile, item.key));
}

export function canTransition(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "operations");
}

export function canCollect(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "collection");
}

export function canWriteClinical(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "clinical");
}

export function canManageStaff(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "staff");
}

export function canManageServices(profile: RoleProfile): boolean {
  return !profile.readOnly && (canCapability(profile, "staff") || profile.roles.includes("provider_supervisor"));
}
