import 'dart:math';

import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/storage/cache_store.dart';
import '../../../core/refresh.dart';
import '../../marketplace/data/marketplace_repository.dart' show Cached;
import '../models/appointment.dart';
import '../models/follow_up_item.dart';
import '../models/prescription.dart';
import '../models/queue_place.dart';

/// The patient's own appointments and the clinical notes that come with them.
class AppointmentsRepository {
  AppointmentsRepository(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  /// `GET /me/follow-ups` - every follow-up the clinic asked this patient for.
  ///
  /// The patient's own token, so the list is theirs: the asks stand on their own
  /// and do not depend on the visit that wrote them still being on the books.
  Future<List<FollowUpItem>> followUps() async {
    final json = await _api.get('/me/follow-ups');
    return _mapList(json['data']).map(FollowUpItem.fromJson).toList();
  }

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

  /// Where this visit stands among the people already checked in with the same
  /// doctor today, and how long the wait is likely to be.
  Future<QueuePlace> queue(String appointmentId) async {
    final json = await _api.get('/me/appointments/$appointmentId/queue');
    return QueuePlace.fromJson(json);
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
    // A new visit is a change every list that shows visits has to hear about.
    DataRevision.changed();
    return BookingOutcome.fromJson(json);
  }

  Future<BookingOutcome> cancel(String appointmentId, {String? reason}) async {
    final json = await _api.post(
      '/appointments/$appointmentId/cancel',
      body: <String, String>{
        if (reason != null && reason.isNotEmpty) 'reason': reason,
      },
    );
    DataRevision.changed();
    return BookingOutcome.fromJson(json);
  }

  /// A move the patient asks for is a request, not a move: the centre answers it, and
  /// the visit keeps its time until somebody there agrees. The API answers 202 with the
  /// request and the visit unchanged, so there is no booking outcome to read here.
  Future<void> reschedule(String appointmentId, String slotId) async {
    await _api.post(
      '/appointments/$appointmentId/reschedule',
      body: <String, String>{'slot_id': slotId},
    );
    DataRevision.changed();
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

  /// The patient writes their own health profile. The API owns the rules; the
  /// answer is its profile, so the screen draws what was actually stored.
  Future<Map<String, dynamic>?> saveMedicalFileProfile(
    Map<String, dynamic> body,
  ) async {
    final json = await _api.put('/me/medical-file/profile', body: body);
    DataRevision.changed();
    final profile = json['profile'];
    if (profile is! Map<String, dynamic>) {
      return null;
    }
    return profile;
  }

  /// The prescription this visit produced, as the patient reads it.
  ///
  /// The API answers a chain - the original and every amendment - and `current` is the
  /// one to take: a corrected prescription is the same script, written again, not a
  /// second prescription. No prescription is not an error: it is null.
  Future<Prescription?> prescription(String appointmentId) async {
    try {
      final json = await _api.get(
        '/me/appointments/$appointmentId/prescriptions',
      );
      final current = json['current'];
      if (current is! Map<String, dynamic>) {
        return null;
      }

      return Prescription.fromJson(current);
    } on ApiException catch (error) {
      if (error.statusCode == 404) {
        return null;
      }
      rethrow;
    }
  }

  /// The profile the patient's own medical file carries: blood group,
  /// allergies, the medication they are on, and any long-standing condition.
  ///
  /// `GET /me/medical-file` is the one route that answers this for the patient
  /// themselves, and it is the same answer the provider's copy of the file is
  /// built from - so the account screen and the medical file cannot disagree.
  /// Null when the API has nothing recorded for them yet.
  Future<Map<String, dynamic>?> medicalFileProfile() async {
    final json = await medicalFile();
    final profile = json['profile'];
    if (profile is! Map<String, dynamic>) {
      return null;
    }
    return profile;
  }

  /// The whole medical file the patient is allowed to read: the four facts and
  /// every visit behind them, with each visit's notes, files and prescription.
  ///
  /// One call answers all of it, so the file screen reads this rather than
  /// asking for the visits a second time and deciding for itself which of them
  /// count.
  Future<Map<String, dynamic>> medicalFile() async {
    return _api.get('/me/medical-file');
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
