import 'package:clinicflow/core/text.dart';
import 'package:flutter_test/flutter_test.dart';

/// The centre's note is a sentence a person wrote, or it is not shown at all.
void main() {
  test('a sentence a receptionist wrote is kept as it is', () {
    expect(patientNote('الطبيب عنده حالة طارئة'), 'الطبيب عنده حالة طارئة');
    expect(patientNote('  ظرف عائلي  '), 'ظرف عائلي');
  });

  test('an internal reference never reaches the patient', () {
    expect(
      patientNote('appt-1:rescheduled_to-2026-12-20T10:53:00Z'),
      isNull,
    );
    expect(
      patientNote('0f8fad5b-d9cb-469f-a165-70867728950e'),
      isNull,
    );
    expect(patientNote('rescheduled_to'), isNull);
  });

  test('nothing stays nothing', () {
    expect(patientNote(null), isNull);
    expect(patientNote(''), isNull);
    expect(patientNote('   '), isNull);
  });
}
