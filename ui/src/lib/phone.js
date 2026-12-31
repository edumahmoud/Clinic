/**
 * The number a person types, said the way the API wants it.
 *
 * Staff type what they are used to: `01012345678`, `0101 234 5678`, `+20 101 234 5678`.
 * The API accepts one shape only, E.164 (`+201012345678`), and answers a 422 to anything
 * else. Guessing wrong there costs the manager the whole form, so the guess happens here
 * where it can be shown under the field, and the API contract stays exactly as it is.
 */

/**
 * The digits a person actually typed.
 *
 * An Arabic keyboard answers `٠١١٥٦١٩٨٠٠٤` where the API reads `01156198004`, and `\d`
 * sees no digit at all in the first. Both are the same number, so they are read as one
 * before anything else looks at them.
 */
const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';
const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';

export function latinDigits(raw) {
  return String(raw ?? '').replace(/[٠-٩۰-۹]/g, (digit) => {
    const arabic = ARABIC_DIGITS.indexOf(digit);

    if (arabic !== -1) return String(arabic);

    const persian = PERSIAN_DIGITS.indexOf(digit);

    return persian === -1 ? digit : String(persian);
  });
}

/** Egypt's country calling code, the centre's own. */
const DEFAULT_COUNTRY = '20';

/**
 * Egypt's national numbers: a mobile is ten digits after the trunk zero, a landline is
 * eight or nine. Anything in that band is a local number and gets the country code.
 */
const NATIONAL_MIN = 8;
const NATIONAL_MAX = 10;

/**
 * @param {string} raw what was typed
 * @param {string} [country] calling code without the plus, for a local number
 * @returns {{value: string} | {error: string}} E.164, an empty string for an empty field, or why it could not be read
 */
export function normalisePhone(raw, country = DEFAULT_COUNTRY) {
  const typed = latinDigits(raw).trim();

  // The field is optional on these forms: nothing typed is not a mistake.
  if (typed === '') return { value: '' };

  // Spaces, dashes, dots and brackets are how people group digits, not part of the number.
  const compact = typed.replace(/[\s\-().\u00a0\u2011]/g, '');

  if (compact.startsWith('+')) {
    const digits = compact.slice(1);

    if (!/^\d+$/.test(digits)) return { error: 'الرقم يحتوي على حروف. اكتب الأرقام فقط، مثل 01012345678.' };

    if (digits.length < 8 || digits.length > 15) return { error: 'طول الرقم غير صحيح. راجع عدد الأرقام.' };

    return { value: `+${digits}` };
  }

  if (!/^\d+$/.test(compact)) return { error: 'الرقم يحتوي على حروف. اكتب الأرقام فقط، مثل 01012345678.' };

  // 00 is the international prefix a landline habit adds; it means the same as +.
  if (compact.startsWith('00')) {
    const digits = compact.slice(2);

    if (digits.length < 8 || digits.length > 15) return { error: 'طول الرقم غير صحيح. راجع عدد الأرقام.' };

    return { value: `+${digits}` };
  }

  // Already carries the country code, without the plus.
  if (compact.startsWith(country) && compact.length > country.length + NATIONAL_MIN - 1 && compact.length <= country.length + NATIONAL_MAX) {
    return { value: `+${compact}` };
  }

  // A local number: the trunk zero is dropped and the country code takes its place.
  if (compact.startsWith('0')) {
    const national = compact.slice(1);

    if (national.length < NATIONAL_MIN || national.length > NATIONAL_MAX) {
      return { error: 'الرقم غير مكتمل. اكتبه كما تكتبه عادةً، مثل 01012345678.' };
    }

    return { value: `+${country}${national}` };
  }

  // A national number typed without its trunk zero.
  if (compact.length >= NATIONAL_MIN && compact.length <= NATIONAL_MAX) return { value: `+${country}${compact}` };

  return { error: 'الرقم غير مكتمل. اكتبه كما تكتبه عادةً، مثل 01012345678.' };
}

/**
 * The number as WhatsApp Web wants it: digits only, country code, no plus.
 *
 * `wa.me` opens a chat for a full international number and silently fails to match a
 * local one, so the same reading of what was typed is used here as everywhere else.
 *
 * @param {string} raw what the record holds
 * @returns {string | null} digits for wa.me, or null when there is no usable number
 */
export function whatsappDigits(raw) {
  const number = normalisePhone(raw);

  if ('error' in number || number.value === '') return null;

  return number.value.replace(/^\+/, '');
}

/**
 * The chat itself, with the message already in the box.
 *
 * The message is his to edit before he presses send, so it is passed through as text and
 * never assumed: an empty message opens the chat and nothing else.
 *
 * @param {string} raw the patient's number as the record holds it
 * @param {string} text the message he will see in his own WhatsApp
 * @returns {string | null} a wa.me link, or null when there is no number to open
 */
export function whatsappLink(raw, text) {
  const digits = whatsappDigits(raw);

  if (digits === null) return null;

  const said = String(text ?? '').trim();

  return said === '' ? `https://wa.me/${digits}` : `https://wa.me/${digits}?text=${encodeURIComponent(said)}`;
}

/**
 * What to send to the patient search for what was typed.
 *
 * The API matches the query as a substring of the name or of a stored number, so a name is
 * passed through untouched. A number typed the way people type it - `0101 234 5678`,
 * `+20 101 234 5678` - is reduced to the local digits the record holds, or the full number
 * would match nothing while looking perfectly correct on screen.
 *
 * @param {string} raw what the desk typed
 * @returns {string} the query to send
 */
export function patientSearchQuery(raw) {
  const typed = latinDigits(raw).trim();

  // Anything with a letter in it is a name, and a name is searched as written.
  if (/\p{L}/u.test(typed)) return typed;

  const digits = typed.replace(/[^\d+]/g, '');

  if (digits === '') return typed;

  const local = digits.startsWith('+20')
    ? `0${digits.slice(3)}`
    : digits.startsWith('20') && digits.length > 10
      ? `0${digits.slice(2)}`
      : digits;

  return local;
}
