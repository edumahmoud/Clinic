import '../models/appointment.dart';

/// What a person reads about a visit.
///
/// A visit still ahead is described by the confirmation call, not by the
/// booking's own lifecycle: nobody has called the patient yet (booked), the
/// patient said they are coming (confirmed), they could not be reached
/// (not_confirmed), or the booking is gone (cancelled). The status column keeps
/// its meaning inside the clinic - the booking is live, checked in, finished -
/// it is simply not what the label is read from.
///
/// A visit that has already happened shows what happened (completed, missed,
/// cancelled): there is no call left to make on it.
String visitStateCode(Appointment appointment) {
  final String status = appointment.status;
  // Only a booking that is still a booking is described by the call: anything
  // else has its own story to tell - moved, cancelled, finished, missed - and
  // that story is the one the patient needs.
  const Set<String> awaitingTheCall = <String>{
    'confirmed',
    'awaiting_payment',
    'pending_approval',
  };
  if (!awaitingTheCall.contains(status)) {
    return status;
  }
  return appointment.confirmationState;
}
