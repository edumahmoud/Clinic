import '../../appointments/models/appointment.dart';
import '../../appointments/models/prescription.dart';

/// The patient's medical file, as `GET /me/medical-file` answers it.
///
/// The API already answers the whole file in one call: the four facts the patient
/// keeps, and every visit behind them with its notes, its prescription and its
/// files. This is that answer as a value - nothing is filtered out here, because a
/// visit the doctor has not written up yet is still a visit the patient had.
class MedicalFile {
  const MedicalFile({this.profile, this.visits = const <MedicalFileVisit>[]});

  final MedicalProfile? profile;
  final List<MedicalFileVisit> visits;

  factory MedicalFile.fromJson(Map<String, dynamic> json) {
    final rawProfile = json['profile'];
    final rawVisits = json['visits'];
    final visits = <MedicalFileVisit>[];
    if (rawVisits is List) {
      for (final item in rawVisits) {
        if (item is Map<String, dynamic>) {
          visits.add(MedicalFileVisit.fromJson(item));
        }
      }
    }
    // Newest first, which is how a patient reads their history: the visit they are
    // recovering from sits above the one from last year.
    visits.sort((MedicalFileVisit a, MedicalFileVisit b) {
      final DateTime? left = a.startsAt;
      final DateTime? right = b.startsAt;
      if (left == null && right == null) {
        return 0;
      }
      if (left == null) {
        return 1;
      }
      if (right == null) {
        return -1;
      }
      return right.compareTo(left);
    });

    return MedicalFile(
      profile: rawProfile is Map<String, dynamic>
          ? MedicalProfile.fromJson(rawProfile)
          : null,
      visits: visits,
    );
  }
}

/// The four facts, exactly as the API names them.
class MedicalProfile {
  const MedicalProfile({
    this.bloodType,
    this.allergies = const <String>[],
    this.medications = const <String>[],
    this.chronicConditions = const <String>[],
    this.emergencyContactName,
    this.emergencyContactPhone,
  });

  final String? bloodType;
  final List<String> allergies;
  final List<String> medications;
  final List<String> chronicConditions;
  final String? emergencyContactName;
  final String? emergencyContactPhone;

  bool get isEmpty =>
      (bloodType ?? '').trim().isEmpty &&
      allergies.isEmpty &&
      medications.isEmpty &&
      chronicConditions.isEmpty;

  factory MedicalProfile.fromJson(Map<String, dynamic> json) => MedicalProfile(
    bloodType: (json['blood_group'] as String?)?.trim(),
    allergies: _strings(json['allergies']),
    medications: _strings(json['current_medications']),
    chronicConditions: _strings(json['chronic_conditions']),
    emergencyContactName: (json['emergency_contact_name'] as String?)?.trim(),
    emergencyContactPhone: (json['emergency_contact_phone'] as String?)?.trim(),
  );

  static List<String> _strings(Object? value) {
    if (value is! List) {
      return const <String>[];
    }
    return value
        .whereType<String>()
        .map((String one) => one.trim())
        .where((String one) => one.isNotEmpty)
        .toList(growable: false);
  }
}

/// One visit in the file: when, with whom, what was written, what was prescribed.
class MedicalFileVisit {
  const MedicalFileVisit({
    required this.appointmentId,
    this.startsAt,
    this.status = '',
    this.doctorName,
    this.records = const <MedicalRecordEntry>[],
    this.attachments = const <MedicalRecordAttachment>[],
    this.prescriptions = const <Prescription>[],
  });

  final String appointmentId;
  final DateTime? startsAt;
  final String status;
  final String? doctorName;

  /// The notes written on this visit, oldest first; the last one is current.
  final List<MedicalRecordEntry> records;

  /// Every file attached to any of this visit's notes.
  final List<MedicalRecordAttachment> attachments;

  /// The prescriptions this visit produced, in the order the API sent them.
  final List<Prescription> prescriptions;

  MedicalRecordEntry? get currentNote =>
      records.isEmpty ? null : records.last;

  /// Whether anything was written down for this visit at all.
  bool get hasNote =>
      records.any((MedicalRecordEntry one) => (one.notes ?? '').trim().isNotEmpty);

  factory MedicalFileVisit.fromJson(Map<String, dynamic> json) {
    final records = <MedicalRecordEntry>[];
    final attachments = <MedicalRecordAttachment>[];
    final rawRecords = json['records'];
    if (rawRecords is List) {
      for (final item in rawRecords) {
        if (item is! Map<String, dynamic>) {
          continue;
        }
        records.add(MedicalRecordEntry.fromJson(item));
        final rawAttachments = item['attachments'];
        if (rawAttachments is List) {
          for (final file in rawAttachments) {
            if (file is Map<String, dynamic>) {
              attachments.add(MedicalRecordAttachment.fromJson(file));
            }
          }
        }
      }
    }

    final prescriptions = <Prescription>[];
    final rawScripts = json['prescriptions'];
    if (rawScripts is List) {
      for (final item in rawScripts) {
        if (item is Map<String, dynamic>) {
          prescriptions.add(Prescription.fromJson(item));
        }
      }
    }

    return MedicalFileVisit(
      appointmentId: '${json['appointment_id'] ?? ''}',
      startsAt: DateTime.tryParse('${json['starts_at'] ?? ''}'),
      status: '${json['status'] ?? ''}',
      doctorName: (json['doctor_name'] as String?)?.trim(),
      records: records,
      attachments: attachments,
      prescriptions: prescriptions,
    );
  }
}
