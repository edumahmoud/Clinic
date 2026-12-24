/**
 * What the API refused, field by field.
 *
 * A 422 from this API carries `{message, errors: {field: [message]}}`. The screen used to
 * throw that body away and show one sentence about every field at once, which told the
 * manager nothing: he could not see whether the address, the number or the licence was the
 * one refused. This keeps the body and reads the fields out of it.
 */

/** A refusal that kept its body, so the screen can say which field failed. */
export class ApiFailure extends Error {
  /**
   * @param {number} status
   * @param {unknown} body parsed answer, when it was JSON
   * @param {string} raw the answer as text
   */
  constructor(status, body, raw) {
    super(raw === '' ? String(status) : raw);
    this.name = 'ApiFailure';
    this.status = status;
    this.body = body ?? null;
  }
}

/**
 * The field errors in a failure, one message per field.
 *
 * @param {unknown} error anything thrown by a request
 * @returns {Record<string, string>} field name to its first message; empty when the failure has none
 */
export function fieldErrorsFrom(error) {
  const body = error instanceof ApiFailure ? error.body : null;

  if (body === null || typeof body !== 'object') return {};

  const errors = /** @type {{errors?: unknown}} */ (body).errors;

  if (errors === null || typeof errors !== 'object') return {};

  /** @type {Record<string, string>} */
  const fields = {};

  for (const [field, messages] of Object.entries(errors)) {
    const first = Array.isArray(messages) ? messages[0] : messages;

    if (typeof first === 'string' && first.trim() !== '') fields[field] = first;
  }

  return fields;
}

/**
 * The sentence that belongs to the whole failure rather than to one field.
 *
 * @param {unknown} error
 * @returns {string | null} the API's own message, when it sent one
 */
/** What a refusal means when the API sends a code and no sentence.
 *
 * The API answers some refusals as `{reason}` alone - a code a program can branch on and
 * a person cannot read. The screen used to fall back to «رفض الخادم», which told the
 * manager nothing. These are the codes this console knows, said as the rule they are.
 * A code that is not here keeps the screen's own line, which names the action.
 */
const REASON_SENTENCE = {
  last_supervisor: 'لا يمكن ترك المركز بلا مدير. عيّن مديرًا آخر قبل إيقاف هذا العضو.',
  phone_taken: 'هذا الرقم مسجل لحساب آخر. تحقق من الرقم، أو استخدم رقمًا غيره.',
  claimed_by_colleague: 'المكالمة عند موظف آخر. حدّث الصفحة، أو استلمها منه.',
  slot_taken: 'الوقت اتاخد قبل ما تحفظ. اختر وقتًا غيره.',
  slot_unavailable: 'الوقت لم يبق متاحًا. اختر وقتًا غيره.',
  confirmation_already_decided: 'الزيارة لم تبق محجوزة. حدّث الصفحة.',
  not_your_visit: 'هذه الزيارة ليست لمريضك.',
  booking_capability_required: 'هذا الحساب لا يملك صلاحية الحجز. اطلبها من مدير المركز.',
  staff_capability_required: 'هذا الحساب لا يملك صلاحية إدارة الفريق. اطلبها من مدير المركز.',
  phone_unverified: 'لازم تأكد رقم الموبايل الأول قبل الحجز.',
  provider_suspended: 'المركز موقوف، فلا يمكن الحفظ فيه الآن.',
};

export function refusalMessage(error) {
  const body = error instanceof ApiFailure ? error.body : null;

  if (body === null || typeof body !== 'object') return null;

  const message = /** @type {{message?: unknown}} */ (body).message;

  if (typeof message === 'string' && message.trim() !== '') return message;

  const reason = /** @type {{reason?: unknown}} */ (body).reason;

  if (typeof reason === 'string' && Object.prototype.hasOwnProperty.call(REASON_SENTENCE, reason)) {
    return REASON_SENTENCE[reason];
  }

  return null;
}
