/// One row of the doctor's own agenda (`GET /me/doctor/appointments`).
class DoctorAppointment {
  const DoctorAppointment({
    required this.id,
    required this.status,
    required this.startsAt,
    required this.endsAt,
    this.patientName,
    this.serviceName,
    this.branchName,
    this.bookingReference,
    this.confirmable = false,
  });

  final String id;
  final String status;
  final DateTime startsAt;
  final DateTime endsAt;
  final String? patientName;
  final String? serviceName;
  final String? branchName;
  final String? bookingReference;

  /// The server's own answer to "may this visit be confirmed now": the app shows
  /// the button from it instead of guessing the state machine.
  final bool confirmable;

  bool get canConfirm => confirmable;

  /// A no-show is a judgement the server also validates (and may refuse as too
  /// early), so the button follows the state and the 409 is shown if it refuses.
  bool get canMarkNoShow => status == 'confirmed' || status == 'checked_in';

  factory DoctorAppointment.fromJson(Map<String, dynamic> json) => DoctorAppointment(
        id: '${json['id']}',
        status: '${json['status']}',
        startsAt: DateTime.parse('${json['starts_at']}').toLocal(),
        endsAt: DateTime.parse('${json['ends_at']}').toLocal(),
        patientName: json['patient_name'] as String?,
        serviceName: (json['service_name'] ?? json['service_name_ar']) as String?,
        branchName: json['branch_name'] as String?,
        bookingReference: json['booking_reference'] as String?,
        confirmable: json['can_confirm'] == true,
      );
}

/// What the narrow confirm route accepts. It is deliberately two verbs, not the
/// general transition table: a doctor confirms arrival or records that nobody came.
enum DoctorAction {
  checkIn('check-in'),
  noShow('no-show');

  const DoctorAction(this.wire);

  final String wire;
}
