/**
 * Where a follow-up's «تأكيد» sends the employee, and what that link has to carry.
 *
 * The queue's «تأكيد» opens the ordinary booking screen, because confirming a follow-up
 * is an ordinary booking: the employee picks the time with the patient on the call. That
 * screen used to be handed only the patient and the service, so the visit was made and the
 * row that asked for it stayed in the queue reading «لم يُحجز بعد» - to the patient and to
 * the centre. The row travels in the link now, and the booking screen tells the API which
 * follow-up the new visit settled.
 *
 * Plain JavaScript so a test can hold it to account, like the rest of the console's rules.
 */
export const bookingHref = (followUp) => {
  const query = new URLSearchParams({ patient: followUp.patientId, follow_up: followUp.id });
  if (followUp.offeringId !== null && followUp.offeringId !== undefined && followUp.offeringId !== "") {
    query.set("offering", followUp.offeringId);
  }

  return `/app/book?${query.toString()}`;
};
