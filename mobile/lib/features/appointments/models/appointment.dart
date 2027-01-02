import '../../../core/time.dart';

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
    this.branchTimezone,
    required this.endsAt,
    required this.durationMinutes,
    required this.priceMinor,
    required this.currency,
    this.bookingReference,
    this.rescheduledFromId,
    this.replacedById,
    this.rescheduledTo,
    this.previousStartsAt,
    this.reason,
    this.graceMinutes,
    this.doctorName,
    this.doctorSpecialty,
    this.doctorPhotoUrl,
    this.cancelDeadline,
    this.hasMedicalRecord,
    this.cancelReason,
    this.cancelReasonNote,
    this.cancelReasonNoteAr,
    this.cancelReasonNoteEn,
    this.cancelledAt,
    this.paymentStatus,
    this.confirmationState = 'booked',
    this.followUp,
  });

  final String id;
  final String providerId;
  final String branchId;
  final String doctorProfileId;
  final String offeringId;
  final String status;

  /// The day the doctor asked the patient to come back, when he did.
  final FollowUp? followUp;

  /// The confirmation call's own state: booked, confirmed, not_confirmed or
  /// cancelled. It is what the patient reads about a visit that has not
  /// happened yet - the status above is the booking's life inside the clinic.
  final String confirmationState;
  final DateTime startsAt;

  /// The branch's own zone, sent beside the instant: a phone in another country
  /// reads the clinic's hour, not its own.
  final String? branchTimezone;
  final DateTime endsAt;
  final int durationMinutes;
  /// What the visit costs, in minor units. Null when the centre has not priced it
  /// yet - and null is not zero: a card that printed ٠ ج.م for an unpriced visit
  /// told the patient a filling was free.
  final int? priceMinor;
  final String currency;
  final String? bookingReference;
  final String? rescheduledFromId;

  /// The appointment this one was moved to, when the API says. The details of a
  /// moved booking point at the new one.
  final String? replacedById;

  /// The moment the reception moved this booking to, and why. Null when the
  /// booking was never moved.
  final DateTime? rescheduledTo;

  /// The time the visit came from, when the centre or the patient moved it. The card
  /// draws the new time as the thing to read and this one struck through beneath it,
  /// and it says nothing at all when the API does not send it.
  final DateTime? previousStartsAt;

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

  /// Why the booking ended: `doctor_apology`, `patient_cancelled`,
  /// `clinic_cancelled`, or null when it was never cancelled.
  final String? cancelReason;

  /// The centre's own sentence about the cancellation, written server-side. It
  /// is shown as it arrives: the app does not rewrite the clinic's words.
  final String? cancelReasonNote;
  final String? cancelReasonNoteAr;
  final String? cancelReasonNoteEn;

  /// The centre's sentence in the language the screen is in. The API writes
  /// both, and the app picks one instead of translating the clinic's words.
  String? cancelNote(String languageCode) {
    final en = (cancelReasonNoteEn ?? '').trim();
    final ar = (cancelReasonNoteAr ?? cancelReasonNote ?? '').trim();
    if (languageCode == 'en') {
      return en.isNotEmpty ? en : (ar.isNotEmpty ? ar : null);
    }
    return ar.isNotEmpty ? ar : (en.isNotEmpty ? en : null);
  }
  final DateTime? cancelledAt;

  /// `void` means nothing is owed on this booking, and no amount is shown at
  /// all. Any other value leaves the price where it was.
  final String? paymentStatus;

  /// The doctor apologised, so the visit was taken from the patient through no
  /// fault of theirs.
  bool get isDoctorApology => cancelReason == 'doctor_apology';

  /// Nothing is owed on this booking.
  bool get nothingDue => paymentStatus == 'void';

  bool get isLive => const <String>{
    'pending_approval',
    'awaiting_payment',
    'confirmed',
    'checked_in',
  }.contains(status);

  /// Whether the app still offers to move or end this booking.
  ///
  /// Up to the moment the patient walks in, the two buttons make sense: the visit
  /// can be moved to another slot or let go. From check-in on, the visit is in the
  /// building and it is the desk's to end - the app stops offering what the server
  /// would refuse, and the status line alone says where the visit stands.
  bool get canChangeOrCancel => const <String>{
    'pending_approval',
    'awaiting_payment',
    'confirmed',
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
    followUp: json['follow_up'] == null
        ? null
        : FollowUp.fromJson(
            (json['follow_up'] as Map<Object?, Object?>).cast<String, dynamic>(),
          ),
    branchTimezone: (json['branch_timezone'] as String?)?.trim(),
    startsAt: parseApiInstantIn(
      '${json['starts_at']}',
      (json['branch_timezone'] as String?)?.trim(),
    ),
    endsAt: parseApiInstantIn(
      '${json['ends_at']}',
      (json['branch_timezone'] as String?)?.trim(),
    ),
    durationMinutes: int.tryParse('${json['duration_minutes']}') ?? 0,
    priceMinor: int.tryParse('${json['price_minor'] ?? ''}'),
    currency: (json['currency'] as String?) ?? '',
    bookingReference: json['booking_reference'] as String?,
    rescheduledFromId: json['rescheduled_from_id'] as String?,
    replacedById:
        (json['replaced_by_id'] as String?) ??
        (json['rescheduled_to_id'] as String?),
    rescheduledTo: tryParseApiInstant(
      '${json['rescheduled_at'] ?? json['rescheduled_to_at'] ?? json['moved_to_at'] ?? ''}',
    ),
    previousStartsAt: tryParseApiInstant('${json['previous_starts_at'] ?? ''}'),
    cancelDeadline: tryParseApiInstant(
      '${json['reschedule_deadline_at'] ?? json['cancellation_deadline_at'] ?? ''}',
    ),
    hasMedicalRecord: json['has_medical_record'] is bool
        ? json['has_medical_record'] as bool
        : null,
    cancelReason: (json['cancel_reason'] as String?)?.trim(),
    cancelReasonNote: (json['cancel_reason_note'] as String?)?.trim(),
    cancelReasonNoteAr: (json['cancel_reason_note_ar'] as String?)?.trim(),
    cancelReasonNoteEn: (json['cancel_reason_note_en'] as String?)?.trim(),
    cancelledAt: tryParseApiInstant('${json['cancelled_at']}'),
    paymentStatus: (json['payment_status'] as String?)?.trim(),
    confirmationState:
        ((json['confirmation_state'] as String?) ?? '').trim().isEmpty
        ? 'booked'
        : (json['confirmation_state'] as String).trim(),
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
    if (followUp != null) 'follow_up': followUp!.toJson(),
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
    this.kind = 'other',
  });

  final String id;
  final String filename;
  final String mimeType;
  final int byteSize;
  final DateTime? createdAt;
  final String? downloadUrl;

  /// What the file is: imaging, lab, report or other. An API older than the
  /// column sends nothing, and every file then reads as "other".
  final String kind;

  /// The word the patient reads above the file.
  String get kindKey => switch (kind) {
    'imaging' => 'record.attachmentKind.imaging',
    'lab' => 'record.attachmentKind.lab',
    'report' => 'record.attachmentKind.report',
    _ => 'record.attachmentKind.other',
  };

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
        kind: json['kind'] is String ? json['kind'] as String : 'other',
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'filename': filename,
    'mime_type': mimeType,
    'byte_size': byteSize,
    'created_at': createdAt?.toIso8601String(),
    'download_url': downloadUrl,
    'kind': kind,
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

