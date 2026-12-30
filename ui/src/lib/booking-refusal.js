/**
 * What the desk reads when the server refuses a booking.
 *
 * The server owns the wording: the refusal body carries `message`, a sentence written
 * for the person at the desk (the API's `app.booking.refusals.*` keys, in the language
 * the patient reads). When it sends one, the console prints it and adds nothing.
 *
 * When it sends none, the console still has to say something true. Two slot conflicts
 * have a sentence of their own because the desk can act on them; everything else says
 * the booking did not happen and what to check, rather than echoing a reason code.
 */
export function bookingRefusal(reason, spoken) {
  if (typeof spoken === "string" && spoken.trim() !== "") return spoken;

  if (reason === "slot_taken" || reason === "slot_unavailable" || reason === "slot_already_reserved" || reason === "slot_not_open") {
    return "الموعد اتاخد من حد تاني. اختر وقتًا غيره.";
  }

  // One visit a day is the centre's rule, and the server refuses a second one with the
  // appointment it found. The desk cannot fix that by picking another time today, so the
  // sentence has to say what the refusal is about.
  if (reason === "already_booked_that_day") {
    return "له موعد آخر في اليوم نفسه. راجع مواعيده قبل الحجز.";
  }

  return "تعذّر الحجز. راجع الاختيارات والصلاحية.";
}
