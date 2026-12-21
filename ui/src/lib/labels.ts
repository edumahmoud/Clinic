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
};

/** What a recorded action is called on a screen. */
export const actionLabel = (action: string): string => ACTION_LABEL[action] ?? "إجراء مسجَّل";
