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
export function refusalMessage(error) {
  const body = error instanceof ApiFailure ? error.body : null;

  if (body === null || typeof body !== 'object') return null;

  const message = /** @type {{message?: unknown}} */ (body).message;

  return typeof message === 'string' && message.trim() !== '' ? message : null;
}
