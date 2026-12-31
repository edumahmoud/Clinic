import { money } from "./format";

/**
 * The words a recorded action is shown in.
 *
 * The audit trail stores the action's own key, which is a fact for the database and
 * never for a person: a screen that prints `appointment.confirmation.confirmed` shows
 * the machine's vocabulary to the clinic's staff. Every key the API can record has a
 * label here, and anything recorded by a newer build than this one falls back to a
 * neutral sentence rather than leaking the key.
 */
const ACTION_LABEL: Record<string, string> = {
  // The visit's own life.
  "appointment.book": "حجز موعد",
  "appointment.booked": "حجز موعد",
  "appointment.approved": "اعتماد موعد",
  "appointment.rejected": "رفض موعد",
  "appointment.cancelled": "إلغاء موعد",
  "appointment.rescheduled": "إعادة جدولة موعد",
  "appointment.needs_reschedule": "طلب إعادة جدولة",
  "appointment.checked_in": "تسجيل حضور",
  "appointment.started": "بدء زيارة",
  "appointment.completed": "إنهاء زيارة",
  "appointment.no_show": "عدم حضور",
  "appointment.reminder": "تذكير بموعد",
  // The call centre's decision.
  "appointment.confirmation.claimed": "استلام مكالمة",
  "appointment.confirmation.confirmed": "تأكيد موعد",
  "appointment.confirmation.not_confirmed": "موعد غير مؤكد",
  "appointment.confirmation.cancelled": "إلغاء موعد بعد الاتصال",
  // Money.
  "payment.collected": "تحصيل",
  "payment.recorded": "تسجيل دفعة",
  "payment.refunded": "استرجاع",
  "payment.voided": "إلغاء استحقاق",
  "refund.issued": "استرجاع",
  // The centre's own record.
  "member.added": "عضو جديد",
  "member.created": "عضو جديد",
  "member.updated": "تعديل عضو",
  "member.suspended": "إيقاف عضو",
  "member.activated": "تفعيل عضو",
  "member.password_reset": "تصفير كلمة مرور عضو",
  "provider.created": "مركز جديد",
  "provider.updated": "تعديل بيانات مركز",
  "provider.status": "تغيير حالة مركز",
  "provider.status_changed": "تغيير حالة مركز",
  "provider.logo_replaced": "تغيير شعار المركز",
  "branch.created": "فرع جديد",
  "branch.updated": "تعديل فرع",
  "service.created": "خدمة جديدة",
  "service.updated": "تعديل خدمة",
  "offering.created": "سعر جديد",
  "offering.updated": "تعديل سعر",
  "schedule.published": "نشر جدول",
  "schedule.apology": "اعتذار عن يوم عمل",
  "doctor.daily_limit_changed": "تعديل حد الطبيب اليومي",
  "medical_record.written": "ملاحظة طبية",
  "medical_record.created": "ملاحظة طبية",
  "attachment.deleted": "حذف مرفق",
  "message.broadcast": "رسالة جماعية",
  "message.broadcast_sent": "إرسال رسالة جماعية",
  // The week, the catalogue and the centre's own look: every key the log can hold has a
  // word here, so the activity screen never prints a key at a person.
  "slots.withdrawn": "سحب مواعيد من الجدول",
  "slots.generated": "توليد مواعيد الجدول",
  "schedule.retired": "إيقاف جدول أسبوعي",
  "schedule.exception_added": "اعتذار عن يوم عمل",
  "appointment.confirmation.confirmed_in_person": "تأكيد حضور في المركز",
  "member.removed": "إزالة عضو",
  "member.branches_changed": "تعديل فروع عضو",
  "service.photo_updated": "تغيير صورة خدمة",
  "specialty.created": "تخصص جديد",
  "specialty.updated": "تعديل تخصص",
  "specialty.photo_updated": "تغيير صورة تخصص",
  "specialty.deleted": "حذف تخصص",
  "service_category.created": "تصنيف خدمة جديد",
  "service_category.updated": "تعديل تصنيف خدمة",
  "doctor.photo_updated": "تغيير صورة طبيب",
  "doctor.created": "طبيب جديد",
  "doctor.updated": "تعديل طبيب",
  "provider.pattern_replaced": "تغيير خلفية المركز",
  "provider.pattern_removed": "إزالة خلفية المركز",
  "display_token.issued": "إصدار رابط شاشة الانتظار",
  "display_token.revoked": "إلغاء رابط شاشة الانتظار",
  "medical_record.corrected": "تصحيح ملاحظة طبية",
  "prescription.written": "روشتة جديدة",
};

