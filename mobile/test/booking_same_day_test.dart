import 'package:clinicflow/features/booking/ui/confirm_booking_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Offering _offering(FakeBackend backend) => Offering.fromJson(
  (backend.catalogue(FakeBackend.previewProviderId)['offerings']
              as List<dynamic>)
          .first
      as Map<String, dynamic>,
);

Slot _slot() => Slot.fromJson(<String, dynamic>{
  'id': 'slot-1',
  'starts_at': '2027-03-10T08:00:00Z',
  'ends_at': '2027-03-10T08:30:00Z',
});

/// The centre's one-visit-a-day rule: the API refuses the booking with its own
/// reason, and the patient reads the sentence for that rule - not a blanket
/// "no times", which would send them to another slot on the same day to be
/// refused again.
void main() {
  for (final (String tag, String sentence) in <(String, String)>[
    ('ar', 'لديك بالفعل موعداً في هذا اليوم - اختر موعداً آخر'),
    ('ar-EG', 'لديك بالفعل موعداً في هذا اليوم - اختر موعداً آخر'),
    (
      'en',
      'You already have an appointment on this day - choose another time.',
    ),
  ]) {
    testWidgets('a visit already booked that day says so ($tag)', (
      tester,
    ) async {
      final backend = FakeBackend()..refuseBookingSameDay = true;
      final harness = Harness(backend: backend);
      await harness.signIn();
      await harness.locale.setLocale(
        tag == 'en'
            ? const Locale('en')
            : tag == 'ar-EG'
            ? const Locale.fromSubtags(languageCode: 'ar', countryCode: 'EG')
            : const Locale('ar'),
      );

      await tester.pumpWidget(
        harness.screen(
          ConfirmBookingPage(
            offering: _offering(backend),
            slot: _slot(),
            providerName: 'مركز إتقان لطب الأسنان',
            serviceName: 'متابعة',
          ),
        ),
      );
      await tester.pumpAndSettle();

      await tester.tap(find.byType(FilledButton).last);
      await tester.pumpAndSettle();

      expect(find.text(sentence), findsOneWidget);
    });
  }
}
