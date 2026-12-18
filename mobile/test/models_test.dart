import 'package:clinicflow/core/format.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  test('an offering parses the way the marketplace controller sends it', () {
    final offering = Offering.fromJson(<String, dynamic>{
      'id': 'off1',
      'service_id': 'svc1',
      'doctor_profile_id': 'doc1',
      'branch_id': null,
      'booking_mode': 'instant',
      'duration_minutes': 30,
      'price_minor': 35000,
      'currency': 'EGP',
      'collection_policy': 'at_clinic',
      'doctor_name': 'Dr. Hala Mansour',
      'branch_name': null,
    });

    expect(offering.priceMinor, 35000);
    expect(offering.paidOnline, isFalse);
    expect(offering.branchId, isNull);
    expect(offering.doctorName, 'Dr. Hala Mansour');
  });

  test('a slot converts the UTC instant to local time', () {
    final slot = Slot.fromJson(<String, dynamic>{
      'id': 's1',
      'starts_at': '2026-12-24T16:00:00+00:00',
      'ends_at': '2026-12-24T16:30:00+00:00',
    });

    expect(slot.startsAt.isUtc, isFalse);
    expect(slot.startsAt.toUtc(), DateTime.utc(2026, 12, 24, 16));
  });

  test('an appointment knows whether it is still live', () {
    final live = Appointment.fromJson(<String, dynamic>{
      'id': 'a1',
      'provider_id': 'prov1',
      'branch_id': 'br1',
      'doctor_profile_id': 'doc1',
      'offering_id': 'off1',
      'status': 'confirmed',
      'starts_at': '2026-12-24T16:00:00+00:00',
      'ends_at': '2026-12-24T16:30:00+00:00',
      'duration_minutes': 30,
      'price_minor': 35000,
      'currency': 'EGP',
      'booking_reference': 'BK-1',
    });

    expect(live.isLive, isTrue);
    expect(live.isCancelled, isFalse);
    expect(live.bookingReference, 'BK-1');
  });

  test('a medical record keeps the chain and reports corrections', () {
    final record = MedicalRecord.fromJson(<String, dynamic>{
      'appointment_id': 'a1',
      'current': <String, dynamic>{'id': 'r2', 'diagnosis': 'B', 'notes': 'n2'},
      'records': <Map<String, dynamic>>[
        <String, dynamic>{'id': 'r1', 'diagnosis': 'A', 'notes': 'n1'},
        <String, dynamic>{'id': 'r2', 'diagnosis': 'B', 'notes': 'n2'},
      ],
    });

    expect(record.current!.diagnosis, 'B');
    expect(record.corrections, 1);
  });

  test('money reads in the language of the reader', () {
    expect(formatMoney(35000, 'EGP', 'en'), 'EGP 350');
    expect(formatMoney(35000, 'EGP', 'ar'), '350 ج.م');
    expect(formatMoney(35550, 'EGP', 'en'), 'EGP 355.50');
    expect(formatMoney(0, 'EGP', 'en'), 'EGP 0');
  });
}