/** What a recorded action is called on a screen. */
export const actionLabel = (action: string): string => ACTION_LABEL[action] ?? "إجراء مسجَّل";


/* ── the inbox ─────────────────────────────────────────────────────────────── */

/**
 * What a notification says.
 *
 * The API names an event by its key and sends the fields its sentence needs. A screen
 * that prints the key shows the machine's vocabulary to the clinic's staff, and a key
 * this build has never heard of must still read as a sentence - so every event below
 * has its own words, and anything newer falls back to one neutral line rather than to
 * `appointment.something_else`.
 */
type Payload = Record<string, unknown> | null;

const text = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

/** The API writes UTC without a marker, and ISO with the branch's offset when it can. */
const instantOf = (value: string): Date | null => {
  if (value === "") return null;

  const at = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  return Number.isNaN(at.getTime()) ? null : at;
};

const DAY = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: "Africa/Cairo", day: "numeric", month: "long" });
const CLOCK = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: "Africa/Cairo", hour: "numeric", minute: "2-digit" });

/** «يوم 22 ديسمبر الساعة 9:30 ص», in the branch's own day. */
const when = (payload: Payload, key = "starts_at"): string => {
  const at = instantOf(text(payload?.[key]));

  if (at === null) return "";

  const zone = text(payload?.branch_timezone) || "Africa/Cairo";
  const day = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: zone, day: "numeric", month: "long" }).format(at);
  const clock = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: zone, hour: "numeric", minute: "2-digit" }).format(at);

  return `يوم ${day} الساعة ${clock}`;
};

/** The parts that exist, in one sentence, without doubled spaces. */
const join = (...parts: string[]): string => parts.filter((part) => part !== "").join(" ");

/** The visit, named as well as this event can name it. */
const visit = (payload: Payload): string => {
  const patient = text(payload?.patient_name);

  if (patient !== "") return `موعد ${patient}`;

  const code = text(payload?.booking_reference);

  return code === "" ? "موعد" : `موعد برقم ${code}`;
};

/**
 * The person the visit belongs to. A row written before the payload carried the name
 * still says which booking it is about, rather than calling every patient "المريض".
 */
const patient = (payload: Payload): string => {
  const name = text(payload?.patient_name);

  if (name !== "") return name;

  const code = text(payload?.booking_reference);

  return code === "" ? "المريض" : `صاحب الحجز ${code}`;
};

const doctorOf = (payload: Payload): string => {
  const doctor = text(payload?.doctor_name);

  return doctor === "" ? "" : `مع ${doctor}`;
};

const branchOf = (payload: Payload): string => {
  const branch = text(payload?.branch_name);

  return branch === "" ? "" : `في ${branch}`;
};

const moneyOf = (payload: Payload): string => {
  const minor = payload?.amount_minor;

  return typeof minor === "number" ? money(minor, text(payload?.currency)) : "";
};

const CANCELLED_BY: Record<string, string> = {
  patient: "بطلب من المريض",
  provider: "بقرار المركز",
  platform: "بقرار المنصة",
  system: "تلقائيًا",
};

export interface NotificationText {
  /** The line the list is scanned by. */
  title: string;
  /** What happened, as a sentence. */
  body: string;
}

