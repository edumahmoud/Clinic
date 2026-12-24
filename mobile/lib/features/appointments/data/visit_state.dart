import '../../../core/clock.dart';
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
String visitStateCode(Appointment appointment, {DateTime? now}) {
  final String status = appointment.status;
  if (status.startsWith('cancelled')) {
    return status;
  }
  final DateTime moment = now ?? appNow();
  if (!appointment.endsAt.isAfter(moment)) {
    const Set<String> outcomes = <String>{
      'completed',
      'no_show',
      'checked_in',
      'in_progress',
    };
    if (outcomes.contains(status)) {
      return status;
    }
  }
  return appointment.confirmationState;
}
