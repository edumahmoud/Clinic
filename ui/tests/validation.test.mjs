import test from "node:test";
import assert from "node:assert/strict";

import { ApiFailure, fieldErrorsFrom, refusalMessage } from "../src/lib/validation.js";

/**
 * A refusal that names its fields.
 *
 * The form used to answer every 422 with one sentence about all of them, so the manager
 * could not tell which field the API had refused. The body is kept now, and each message
 * is drawn under its own field.
 */

const failure = (body) => new ApiFailure(422, body, JSON.stringify(body));

test("each field keeps its own message", () => {
  const errors = fieldErrorsFrom(
    failure({
      message: "البيانات غير صحيحة.",
      errors: {
        email: ["The email field must be a valid email address."],
        phone: ["رقم الهاتف غير صحيح."],
        syndicate_number: ["The syndicate number field must be between 4 and 60 digits."],
      },
    }),
  );

  assert.deepEqual(errors, {
    email: "The email field must be a valid email address.",
    phone: "رقم الهاتف غير صحيح.",
    syndicate_number: "The syndicate number field must be between 4 and 60 digits.",
  });
});

test("the first message of a field is the one shown", () => {
  assert.deepEqual(fieldErrorsFrom(failure({ errors: { email: ["first", "second"] } })), { email: "first" });
});

test("a failure with no field errors has none", () => {
  assert.deepEqual(fieldErrorsFrom(new Error("500")), {});
  assert.deepEqual(fieldErrorsFrom(failure({ message: "خطأ في الخادم." })), {});
  assert.deepEqual(fieldErrorsFrom(failure(null)), {});
});

test("the sentence belongs to the whole failure, not to a field", () => {
  assert.equal(refusalMessage(failure({ message: "لا تُمنح صلاحية أعلى من صلاحياتك." })), "لا تُمنح صلاحية أعلى من صلاحياتك.");
  assert.equal(refusalMessage(new Error("network")), null);
});