const NOTIFICATION_TEXT: Record<string, (payload: Payload) => NotificationText> = {
  "appointment.booked": (payload) => ({
    title: "حجز موعد",
    body: `${join(`حُجز ${visit(payload)}`, when(payload), doctorOf(payload), branchOf(payload))}.`,
  }),
  "appointment.cancelled": (payload) => ({
    title: "إلغاء موعد",
    body: `${join(`أُلغي ${visit(payload)}`, when(payload), CANCELLED_BY[text(payload?.actor_role)] ?? "")}.`,
  }),
  "appointment.rescheduled": (payload) => ({
    title: "إعادة جدولة موعد",
    body: `${join(`نُقل ${visit(payload)}`, when(payload) === "" ? "إلى وقت جديد" : `إلى ${when(payload)}`)}.`,
  }),
  "appointment.approved": (payload) => ({
    title: "اعتماد موعد",
    body: `${join(`اعتُمد ${visit(payload)}`, when(payload))}.`,
  }),
  "appointment.rejected": (payload) => ({
    title: "رفض موعد",
    body: `${join(`رُفض ${visit(payload)}`, when(payload))}.`,
  }),
  "appointment.checked_in": (payload) => ({
    title: "وصول مريض",
    body: `${join(`سُجل حضور ${patient(payload)}`, when(payload))}.`,
  }),
  "appointment.started": (payload) => ({
    title: "بدء زيارة",
    body: `${join(`بدأت زيارة ${patient(payload)}`, doctorOf(payload))}.`,
  }),
  "appointment.completed": (payload) => ({
    title: "انتهاء زيارة",
    body: `${join(`انتهت زيارة ${patient(payload)}`, when(payload, "ends_at"))}.`,
  }),
  "appointment.no_show": (payload) => ({
    title: "عدم حضور",
    body: `${join(`لم يحضر ${patient(payload)} لموعد`, when(payload))}.`,
  }),
  "appointment.needs_reschedule": (payload) => ({
    title: "طلب إعادة جدولة",
    body: `${join(`الطبيب لا يستطيع استقبال ${visit(payload)}`, when(payload), "ويُطلب وقت جديد")}.`,
  }),
  "appointment.reminder": (payload) => {
    const hours = typeof payload?.hours_before === "number" ? `بعد ${payload.hours_before} ساعة` : "";

    return {
      title: "تذكير بموعد",
      body: `${join(`تذكير بموعد ${patient(payload)}`, hours, when(payload), doctorOf(payload), branchOf(payload))}.`,
    };
  },
  "payment.recorded": (payload) => ({
    title: "تحصيل",
    body: `${join("سُجلت دفعة", moneyOf(payload), `على ${visit(payload)}`)}.`,
  }),
  "payment.refunded": (payload) => ({
    title: "استرجاع",
    body: `${join("أُعيد مبلغ", moneyOf(payload), `على ${visit(payload)}`)}.`,
  }),
  "obligation.voided": (payload) => ({
    title: "إلغاء استحقاق",
    body: `أُلغي الاستحقاق على ${visit(payload)}.`,
  }),
  "medical_record.written": (payload) => ({
    title: "ملاحظة طبية",
    body: `كُتبت ملاحظة طبية على ${visit(payload)}.`,
  }),
  "message.broadcast": (payload) => ({
    title: text(payload?.title) || "رسالة من المركز",
    body: text(payload?.body) || "رسالة بلا نص.",
  }),
};

/** A notification as the screens say it. An unknown event never shows its key. */
export const notificationText = (eventType: string, payload: Payload): NotificationText => {
  const known = NOTIFICATION_TEXT[eventType];

  if (known === undefined) {
    return {
      title: "إشعار جديد",
      body: "حدث جديد على حسابك.",
    };
  }

  return known(payload);
};

/** The one-word label a notification wears in a list, without its sentence. */
export const notificationTitle = (eventType: string, payload: Payload): string =>
  notificationText(eventType, payload).title;
