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
    this.rescheduledTo,
    this.reason,
    this.graceMinutes,
    this.doctorName,
    this.doctorSpecialty,
    this.doctorPhotoUrl,
    this.cancelDeadline,
    this.hasMedicalRecord,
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

  /// The moment the reception moved this booking to, and why. Null when the
  /// booking was never moved.
  final DateTime? rescheduledTo;

  /// What the centre wrote about the move or the cancellation.
  final String? reason;

  /// How long after the new time the booking survives before it is dropped.
  /// Null when the API does not say, and the screen says fifteen minutes, which
  /// is the centre's rule.
  final int? graceMinutes;

  /// The doctor, as the appointment itself names them: the API sends the name,
  /// the specialty and the picture with the booking, so the card does not have
  /// to wait for the catalogue to draw a face.
  final String? doctorName;
  final String? doctorSpecialty;
  final String? doctorPhotoUrl;

  /// The last moment the API says this booking can be cancelled. Null when it
  /// does not say, and the screen then states the rule without a time of its
  /// own: the app never works the deadline out for itself.
  final DateTime? cancelDeadline;

  /// Whether this visit already has a clinical note, as the API reports it. Null
  /// on a deployment that does not send the flag, and then the note is asked
  /// for once instead.
  final bool? hasMedicalRecord;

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
    rescheduledTo: DateTime.tryParse(
      '${json['rescheduled_at'] ?? json['rescheduled_to_at'] ?? json['moved_to_at'] ?? ''}',
    )?.toLocal(),
    cancelDeadline: DateTime.tryParse(
      '${json['reschedule_deadline_at'] ?? json['cancellation_deadline_at'] ?? ''}',
    )?.toLocal(),
    hasMedicalRecord: json['has_medical_record'] is bool
        ? json['has_medical_record'] as bool
        : null,
    reason:
        (json['reschedule_reason'] as String?) ??
        (json['cancellation_reason'] as String?) ??
        (json['reason'] as String?),
    graceMinutes: int.tryParse(
      '${json['grace_minutes'] ?? json['no_show_grace_minutes'] ?? ''}',
    ),
    doctorName: (json['doctor_name'] as String?)?.trim(),
    doctorSpecialty: (json['doctor_specialty'] as String?)?.trim(),
    doctorPhotoUrl: _firstText(json, <String>[
      'doctor_photo_url',
      'doctor_avatar_url',
    ]),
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
    if (rescheduledTo != null)
      'rescheduled_to_at': rescheduledTo!.toIso8601String(),
    if (reason != null) 'reason': reason,
    if (graceMinutes != null) 'grace_minutes': graceMinutes,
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

/// One file the doctor attached to a visit's note.
///
/// The API mints a short-lived signed link per attachment rather than handing
/// out the bytes, so the app only has to open it.
class MedicalRecordAttachment {
  const MedicalRecordAttachment({
    required this.id,
    required this.filename,
    required this.mimeType,
    required this.byteSize,
    this.createdAt,
    this.downloadUrl,
  });

  final String id;
  final String filename;
  final String mimeType;
  final int byteSize;
  final DateTime? createdAt;
  final String? downloadUrl;

  bool get isImage => mimeType.startsWith('image/');
  bool get isPdf => mimeType == 'application/pdf';

  factory MedicalRecordAttachment.fromJson(Map<String, dynamic> json) =>
      MedicalRecordAttachment(
        id: '${json['id']}',
        filename: '${json['filename'] ?? ''}',
        mimeType: '${json['mime_type'] ?? ''}',
        byteSize: json['byte_size'] is int
            ? json['byte_size'] as int
            : int.tryParse('${json['byte_size'] ?? ''}') ?? 0,
        createdAt: DateTime.tryParse('${json['created_at'] ?? ''}'),
        downloadUrl: json['download_url'] == null
            ? null
            : '${json['download_url']}',
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'filename': filename,
    'mime_type': mimeType,
    'byte_size': byteSize,
    'created_at': createdAt?.toIso8601String(),
    'download_url': downloadUrl,
  };
}

/// The first of these keys that carries something worth showing.
String? _firstText(Map<String, dynamic> json, List<String> keys) {
  for (final String key in keys) {
    final Object? value = json[key];
    if (value is String && value.trim().isNotEmpty) {
      return value.trim();
    }
  }
  return null;
}

/// One thing the doctor ordered for a visit: a lab test, imaging, or a
/// procedure. The centre records it, and the patient reads it with the note.
class MedicalOrder {
  const MedicalOrder({
    required this.id,
    required this.appointmentId,
    required this.type,
    required this.title,
    this.notes,
    this.status = 'requested',
    this.createdAt,
    this.completedAt,
  });

  final String id;
  final String appointmentId;

  /// `lab`, `imaging` or `procedure`.
  final String type;
  final String title;
  final String? notes;

  /// `requested`, `completed` or `cancelled`.
  final String status;
  final DateTime? createdAt;
  final DateTime? completedAt;

  factory MedicalOrder.fromJson(Map<String, dynamic> json) => MedicalOrder(
    id: '${json['id']}',
    appointmentId: '${json['appointment_id'] ?? ''}',
    type: '${json['type'] ?? ''}',
    title: (json['title'] as String?)?.trim() ?? '',
    notes: (json['notes'] as String?)?.trim(),
    status: '${json['status'] ?? 'requested'}',
    createdAt: DateTime.tryParse('${json['created_at'] ?? ''}'),
    completedAt: DateTime.tryParse('${json['completed_at'] ?? ''}'),
  );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'appointment_id': appointmentId,
    'type': type,
    'title': title,
    'notes': notes,
    'status': status,
    'created_at': createdAt?.toIso8601String(),
    'completed_at': completedAt?.toIso8601String(),
  };
}
