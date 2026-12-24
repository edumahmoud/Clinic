import type { Capability, RoleId, RoleProfile } from "./types";
// A screen asks for a role's reach, never for the person behind it.
export { profileFor } from "./roles";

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
  | "specialties"
  | "branches"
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

import {
  SCREEN_NAMES as SCREEN_NAMES_RULE,
  screenName as screenNameRule,
  CALL_CLAIM_CAPABILITIES as CALL_CLAIM_CAPABILITIES_RULE,
  CALL_VIEW_CAPABILITIES as CALL_VIEW_CAPABILITIES_RULE,
  canCapability as canCapabilityRule,
  canScreen as canScreenRule,
  visibleNav as visibleNavRule,
} from "./nav.js";

export const CALL_VIEW_CAPABILITIES: Capability[] = CALL_VIEW_CAPABILITIES_RULE as Capability[];
export const CALL_CLAIM_CAPABILITIES: Capability[] = CALL_CLAIM_CAPABILITIES_RULE as Capability[];

export interface NavItem {
  key: ScreenKey;
  label: string;
  href: string;
  group: "main" | "clinical" | "admin" | "personal";
}

/** The console's one list of screen names: the sidebar and every screen's h1 read it. */
export const SCREEN_NAMES: Record<ScreenKey, string> = SCREEN_NAMES_RULE as Record<ScreenKey, string>;

export const screenName = (key: ScreenKey, profile: RoleProfile): string => screenNameRule(key, profile);

export const canCapability = (profile: RoleProfile, capability: Capability): boolean =>
  canCapabilityRule(profile, capability);

export const canScreen = (profile: RoleProfile, screen: ScreenKey): boolean => canScreenRule(profile, screen);

export const visibleNav = (profile: RoleProfile): NavItem[] => visibleNavRule(profile) as NavItem[];

export function isReadOnlyScreen(profile: RoleProfile, screen: ScreenKey): boolean {
  if (profile.roles.includes("provider_supervisor")) return false;
  if (profile.roles.includes("accountant")) return screen === "finance" || screen === "reports";
  if (profile.roles.includes("doctor")) return screen === "services" || screen === "specialties";
  if (profile.roles.includes("booking_employee")) {
    return screen === "services" || screen === "doctors" || screen === "schedule";
  }
  return false;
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
