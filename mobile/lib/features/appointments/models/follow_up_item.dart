import '../../../core/time.dart';

/// One follow-up the clinic asked for: the day, why, and whether it became a
/// visit.
///
/// `GET /me/follow-ups` answers this list for the patient's own token. It is a
/// list of its own rather than something hanging off a visit, because the ask
/// outlives the visit that made it: when that visit is cancelled the follow-up
/// still stands, and a screen that read them off appointments lost it.
class FollowUpItem {
  const FollowUpItem({
    required this.id,
    required this.state,
    required this.dueOn,
    this.note,
    this.doctorName,
    this.providerName,
    this.bookedAppointmentId,
    this.bookedStartsAt,
    this.branchTimezone,
  });

  factory FollowUpItem.fromJson(Map<String, dynamic> json) => FollowUpItem(
    id: '${json['id']}',
    state: '${json['state']}',
    dueOn: DateTime.parse('${json['due_on']}'),
    note: (json['note'] as String?)?.trim(),
    doctorName: (json['doctor_name'] as String?)?.trim(),
    providerName: (json['provider_name'] as String?)?.trim(),
    bookedAppointmentId: json['booked_appointment_id'] as String?,
    bookedStartsAt: (json['booked_starts_at'] as String?)?.trim(),
    branchTimezone: (json['branch_timezone'] as String?)?.trim(),
  );

  final String id;

  /// `pending` until the clinic books the visit, then `booked`.
  final String state;

  /// The day the doctor named, as a plain date.
  final DateTime dueOn;
  final String? note;
  final String? doctorName;
  final String? providerName;
  final String? bookedAppointmentId;

  /// The booked visit's instant, as the API wrote it (UTC, no zone suffix).
  final String? bookedStartsAt;

  /// The zone of the branch the visit was booked at.
  final String? branchTimezone;

  bool get isBooked => state == 'booked';

  /// The booked visit's hour on the branch's clock, not the phone's.
  ///
  /// A patient reading this from another country must see the hour they have to
  /// be at the clinic, so the API's `branch_timezone` decides the clock.
  DateTime? get bookedInBranch {
    final String? raw = bookedStartsAt;
    if (raw == null || raw.isEmpty) {
      return null;
    }
    return parseApiInstantIn(raw, branchTimezone);
  }
}
