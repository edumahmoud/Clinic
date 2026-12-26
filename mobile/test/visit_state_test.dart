import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/features/appointments/data/visit_state.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// What a person reads about a visit comes from the confirmation call, not from
/// the booking's internal status: a visit nobody has called yet is محجوز, not
/// مؤكد. Anything that is no longer an ordinary booking - moved, cancelled,
/// finished, missed - says what happened instead.
void main() {
  Appointment visit({required String status, required String confirmation}) =>
      Appointment(
        id: 'a1',
        providerId: 'p1',
        branchId: 'b1',
        doctorProfileId: 'd1',
        offeringId: 'o1',
        status: status,
        confirmationState: confirmation,
        startsAt: DateTime(2027, 3, 3, 10),
        endsAt: DateTime(2027, 3, 3, 10, 30),
        durationMinutes: 30,
        priceMinor: 35000,
        currency: 'EGP',
      );

  const L10n arabic = L10n(Locale('ar'));

  test('a booking reads its confirmation state, never its status', () {
    expect(visitStateCode(visit(status: 'confirmed', confirmation: 'booked')), 'booked');
    expect(visitStateCode(visit(status: 'confirmed', confirmation: 'confirmed')), 'confirmed');
    expect(visitStateCode(visit(status: 'confirmed', confirmation: 'not_confirmed')), 'not_confirmed');
    expect(visitStateCode(visit(status: 'awaiting_payment', confirmation: 'booked')), 'booked');
  });

  test('anything that is no longer a plain booking says what it is', () {
    expect(visitStateCode(visit(status: 'rescheduled', confirmation: 'booked')), 'rescheduled');
    expect(visitStateCode(visit(status: 'cancelled_by_patient', confirmation: 'confirmed')), 'cancelled_by_patient');
    expect(visitStateCode(visit(status: 'completed', confirmation: 'confirmed')), 'completed');
    expect(visitStateCode(visit(status: 'no_show', confirmation: 'booked')), 'no_show');
  });

  test('the words the patient reads', () {
    expect(arabic.status('booked'), 'محجوز');
    expect(arabic.status('confirmed'), 'تم التأكيد');
    expect(arabic.status('not_confirmed'), 'لم يرد');
    expect(arabic.status('cancelled'), 'ملغي');
  });
}