/// One bookable time the API offers in place of a cancelled visit.
class AlternativeSlot {
  const AlternativeSlot({
    required this.slotId,
    required this.startsAt,
    this.offeringId,
    this.doctorProfileId,
    this.doctorName,
    this.doctorSpecialty,
    this.doctorPhotoUrl,
    this.branchId,
    this.branchName,
    this.serviceName,
    this.priceMinor = 0,
    this.currency = 'EGP',
  });

  final String slotId;
  final DateTime startsAt;
  final String? offeringId;
  final String? doctorProfileId;
  final String? doctorName;
  final String? doctorSpecialty;
  final String? doctorPhotoUrl;
  final String? branchId;
  final String? branchName;
  final String? serviceName;
  final int priceMinor;
  final String currency;

  factory AlternativeSlot.fromJson(Map<String, dynamic> json) =>
      AlternativeSlot(
        slotId: '${json['slot_id'] ?? json['id'] ?? ''}',
        startsAt: parseApiInstantIn(
          '${json['starts_at']}',
          (json['branch_timezone'] as String?)?.trim(),
        ),
        offeringId: (json['offering_id'] as String?)?.trim(),
        doctorProfileId: (json['doctor_profile_id'] as String?)?.trim(),
        doctorName: (json['doctor_name'] as String?)?.trim(),
        doctorSpecialty: (json['doctor_specialty'] as String?)?.trim(),
        doctorPhotoUrl: (json['doctor_photo_url'] as String?)?.trim(),
        branchId: (json['branch_id'] as String?)?.trim(),
        branchName: (json['branch_name'] as String?)?.trim(),
        serviceName: (json['service_name'] as String?)?.trim(),
        priceMinor: json['price_minor'] is int
            ? json['price_minor'] as int
            : int.tryParse('${json['price_minor'] ?? ''}') ?? 0,
        currency: (json['currency'] as String?)?.trim() ?? 'EGP',
      );
}

