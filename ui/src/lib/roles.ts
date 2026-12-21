import type { Capability, RoleId, RoleProfile } from "./types";

/**
 * What a role is allowed to do - and nothing about who holds it.
 *
 * The catalogue used to carry a sample person for each role: a name, a phone, an email
 * and initials. Every screen that read a role drew that person, so a real centre saw a
 * stranger's name on its own workspace. A role has no identity; the identity comes from
 * the account the API answered for.
 */
interface RoleShape {
  title: string;
  description: string;
  capabilities: Capability[];
  readOnly: boolean;
  platform: boolean;
  patient: boolean;
  accent: string;
}

const SHAPES: Record<RoleId, RoleShape> = {
  provider_supervisor: {
    title: "مدير المركز",
    description: "إشراف كامل على المركز والفروع والفريق والتقارير.",
    capabilities: ["finance", "collection", "clinical", "staff", "reports", "operations"],
    readOnly: false,
    platform: false,
    patient: false,
    accent: "#0e5e57",
  },
  doctor: {
    title: "طبيب",
    description: "جدوله الخاص، مرضاه، والسجلات الطبية لزياراته.",
    capabilities: ["clinical"],
    readOnly: false,
    platform: false,
    patient: false,
    accent: "#dd6a56",
  },
  booking_employee: {
    title: "موظف استقبال",
    description: "مواعيد الفرع، تسجيل الحضور، والتحصيل النقدي.",
    capabilities: ["operations", "collection"],
    readOnly: false,
    platform: false,
    patient: false,
    accent: "#3a7fc1",
  },
  accountant: {
    title: "محاسب المركز",
    description: "قراءة المالية والتقارير والإيصالات - دون أي إجراءات.",
    capabilities: ["reports", "finance"],
    readOnly: true,
    platform: false,
    patient: false,
    accent: "#6656c9",
  },
  platform_admin: {
    title: "مشرف المنصة",
    description: "إدارة مزودي الخدمة وحالاتهم على مستوى المنصة.",
    capabilities: [],
    readOnly: false,
    platform: true,
    patient: false,
    accent: "#1c3f5e",
  },
  patient: {
    title: "مريض",
    description: "مواعيده، سجله الطبي، ومدفوعاته.",
    capabilities: [],
    readOnly: false,
    platform: false,
    patient: true,
    accent: "#c98a24",
  },
};

export const ROLE_IDS = Object.keys(SHAPES) as RoleId[];

/** A role with no identity attached: the caller fills the person from the account. */
export function profileFor(role: RoleId): RoleProfile {
  const shape = SHAPES[role];

  return {
    id: role,
    name: "",
    title: shape.title,
    description: shape.description,
    email: "",
    phone: "",
    initials: "",
    color: shape.accent,
    roles: [role],
    capabilities: shape.capabilities,
    readOnly: shape.readOnly,
    platform: shape.platform,
    patient: shape.patient,
  };
}
