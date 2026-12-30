import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';

/// The clinic's clock, not the phone's.
///
/// A patient who books what they read as 11:00 must be booked at 11:00 in the
/// centre: the API sends the instant in UTC and the branch's own zone beside it,
/// and every screen reads the hour through that zone (owner, 2026-12-30).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  Map<String, dynamic> appointmentJson(String? zone) => <String, dynamic>{
    'id': 'a1',
    'provider_id': 'p1',
    'branch_id': 'b1',
    'doctor_profile_id': 'd1',
    'offering_id': 'o1',
    'status': 'confirmed',
    // 08:00 UTC is 10:00 in Cairo in December and 08:00 in London.
    'starts_at': '2026-12-30T08:00:00Z',
    'ends_at': '2026-12-30T08:30:00Z',
    'duration_minutes': 30,
    'price_minor': 30000,
    'currency': 'EGP',
    if (zone != null) 'branch_timezone': zone,
  };

  test('a Cairo branch reads 10:00 for an 08:00 UTC visit', () {
    final Appointment visit = Appointment.fromJson(
      appointmentJson('Africa/Cairo'),
    );

    expect(visit.startsAt.hour, 10);
    expect(visit.startsAt.minute, 0);
    expect(visit.startsAt.timeZoneName, 'EET');
  });

  test('a London branch reads 08:00 for the same instant', () {
    final Appointment visit = Appointment.fromJson(
      appointmentJson('Europe/London'),
    );

    expect(visit.startsAt.hour, 8);
    expect(visit.startsAt.timeZoneName, 'GMT');
  });

  test('two branches read the same instant differently, and it is one instant', () {
    final Appointment cairo = Appointment.fromJson(appointmentJson('Africa/Cairo'));
    final Appointment london = Appointment.fromJson(appointmentJson('Europe/London'));

    expect(cairo.startsAt.hour, 10);
    expect(london.startsAt.hour, 8);
    // The same moment, named twice: the hour moved, the instant did not.
    expect(cairo.startsAt.toUtc(), london.startsAt.toUtc());
  });

  test('a booking made without a zone falls back to the phone, not a crash', () {
    final Appointment visit = Appointment.fromJson(appointmentJson(null));

    expect(visit.branchTimezone, isNull);
    expect(visit.startsAt.toUtc(), DateTime.utc(2026, 12, 30, 8));
  });

  test('a slot is read in the branch zone the availability answer carries', () {
    final Availability availability = Availability.fromJson(<String, dynamic>{
      'offering_id': 'o1',
      'timezone': 'Africa/Cairo',
      'slots': <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 's1',
          'starts_at': '2026-12-30T08:00:00Z',
          'ends_at': '2026-12-30T08:30:00Z',
        },
      ],
    });

    expect(availability.slots.single.startsAt.hour, 10);
    // And the instant it books is still the instant the API named.
    expect(
      availability.slots.single.startsAt.toUtc(),
      DateTime.utc(2026, 12, 30, 8),
    );
  });
}