/// The two lists the API sends in place of a cancelled visit: the same doctor,
/// and another one for the same service.
class AppointmentAlternatives {
  const AppointmentAlternatives({
    required this.sameDoctor,
    required this.otherDoctor,
  });

  final List<AlternativeSlot> sameDoctor;
  final List<AlternativeSlot> otherDoctor;

  bool get isEmpty => sameDoctor.isEmpty && otherDoctor.isEmpty;

  factory AppointmentAlternatives.fromJson(Map<String, dynamic> json) {
    List<AlternativeSlot> read(String key) {
      final Object? raw = json[key];
      if (raw is! List) {
        return const <AlternativeSlot>[];
      }
      return raw
          .whereType<Map<String, dynamic>>()
          .map(AlternativeSlot.fromJson)
          .toList(growable: false);
    }

    return AppointmentAlternatives(
      sameDoctor: read('same_doctor'),
      otherDoctor: read('other_doctor'),
    );
  }
}

/// What the booking's money says on screen.
///
/// `void` is the one that changes the shape of the page: nothing is owed, so no
/// amount is shown at all. `paid` and `refunded` replace the figure with a word;
/// anything else leaves the price where it is.
enum PaymentTone { amount, paid, refunded, voided }

PaymentTone paymentToneOf(String? status) {
  switch ((status ?? '').trim()) {
    case 'paid':
      return PaymentTone.paid;
    case 'refunded':
      return PaymentTone.refunded;
    case 'void':
      return PaymentTone.voided;
    default:
      return PaymentTone.amount;
  }
}

/// What a visit costs, as the centre recorded it.
///
/// The API sends the amount owed and the state the money is in. It does not
/// send how much has been taken so far, so the app shows what it was given and
/// never works a remainder out for itself.
class PaymentObligation {
  const PaymentObligation({
    required this.id,
    required this.amountMinor,
    required this.currency,
    required this.state,
    this.paidMinor = 0,
    this.remainingMinor = 0,
    this.planItemId,
    this.collectionPolicy,
  });

  final String id;
  final int amountMinor;
  final String currency;

  /// `unpaid`, `partially_paid`, `paid`, `refunded` or `void`.
  final String state;
  final String? collectionPolicy;

  /// What has been taken, and what is still owed: the ledger's own numbers, never
  /// worked out here.
  final int paidMinor;
  final int remainingMinor;

  /// The plan item this money belongs to, when it belongs to one.
  final String? planItemId;

  bool get isPaid => state == 'paid';
  bool get isVoid => state == 'void';
  bool get isRefunded => state == 'refunded';

  factory PaymentObligation.fromJson(Map<String, dynamic> json) =>
      PaymentObligation(
        id: '${json['id']}',
        amountMinor: json['amount_minor'] is int
            ? json['amount_minor'] as int
            : int.tryParse('${json['amount_minor'] ?? ''}') ?? 0,
        currency: (json['currency'] as String?)?.trim() ?? 'EGP',
        state: (json['state'] as String?)?.trim() ?? 'unpaid',
        collectionPolicy: (json['collection_policy'] as String?)?.trim(),
        paidMinor: json['paid_minor'] is int
            ? json['paid_minor'] as int
            : int.tryParse('${json['paid_minor'] ?? ''}') ?? 0,
        remainingMinor: json['remaining_minor'] is int
            ? json['remaining_minor'] as int
            : int.tryParse('${json['remaining_minor'] ?? ''}') ?? 0,
        planItemId: json['plan_item_id'] == null
            ? null
            : '${json['plan_item_id']}',
      );
}

/// The doctor's plan for a patient: the work planned, what it costs, and the
/// visits booked against it.
class TreatmentPlan {
  const TreatmentPlan({
    required this.id,
    required this.status,
    this.openedAt,
    this.notes,
    this.doctorName,
    this.branchName,
    this.items = const <TreatmentPlanItem>[],
  });

  final String id;

  /// `draft`, `active`, `completed` or `cancelled`.
  final String status;
  final DateTime? openedAt;
  final String? notes;
  final String? doctorName;
  final String? branchName;
  final List<TreatmentPlanItem> items;

