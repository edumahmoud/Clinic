/// One appointment, as `GET /me/appointments` returns it.
class Appointment {
  const Appointment({
    required this.id,
    required this.providerId,
    required this.branchId,
    required this.doctorProfileId,
    required this.offeringId,
    required this.status,
    required this.startsAt,
    required this.endsAt,
    required this.durationMinutes,
    required this.priceMinor,
    required this.currency,
    this.bookingReference,
    this.rescheduledFromId,
    this.replacedById,
  });

  final String id;
  final String providerId;
  final String branchId;
  final String doctorProfileId;
  final String offeringId;
  final String status;
  final DateTime startsAt;
  final DateTime endsAt;
  final int durationMinutes;
  final int priceMinor;
  final String currency;
  final String? bookingReference;
  final String? rescheduledFromId;

  /// The appointment this one was moved to, when the API says. The details of a
  /// moved booking point at the new one.
  final String? replacedById;

  bool get isLive => const <String>{
    'pending_approval',
    'awaiting_payment',
    'confirmed',
    'checked_in',
  }.contains(status);

  bool get isCancelled => status.startsWith('cancelled');

  bool get isFinished => status == 'completed' || status == 'no_show';

  factory Appointment.fromJson(Map<String, dynamic> json) => Appointment(
    id: '${json['id']}',
    providerId: '${json['provider_id']}',
    branchId: '${json['branch_id']}',
    doctorProfileId: '${json['doctor_profile_id']}',
    offeringId: '${json['offering_id']}',
    status: '${json['status']}',
    startsAt: DateTime.parse('${json['starts_at']}').toLocal(),
    endsAt: DateTime.parse('${json['ends_at']}').toLocal(),
    durationMinutes: int.tryParse('${json['duration_minutes']}') ?? 0,
    priceMinor: int.tryParse('${json['price_minor']}') ?? 0,
    currency: (json['currency'] as String?) ?? '',
    bookingReference: json['booking_reference'] as String?,
    rescheduledFromId: json['rescheduled_from_id'] as String?,
    replacedById:
        (json['replaced_by_id'] as String?) ??
        (json['rescheduled_to_id'] as String?),
  );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'provider_id': providerId,
    'branch_id': branchId,
    'doctor_profile_id': doctorProfileId,
    'offering_id': offeringId,
    'status': status,
    'starts_at': startsAt.toUtc().toIso8601String(),
    'ends_at': endsAt.toUtc().toIso8601String(),
    'duration_minutes': durationMinutes,
    'price_minor': priceMinor,
    'currency': currency,
    'booking_reference': bookingReference,
    'rescheduled_from_id': rescheduledFromId,
    if (replacedById != null) 'replaced_by_id': replacedById,
  };
}

/// What `POST /appointments` answers: the new appointment's id and reference,
/// or the reason the booking was refused.
class BookingOutcome {
  const BookingOutcome({
    required this.status,
    this.appointmentId,
    this.reference,
    this.reason,
    this.replayed = false,
  });

  final String status;
  final String? appointmentId;
  final String? reference;
  final String? reason;
  final bool replayed;

  factory BookingOutcome.fromJson(Map<String, dynamic> json) => BookingOutcome(
    status: '${json['status']}',
    appointmentId: json['appointment_id'] == null
        ? null
        : '${json['appointment_id']}',
    reference: json['booking_reference'] as String?,
    reason: json['reason'] as String?,
    replayed: json['replayed'] == true,
  );
}

/// The clinical note of one visit: the original plus every correction.
class MedicalRecord {
  const MedicalRecord({required this.appointmentId, required this.entries});

  final String appointmentId;
  final List<MedicalRecordEntry> entries;

  MedicalRecordEntry? get current => entries.isEmpty ? null : entries.last;

  int get corrections => entries.length > 1 ? entries.length - 1 : 0;

  factory MedicalRecord.fromJson(Map<String, dynamic> json) {
    final raw = json['records'];
    final entries = <MedicalRecordEntry>[];
    if (raw is List) {
      for (final item in raw) {
        if (item is Map<String, dynamic>) {
          entries.add(MedicalRecordEntry.fromJson(item));
        }
      }
    }
    final current = json['current'];
    if (entries.isEmpty && current is Map<String, dynamic>) {
      entries.add(MedicalRecordEntry.fromJson(current));
    }
    return MedicalRecord(
      appointmentId: '${json['appointment_id']}',
      entries: entries,
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'appointment_id': appointmentId,
    'records': entries.map((entry) => entry.toJson()).toList(),
  };
}

class MedicalRecordEntry {
  const MedicalRecordEntry({
    required this.id,
    this.diagnosis,
    this.notes,
    this.createdAt,
    this.correctsRecordId,
  });

  final String id;
  final String? diagnosis;
  final String? notes;
  final DateTime? createdAt;
  final String? correctsRecordId;

  factory MedicalRecordEntry.fromJson(Map<String, dynamic> json) =>
      MedicalRecordEntry(
        id: '${json['id']}',
        diagnosis: json['diagnosis'] as String?,
        notes: json['notes'] as String?,
        createdAt: DateTime.tryParse('${json['created_at'] ?? ''}'),
        correctsRecordId: json['corrects_record_id'] == null
            ? null
            : '${json['corrects_record_id']}',
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'diagnosis': diagnosis,
    'notes': notes,
    'created_at': createdAt?.toIso8601String(),
    'corrects_record_id': correctsRecordId,
  };
}
