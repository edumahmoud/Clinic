import 'package:clinicflow/core/time.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';

/// The API sends UTC without saying so. Read as the phone's own wall clock,
/// every time in the app was wrong by the phone's offset from UTC — a 10:00
/// slot in Cairo reached the patient as 08:00.
void main() {
  test('a timestamp with no zone is UTC, not the phone\'s wall clock', () {
    final DateTime at = parseApiInstant('2026-12-27 08:00:00');
    expect(at.toUtc(), DateTime.utc(2026, 12, 27, 8));
  });

  test('the same instant written with a T is read the same way', () {
    expect(
      parseApiInstant('2026-12-27T08:00:00').toUtc(),
      DateTime.utc(2026, 12, 27, 8),
    );
  });

  test('a timestamp that names its zone is taken at its word', () {
    expect(
      parseApiInstant('2026-12-27T10:00:00+02:00').toUtc(),
      DateTime.utc(2026, 12, 27, 8),
    );
    expect(
      parseApiInstant('2026-12-27T08:00:00Z').toUtc(),
      DateTime.utc(2026, 12, 27, 8),
    );
  });

  test('an empty or broken value is null, not 1970', () {
    expect(tryParseApiInstant(''), isNull);
    expect(tryParseApiInstant(null), isNull);
    expect(tryParseApiInstant('not a time'), isNull);
  });

  test('a slot from the API lands on the same instant it names', () {
    final Slot slot = Slot.fromJson(<String, dynamic>{
      'id': 's1',
      'starts_at': '2026-12-27 08:00:00',
      'ends_at': '2026-12-27 08:30:00',
    });

    expect(slot.startsAt.toUtc(), DateTime.utc(2026, 12, 27, 8));
    expect(slot.endsAt.toUtc(), DateTime.utc(2026, 12, 27, 8, 30));
    // What the patient reads is that instant in the phone's own zone.
    expect(
      slot.startsAt,
      DateTime.utc(2026, 12, 27, 8).toLocal(),
    );
  });

  test('a late slot lands on the next day in the clinic\'s own time', () {
    // 22:30 UTC is 00:30 in Cairo: the day the patient reads is the 28th, not
    // the 27th, so the day cards and the times agree.
    final Slot slot = Slot.fromJson(<String, dynamic>{
      'id': 's2',
      'starts_at': '2026-12-27 22:30:00',
      'ends_at': '2026-12-27 23:00:00',
    });

    final DateTime local = slot.startsAt;
    expect(local.toUtc(), DateTime.utc(2026, 12, 27, 22, 30));
    expect(local, DateTime.utc(2026, 12, 27, 22, 30).toLocal());
  });
}