  int get sessions => items.fold<int>(
    0,
    (int sum, TreatmentPlanItem item) => sum + item.sessions,
  );

  factory TreatmentPlan.fromJson(Map<String, dynamic> json) => TreatmentPlan(
    id: '${json['id']}',
    status: '${json['status'] ?? 'active'}',
    openedAt: DateTime.tryParse('${json['opened_at'] ?? ''}')?.toLocal(),
    notes: (json['notes'] as String?)?.trim(),
    doctorName: (json['doctor_name'] as String?)?.trim(),
    branchName: (json['branch_name'] as String?)?.trim(),
    items: json['items'] is List
        ? (json['items'] as List<dynamic>)
              .whereType<Map<String, dynamic>>()
              .map(TreatmentPlanItem.fromJson)
              .toList(growable: false)
        : const <TreatmentPlanItem>[],
  );
}

/// One item of the plan: the unit of work, and the unit of sale.
class TreatmentPlanItem {
  const TreatmentPlanItem({
    required this.id,
    required this.serviceName,
    this.serviceNameEn,
    this.toothArea,
    this.priceMinor = 0,
    this.currency = 'EGP',
    this.sessions = 1,
    this.status = 'planned',
    this.visits = const <PlanVisit>[],
    this.obligation,
  });

  final String id;
  final String serviceName;
  final String? serviceNameEn;

  /// A tooth number, a quadrant, or a sentence: the doctor's own words.
  final String? toothArea;
  final int priceMinor;
  final String currency;
  final int sessions;

  /// `planned`, `in_progress`, `completed` or `cancelled`.
  final String status;
  final List<PlanVisit> visits;
  final PaymentObligation? obligation;

  String name(String languageCode) {
    final en = (serviceNameEn ?? '').trim();
    if (languageCode == 'en' && en.isNotEmpty) {
      return en;
    }
    return serviceName;
  }

  factory TreatmentPlanItem.fromJson(Map<String, dynamic> json) =>
      TreatmentPlanItem(
        id: '${json['id']}',
        serviceName: (json['service_name'] as String?)?.trim() ?? '',
        serviceNameEn: (json['service_name_en'] as String?)?.trim(),
        toothArea: (json['tooth_area'] as String?)?.trim(),
        priceMinor: json['price_minor'] is int
            ? json['price_minor'] as int
            : int.tryParse('${json['price_minor'] ?? ''}') ?? 0,
        currency: (json['currency'] as String?)?.trim() ?? 'EGP',
        sessions: json['sessions'] is int
            ? json['sessions'] as int
            : int.tryParse('${json['sessions'] ?? ''}') ?? 1,
        status: '${json['status'] ?? 'planned'}',
        visits: json['appointments'] is List
            ? (json['appointments'] as List<dynamic>)
                  .whereType<Map<String, dynamic>>()
                  .map(PlanVisit.fromJson)
                  .toList(growable: false)
            : const <PlanVisit>[],
        obligation: json['obligation'] is Map<String, dynamic>
            ? PaymentObligation.fromJson(
                json['obligation'] as Map<String, dynamic>,
              )
            : null,
      );
}

/// One visit booked against a plan item.
class PlanVisit {
  const PlanVisit({required this.id, required this.startsAt, this.status});

  final String id;
  final DateTime startsAt;
  final String? status;

  factory PlanVisit.fromJson(Map<String, dynamic> json) => PlanVisit(
    id: '${json['id']}',
    startsAt: parseApiInstantIn(
      '${json['starts_at']}',
      (json['branch_timezone'] as String?)?.trim(),
    ),
    status: (json['status'] as String?)?.trim(),
  );
}

/// The day the doctor asked the patient to come back, and the words he said it in.
///
/// The day is the clinic's, so it arrives as a date with no clock on it: a
/// follow-up is a day, not a time, and a timezone added to it would move the day.
class FollowUp {
  const FollowUp({required this.dueOn, required this.state, this.note});

  factory FollowUp.fromJson(Map<String, dynamic> json) => FollowUp(
    dueOn: DateTime.parse('${json['due_on']}'),
    state: '${json['state']}',
    note: (json['note'] as String?)?.trim(),
  );

  final DateTime dueOn;
  final String state;
  final String? note;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'due_on':
        '${dueOn.year.toString().padLeft(4, '0')}-'
        '${dueOn.month.toString().padLeft(2, '0')}-'
        '${dueOn.day.toString().padLeft(2, '0')}',
    'state': state,
    if (note != null) 'note': note,
  };
}
