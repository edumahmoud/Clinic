import type { Capability, RoleId, RoleProfile } from "./types";
import { memberLabel } from "./identity.js";
// A screen asks for a role's reach, never for the person behind it.
export { profileFor } from "./roles";

export const ROLE_LABEL: Record<RoleId, string> = {
  provider_supervisor: "مدير المركز",
  doctor: "طبيب",
  // One permission shape covers both desks, so its word names both: a call-centre
  // account labelled "receptionist" contradicts the job it was hired into.
  booking_employee: "استقبال وكول سنتر",
  accountant: "محاسب",
  branch_manager: "مدير الفرع",
  patient: "مريض",
};

// The post's word lives in a plain module so a test can hold it: the desk and the phone
// line are two posts under one role, and printing the role names both of them reception.
export { POST_LABEL } from "./identity.js";
export type PostLabelMap = Record<string, string>;

/** The post's own word when the API sends one, the role's otherwise. */
export const postLabel = (post: string | null | undefined, role: string): string =>
  memberLabel(post, (ROLE_LABEL as Record<string, string>)[role] ?? "موظف");

export const CAPABILITY_LABEL: Record<Capability, string> = {
  finance: "المالية",
  collection: "التحصيل",
  clinical: "السجلات الطبية",
  staff: "إدارة الفريق",
  reports: "التقارير",
  operations: "العمليات اليومية",
  booking: "الحجز",
  calls: "مكالمات الكول سنتر",
};

export const CAPABILITY_DESC: Record<Capability, string> = {
  finance: "عرض دفتر الحسابات والمبالغ المستحقة",
  collection: "تحصيل المدفوعات وإصدار الإيصالات",
  clinical: "قراءة وكتابة السجلات الطبية",
  staff: "إضافة الأعضاء وتعديل الصلاحيات",
  reports: "عرض تقارير المركز",
  operations: "إدارة المواعيد وتسجيل الحضور",
  booking: "إنشاء حجز لمريض — للكول سنتر وحده",
  calls: "استلام مكالمات المرضى وتأكيدها",
};

export type ScreenKey =
  | "dashboard"
  | "book"
  | "calls"
  | "desk"
  | "appointments"
  | "waiting"
  | "archive"
  | "patients"
  | "records"
  | "doctors"
  | "schedule"
  | "services"
  | "specialties"
  | "branches"
  | "finance"
  | "reports"
  | "audit"
  | "team"
  | "messages"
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
  CALL_CLAIM_CAPABILITIES as CALL_CLAIM_CAPABILITIES_RULE,
  worksCalls as worksCallsRule,
  CALL_VIEW_CAPABILITIES as CALL_VIEW_CAPABILITIES_RULE,
  canCapability as canCapabilityRule,
  canScreen as canScreenRule,
  canTakePayment as canTakePaymentRule,
  homeFor as homeForRule,
  landingFor as landingForRule,
  visibleNav as visibleNavRule,
} from "./nav.js";

export const CALL_VIEW_CAPABILITIES: Capability[] = CALL_VIEW_CAPABILITIES_RULE as Capability[];
export const CALL_CLAIM_CAPABILITIES: Capability[] = CALL_CLAIM_CAPABILITIES_RULE as Capability[];

/** Works the calls queue: the `calls` grant, or the phone line before the API sends it. */
export const worksCalls = (profile: RoleProfile): boolean => worksCallsRule(profile) as boolean;

export interface NavItem {
  key: ScreenKey;
  label: string;
  href: string;
  group: "main" | "clinical" | "admin" | "personal";
}

export const canCapability = (profile: RoleProfile, capability: Capability): boolean =>
  canCapabilityRule(profile, capability);

export const canScreen = (profile: RoleProfile, screen: ScreenKey): boolean => canScreenRule(profile, screen);

/**
 * Whether this member may read the centre's reports.
 *
 * The API's gate is `provider_reports`: the provider's supervisor, its accountant, or a
 * member the centre gave the `reports` capability. A screen that asks for a report it may
 * not read can only draw a failed card, so it asks this first and counts what it needs
 * from the data it is allowed to read.
 */
export const canReadReports = (profile: RoleProfile): boolean =>
  profile.roles.includes("provider_supervisor") ||
  profile.roles.includes("accountant") ||
  profile.capabilities.includes("reports");

export const visibleNav = (profile: RoleProfile): NavItem[] => visibleNavRule(profile) as NavItem[];

export const landingFor = (profile: RoleProfile): string => landingForRule(profile) as string;

/** The screen a member works from, or null when their grants open none. */
export const homeFor = (profile: RoleProfile): string | null => homeForRule(profile) as string | null;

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

/**
 * Whether this member may write money: record a payment, a refund, a void, or set the
 * price a visit owes.
 *
 * Every one of those routes asks the API for `finance` - `provider.capability:finance`
 * sits on the obligation read as well as on pay, refund and void - so `collection` alone
 * cannot record a pound. The console offers the action only where the API would take it;
 * a collection-only member still sees what is owed, because that number is on the visit
 * row they already read.
 */
export function canRecordMoney(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "finance");
}

/**
 * Whether this member may take a payment at all.
 *
 * Taking money is the `collection` grant's; `finance` is accepted beside it, which is
 * the API's own rule for `POST payments` - "the same act under the two names the grants
 * already use". So the desk, which holds `collection` and not `finance`, is offered the
 * payment; a refund and the price itself stay `finance`'s alone, and the sheet asks this
 * one before drawing either of them.
 */
export const canCollectMoney = (profile: RoleProfile): boolean => canTakePaymentRule(profile) as boolean;

export function canWriteClinical(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "clinical");
}

/**
 * Whether this member practises here as a doctor.
 *
 * The manager holds the clinical capability too - they may open a record - but the
 * clinical file belongs to the treating doctor, and the notice that says so is addressed
 * to that doctor alone. The console decides it here, once, so a screen does not grow its
 * own role list.
 */
export function isDoctor(profile: RoleProfile): boolean {
  return profile.roles.includes("doctor");
}

/**
 * Whether this member reads the centre's whole patient directory, and whether their
 * reach into patients is one phone number.
 *
 * The rule lives in `patient-directory.js` so a test can hold it, and so the API's own
 * answer - the post decides, not the capabilities - is mirrored in one place rather
 * than restated here.
 */
export { hasPatientDirectory, patientLookupIsPhoneOnly } from "./patient-directory.js";

/**
 * Whether this member may open a patient file for someone new.
 *
 * The API's own rule for POST providers/{provider}/patients: the supervisor, or the
 * `operations` and `booking` grants - the desk registers the walk-in and the phone line
 * registers the person it is booking. A doctor's `clinical` grant does not create people.
 */
export function canAddPatient(profile: RoleProfile): boolean {
  if (profile.readOnly) return false;

  return (
    profile.roles.includes("provider_supervisor") ||
    canCapability(profile, "operations") ||
    canCapability(profile, "booking")
  );
}

/**
 * Whether this member is the centre's manager.
 *
 * The API's own rule for the rows that carry no visit: a patient who registered here and
 * has not been seen is the manager's to read, and nobody else is sent the row. The screen
 * asks so it draws the filter that belongs to that list rather than offering one the API
 * will answer with the same rows either way.
 */
export function isManager(profile: RoleProfile): boolean {
  return profile.roles.includes("provider_supervisor");
}

export function canManageStaff(profile: RoleProfile): boolean {
  return !profile.readOnly && canCapability(profile, "staff");
}

export function canManageServices(profile: RoleProfile): boolean {
  return !profile.readOnly && (canCapability(profile, "staff") || profile.roles.includes("provider_supervisor"));
}
