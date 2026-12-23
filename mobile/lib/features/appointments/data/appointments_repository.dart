import 'dart:math';

import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/storage/cache_store.dart';
import '../../marketplace/data/marketplace_repository.dart' show Cached;
import '../models/appointment.dart';

/// The patient's own appointments and the clinical notes that come with them.
class AppointmentsRepository {
  AppointmentsRepository(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  /// `scope=upcoming` is what the API calls the future; anything else is history.
  Future<Cached<List<Appointment>>> list({bool past = false}) async {
    final key = past ? 'appointments.past' : 'appointments.upcoming';
    try {
      final json = await _api.get(
        '/me/appointments',
        query: <String, String>{
          'scope': past ? 'past' : 'upcoming',
          'per_page': '50',
        },
      );
      final list = _mapList(json['data']).map(Appointment.fromJson).toList();
      await _cache.put(key, list.map((item) => item.toJson()).toList());
      return Cached<List<Appointment>>(list);
    } on ApiException catch (error) {
      if (!error.isNetwork) {
        rethrow;
      }
      final entry = await _cache.read(key);
      final data = entry?.data;
      if (data is List) {
        return Cached<List<Appointment>>(
          data
              .whereType<Map<String, dynamic>>()
              .map(Appointment.fromJson)
              .toList(),
          storedAt: entry!.storedAt,
        );
      }
      rethrow;
    }
  }

  Future<Appointment> show(String appointmentId) async {
    final json = await _api.get('/me/appointments/$appointmentId');
    return Appointment.fromJson(json['appointment'] as Map<String, dynamic>);
  }

  /// `POST /appointments` with an `Idempotency-Key`, so a retry after a dropped
  /// connection returns the same booking instead of taking a second slot.
  Future<BookingOutcome> book({
    required String slotId,
    required String patientId,
    required String idempotencyKey,
  }) async {
    final json = await _api.post(
      '/appointments',
      body: <String, String>{'slot_id': slotId, 'patient_id': patientId},
      headers: <String, String>{'Idempotency-Key': idempotencyKey},
    );
    return BookingOutcome.fromJson(json);
  }

  Future<BookingOutcome> cancel(String appointmentId, {String? reason}) async {
    final json = await _api.post(
      '/appointments/$appointmentId/cancel',
      body: <String, String>{
        if (reason != null && reason.isNotEmpty) 'reason': reason,
      },
    );
    return BookingOutcome.fromJson(json);
  }

  Future<BookingOutcome> reschedule(String appointmentId, String slotId) async {
    final json = await _api.post(
      '/appointments/$appointmentId/reschedule',
      body: <String, String>{'slot_id': slotId},
    );
    return BookingOutcome.fromJson(json);
  }

  /// The note of one visit, or null when the doctor has not written it yet (the
  /// API answers 404 `medical_record_not_found`).
  Future<MedicalRecord?> record(String appointmentId) async {
    try {
      final json = await _api.get(
        '/me/appointments/$appointmentId/medical-record',
      );
      return MedicalRecord.fromJson(json);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return null;
      }
      rethrow;
    }
  }

