import 'package:clinicflow/core/time.dart';
import 'package:flutter_test/flutter_test.dart';

/// The branch's clock, not the phone's.
///
/// The API sends UTC instants and the branch timezone beside them. A patient
/// reading a Cairo clinic from another zone must see the hour the clinic
/// works in - the hour the desk, the doctor and the reminder all mean.
void main() {
  test('a Cairo branch reads 08:00Z as 10:00', () {
    final DateTime at = parseApiInstantIn('2026-12-30 08:00:00', 'Africa/Cairo');

    expect(at.hour, 10);
    expect(at.minute, 0);
  });

  test('the same instant in London is 08:00', () {
    final DateTime at = parseApiInstantIn('2026-12-30 08:00:00', 'Europe/London');

    expect(at.hour, 8);
  });

  test('the instant itself does not move', () {
    final DateTime utc = parseApiInstantUtc('2026-12-30 08:00:00');
    final DateTime cairo = parseApiInstantIn('2026-12-30 08:00:00', 'Africa/Cairo');

    expect(utc.isAtSameMomentAs(cairo), isTrue);
  });

  test('an unknown zone falls back instead of throwing', () {
    final DateTime at = parseApiInstantIn('2026-12-30 08:00:00', 'Nowhere/Nothing');

    expect(at.isUtc, isFalse);
  });
}
