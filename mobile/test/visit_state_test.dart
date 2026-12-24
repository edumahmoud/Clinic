import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/features/appointments/data/visit_state.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// What a person reads about a visit comes from the confirmation call, not from
/// the booking's internal status: a visit nobody has called yet is محجوز, not
/// مؤكد. A visit that has already happened shows what happened.
void main() {
  Appointment visit({
    required String status,
    required String confirmation,
    required DateTime startsAt,
  }) => Appointment(
    id: 'a1',
    providerId: 'p1',
    branchId: 'b1',
    doctorProfileId: 'd1',
    offeringId: 'o1',
    status: status,
    confirmationState: confirmation,
    startsAt: startsAt,
    endsAt: startsAt.add(const Duration(minutes: 30)),
    durationMinutes: 30,
    priceMinor: 35000,
    currency: 'EGP',
  );

  final DateTime now = DateTime(2027, 3, 1, 9);
  final DateTime ahead = DateTime(2027, 3, 3, 10);
  final DateTime gone = DateTime(2027, 2, 20, 10);

  const L10n arabic = L10n(Locale('ar'));

  test('a visit ahead reads its confirmation state, never its status', () {
    expect(
      visitStateCode(visit(status: 'confirmed', confirmation: 'booked', startsAt: ahead), now: now),
      'booked',
    );
    expect(
      visitStateCode(visit(status: 'confirmed', confirmation: 'confirmed', startsAt: ahead), now: now),
      'confirmed',
    );
    expect(
      visitStateCode(visit(status: 'confirmed', confirmation: 'not_confirmed', startsAt: ahead), now: now),
      'not_confirmed',
    );
    expect(
      visitStateCode(visit(status: 'rescheduled', confirmation: 'booked', startsAt: ahead), now: now),
      'booked',
    );
  });

  test('a cancelled booking reads as cancelled whatever the call said', () {
    expect(
      visitStateCode(visit(status: 'cancelled_by_patient', confirmation: 'booked', startsAt: ahead), now: now),
      'cancelled_by_patient',
    );
  });

  test('a visit that has happened shows what happened', () {
    expect(
      visitStateCode(visit(status: 'completed', confirmation: 'confirmed', startsAt: gone), now: now),
      'completed',
    );
    expect(
      visitStateCode(visit(status: 'no_show', confirmation: 'booked', startsAt: gone), now: now),
      'no_show',
    );
    // Nothing was recorded about it: the call's state is the last thing known.
    expect(
      visitStateCode(visit(status: 'confirmed', confirmation: 'booked', startsAt: gone), now: now),
      'booked',
    );
  });

  test('the words the patient reads', () {
    expect(arabic.status('booked'), 'محجوز');
    expect(arabic.status('confirmed'), 'مؤكد');
    expect(arabic.status('not_confirmed'), 'لم يرد');
    expect(arabic.status('cancelled'), 'ملغي');
  });
}
