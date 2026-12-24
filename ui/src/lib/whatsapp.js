/**
 * The appointment, as the patient reads it on WhatsApp.
 *
 * Built here rather than in the screen so it can be held by a test: the desk's link and
 * the system's own confirmation should say the same things in the same order - who, where,
 * which day, what time, which doctor, come early, and the number to call.
 *
 * Nothing in it is a translator placeholder. Every value is already a finished string when
 * it arrives, so a patient can never be shown a literal `{name}` or `:name`.
 */

/**
 * A stored number as it is printed in a sentence: local, Western digits, no spaces.
 * `+20842610100` reads `0842610100`, and a mobile reads `01012345678`.
 */
export function phoneToken(raw) {
  const digits = String(raw ?? '').replace(/[^\d+]/g, '');

  if (digits === '') return '';

  const national = digits.startsWith('+20')
    ? digits.slice(3)
    : digits.startsWith('20') && digits.length > 10
      ? digits.slice(2)
      : digits;

  // A national number carries its trunk zero when it is spoken or printed.
  return national.startsWith('0') ? national : `0${national}`;
}

/**
 * @param {{patientName: string, branchName?: string, branchPhone?: string, day: string, clock: string, doctorName?: string}} visit
 *   `day` and `clock` arrive already written in the branch's own words and time.
 * @returns {string} the message the desk sends, in his language
 */
export function confirmationMessage({ patientName, branchName = '', branchPhone = '', day, clock, doctorName = '' }) {
  const where = branchName === '' ? '' : ` في ${branchName}`;
  // The record may already carry the title; the sentence adds it once either way.
  const named = String(doctorName).replace(/^د\.?\s*/, '');
  const doctor = named === '' ? '' : ` مع د. ${named}`;
  const phone = phoneToken(branchPhone);
  const call = phone === '' ? 'للاستفسار أو تغيير الموعد كلمنا على نفس الرقم.' : `للاستفسار أو تغيير الموعد كلمنا على ${phone}.`;

  return `أهلاً ${patientName}، موعدك${where} يوم ${day} الساعة ${clock}${doctor}. يُفضّل الحضور قبل الموعد بـ 15 إلى 30 دقيقة. ${call}`;
}
