export type RoleId =
  | "provider_supervisor"
  | "doctor"
  | "booking_employee"
  | "accountant"
  | "platform_admin"
  | "patient";

export type Capability =
  | "finance"
  | "collection"
  | "clinical"
  | "staff"
  | "reports"
  // The one grant that lets a member book for a patient. It is per member on purpose:
  // the desk's role and the phone line's role are the same role.
  | "booking"
  | "operations"
  // The calls queue. Both desks hold `booking`, so booking cannot say who works the
  // phones; and a screen gated on what a member does *not* have can never be granted to
  // them. So the queue has a grant of its own, and the desk keeps `operations`.
  | "calls";

export type AppointmentStatus =
  | "pending_approval"
  | "awaiting_payment"
  | "confirmed"
  | "checked_in"
  | "in_progress"
  | "completed"
  | "cancelled"
  | "cancelled_by_patient"
  | "cancelled_by_provider"
  | "cancelled_by_platform"
  | "no_show"
  | "needs_reschedule"
  | "rescheduled"
  | "expired"
  /** A state a newer build than this one wrote: it reads as itself, never as مؤكد. */
  | "unknown";

export type PaymentMethod = "cash" | "visa" | "wallet" | "instapay";

export interface Branch {
  id: string;
  name: string;
  short: string;
  address: string;
  timezone: string;
}

export interface Doctor {
  id: string;
  name: string;
  nameEn: string;
  specialty: string;
  specialtyEn: string;
  years: number;
  rating: number;
  reviews: number;
  todayCount: number;
  nextSlot: string;
  branchId: string;
  color: string;
  initials: string;
}

export interface Service {
  id: string;
  name: string;
  nameEn: string;
  category: string;
  duration: number;
  priceMinor: number;
  currency: string;
  mode: "instant" | "approval";
  policy: "pay_at_clinic" | "pay_online" | "mixed";
  bookings: number;
}

export interface Patient {
  id: string;
  name: string;
  phone: string;
  age: number;
  gender: "أنثى" | "ذكر";
  lastVisit: string;
  visits: number;
  balanceMinor: number;
  note?: string;
}

export interface Appointment {
  id: string;
  ref: string;
  patientId: string;
  doctorId: string;
  serviceId: string;
  branchId: string;
  date: string;
  time: string;
  duration: number;
  status: AppointmentStatus;
  mode: "instant" | "approval";
  amountMinor: number;
  paidMinor: number;
  channel: "التطبيق" | "الاستقبال" | "الهاتف";
  phone: string;
}

export interface Payment {
  id: string;
  appointmentId: string;
  patientId: string;
  amountMinor: number;
  method: PaymentMethod;
  state: "paid" | "partially_paid" | "unpaid" | "refunded" | "void";
  date: string;
  time: string;
  receipt: string;
}

export interface TeamMember {
  id: string;
  name: string;
  role: RoleId;
  capabilities: Capability[];
  branchId: string | null;
  status: "active" | "suspended";
  email: string;
  lastSeen: string;
}

export interface NotificationItem {
  id: string;
  kind: "appointment" | "payment" | "staff" | "report" | "system";
  title: string;
  body: string;
  time: string;
  read: boolean;
}

export interface AuditEntry {
  id: string;
  actor: string;
  action: string;
  target: string;
  time: string;
  ip: string;
}

export interface MedicalRecord {
  id: string;
  patientId: string;
  appointmentId: string;
  doctorId: string;
  diagnosis: string;
  notes: string;
  plan: string;
  createdAt: string;
  version: number;
  sensitivity: "عادي" | "حساس";
}

export interface PlatformProvider {
  id: string;
  name: string;
  type: "مركز طبي" | "مستشفى" | "عيادة";
  status: "pending" | "active" | "suspended" | "closed";
  branches: number;
  doctors: number;
  city: string;
  submitted: string;
  contact: string;
  note: string;
}

export interface RoleProfile {
  id: RoleId;
  name: string;
  title: string;
  description: string;
  email: string;
  phone: string;
  initials: string;
  color: string;
  roles: string[];
  capabilities: Capability[];
  /** The doctor profile this member is, or null when the API does not say. */
  doctorProfileId?: string | null;
  /**
   * The post the API hired this member into, such as `reception` or `call_centre`.
   *
   * The role says what a member may do; the post says which job they do it at, and the
   * API decides some answers - reception's reach into patients is one phone number - by
   * the post alone. Null when the API does not send one.
   */
  post?: string | null;
  readOnly: boolean;
  platform: boolean;
  patient: boolean;
}