  /// The files attached to a visit's note. An appointment with no note yet
  /// answers 404 rather than an empty list, and that is not an error.
  Future<List<MedicalRecordAttachment>> attachments(String appointmentId) async {
    try {
      final json = await _api.get(
        '/me/appointments/$appointmentId/medical-record/attachments',
      );
      final raw = json['data'];
      if (raw is! List) {
        return const <MedicalRecordAttachment>[];
      }
      return raw
          .whereType<Map<String, dynamic>>()
          .map(MedicalRecordAttachment.fromJson)
          .toList(growable: false);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return const <MedicalRecordAttachment>[];
      }
      rethrow;
    }
  }

  /// What the doctor ordered for a visit: tests, imaging, procedures. The API
  /// answers with the visit's own list, and a visit with none is an empty one.
  Future<List<MedicalOrder>> orders(String appointmentId) async {
    try {
      final json = await _api.get('/me/appointments/$appointmentId/orders');
      final raw = json['data'] ?? json['orders'] ?? json;
      if (raw is! List) {
        return const <MedicalOrder>[];
      }
      return raw
          .whereType<Map<String, dynamic>>()
          .map(MedicalOrder.fromJson)
          .toList(growable: false);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return const <MedicalOrder>[];
      }
      rethrow;
    }
  }

  /// The times the API offers in place of a cancelled visit. Both lists are
  /// empty when the centre has nothing to offer, which is not an error.
  Future<AppointmentAlternatives> alternatives(String appointmentId) async {
    final json = await _api.get(
      '/me/appointments/$appointmentId/alternatives',
    );
    return AppointmentAlternatives.fromJson(json);
  }

  /// What this visit costs, as the centre recorded it. A visit with no
  /// obligation answers 404, which is not a failure: the price on the booking
  /// is all there is to say.
  Future<PaymentObligation?> obligation(String appointmentId) async {
    try {
      final json = await _api.get(
        '/me/appointments/$appointmentId/obligation',
      );
      final raw = json['obligation'];
      if (raw is! Map<String, dynamic>) {
        return null;
      }
      return PaymentObligation.fromJson(raw);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return null;
      }
      rethrow;
    }
  }

  /// The patient's complete longitudinal medical file.
  Future<Map<String, dynamic>> medicalFile() => _api.get('/me/medical-file');

  Future<void> updateMedicalProfile(Map<String, dynamic> profile) async {
    await _api.put('/me/medical-file/profile', body: profile);
  }

  /// Resolve a doctor's public centre code and verified licence before consent.
  Future<Map<String, dynamic>> previewMedicalFileConsent({
    required String providerCode,
    required String doctorLicense,
  }) async {
    final json = await _api.post(
      '/me/medical-file/consents/preview',
      body: <String, String>{
        'provider_code': providerCode,
        'doctor_license': doctorLicense,
      },
    );
    final preview = json['preview'];
    return preview is Map<String, dynamic> ? preview : <String, dynamic>{};
  }

  Future<List<Map<String, dynamic>>> medicalFileConsents() async {
    final json = await _api.get('/me/medical-file/consents');
    final raw = json['data'];
    if (raw is! List) return const <Map<String, dynamic>>[];
    return raw.whereType<Map<String, dynamic>>().toList(growable: false);
  }

  Future<Map<String, dynamic>> grantMedicalFileConsent({
    required String providerId,
    required String doctorUserId,
    required String purpose,
  }) async {
    final json = await _api.post(
      '/me/medical-file/consents',
      body: <String, String>{
        'provider_id': providerId,
        'doctor_user_id': doctorUserId,
        'purpose': purpose,
      },
    );
    final consent = json['consent'];
    return consent is Map<String, dynamic> ? consent : <String, dynamic>{};
  }

  Future<void> revokeMedicalFileConsent(String consentId) async {
    await _api.delete('/me/medical-file/consents/$consentId');
  }

  /// The patient's own treatment plans: what the doctor planned, the visits
  /// booked against it, and what each item costs and still owes.
  Future<List<TreatmentPlan>> treatmentPlans() async {
    final json = await _api.get('/me/treatment-plans');
    final raw = json['data'];
    if (raw is! List) {
      return const <TreatmentPlan>[];
    }
    return raw
        .whereType<Map<String, dynamic>>()
        .map(TreatmentPlan.fromJson)
        .toList(growable: false);
  }

  List<Map<String, dynamic>> _mapList(Object? value) {
    if (value is! List) {
      return const <Map<String, dynamic>>[];
    }
    return value.whereType<Map<String, dynamic>>().toList(growable: false);
  }
}

/// A key for one booking attempt. It stays the same across retries of that
/// attempt and changes for a new one.
class IdempotencyKeys {
  IdempotencyKeys([Random? random]) : _random = random ?? Random.secure();

  final Random _random;

  String next() {
    final stamp = DateTime.now().microsecondsSinceEpoch.toRadixString(36);
    final tail = List<String>.generate(
      12,
      (_) => _random.nextInt(36).toRadixString(36),
    ).join();
    return 'mobile-$stamp-$tail';
  }
}
