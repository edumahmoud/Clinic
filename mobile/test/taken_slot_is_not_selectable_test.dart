import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// A booked time is on the screen so a patient can see the day is busy, and it
/// is not a time they can take. The proof is the screen itself: tapping it
/// changes nothing - no time is chosen, and the button that goes on stays off.
void main() {
  Offering offering() => Offering.fromJson(<String, dynamic>{
        'id': 'off1',
        'service_id': 'svc1',
        'doctor_profile_id': 'doc1',
        'branch_id': 'br1',
        'booking_mode': 'instant',
        'duration_minutes': 30,
        'price_minor': 35000,
        'currency': 'EGP',
        'collection_policy': 'at_clinic',
        'doctor_name': 'د. هالة منصور',
        'category': 'كشف',
        'branch_name': 'فرع مدينة نصر',
      });

  testWidgets('tapping a booked time chooses nothing', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: offering(),
          providerName: 'عيادة سمايل',
          serviceName: 'Dental checkup',
        ),
        localeOverride: const Locale('ar'),
      ),
    );
    await tester.pumpAndSettle();

    final RegExp clock = RegExp(r'(\d{1,2}):(\d{2}) (AM|PM)');
    final RegExp marks = RegExp(r'[\u200e\u200f\u2066-\u2069]');

    // The times the API calls taken sit on the grid without a tap handler; the
    // free ones carry one. That difference is what a patient's finger meets.
    Finder? booked;
    for (final Element element in find.byType(Text).evaluate()) {
      final Text text = element.widget as Text;
      if (clock.firstMatch((text.data ?? '').replaceAll(marks, '')) == null) {
        continue;
      }
      // A free time is wrapped in a button for the finger; a taken one is
      // drawn inside ExcludeSemantics with no tap at all.
      final Finder self = find.byWidget(text);
      if (find.ancestor(of: self, matching: find.byType(ExcludeSemantics)).evaluate().isNotEmpty) {
        booked = self;
        break;
      }
    }

    expect(booked, isNotNull, reason: 'the day has a booked time on the grid');

    await tester.tap(booked!, warnIfMissed: false);
    await tester.pumpAndSettle();

    // Nothing was chosen: the check that marks the chosen time is nowhere, and
    // the button that carries the booking forward is not on the screen.
    expect(find.byIcon(Icons.check_rounded), findsNothing);
    expect(find.text('متابعة'), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/90_a_booked_time_tapped_ar.png'),
    );
  });
}
