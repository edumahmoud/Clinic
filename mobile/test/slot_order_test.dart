import 'package:clinicflow/core/format.dart';
import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The times of a day belong to the clock, not to their state. A free time, a
/// taken one and the one the patient chose are read in the order the day
/// happens; nothing is gathered on one side of the page.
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

  /// Every time tile on the screen, in the order the grid lays them out.
  List<int> gridMinutes(WidgetTester tester) {
    final RegExp clock = RegExp(r'(\d{1,2}):(\d{2}) (AM|PM)');
    // The times carry the direction marks that keep a clock reading left to
    // right inside an Arabic line; they are not part of the reading.
    final RegExp marks = RegExp(r'[\u200e\u200f\u2066-\u2069]');
    final List<int> minutes = <int>[];
    for (final Text text in tester.widgetList<Text>(find.byType(Text))) {
      final RegExpMatch? match = clock.firstMatch(
        (text.data ?? '').replaceAll(marks, ''),
      );
      if (match == null) {
        continue;
      }
      int hour = int.parse(match.group(1)!);
      final int minute = int.parse(match.group(2)!);
      if (match.group(3) == 'PM' && hour != 12) {
        hour += 12;
      }
      if (match.group(3) == 'AM' && hour == 12) {
        hour = 0;
      }
      minutes.add(hour * 60 + minute);
    }
    return minutes;
  }

  testWidgets('the times are laid out in clock order, state by state or not', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: offering(),
          providerName: 'عيادة سمايل',
          serviceName: 'Dental checkup',
        ),
        localeOverride: const Locale('en'),
      ),
    );
    await tester.pumpAndSettle();

    final List<int> minutes = gridMinutes(tester);
    // The first day the fake centre offers: fourteen free times from 10:00 to
    // 17:00, plus the 13:00 the API says is booked. Fifteen tiles, and not one
    // the screen made up.
    expect(minutes.length, 15);
    for (int i = 1; i < minutes.length; i++) {
      expect(
        minutes[i],
        greaterThan(minutes[i - 1]),
        reason: 'tile $i is out of clock order: $minutes',
      );
    }
    // The booked one sits in its own hour, between 12:30 and 13:30.
    expect(minutes, contains(13 * 60));
    expect(minutes.indexOf(13 * 60), minutes.indexOf(12 * 60 + 30) + 1);
  });

  testWidgets('a taken time keeps its place among the free ones', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: offering(),
          providerName: 'عيادة سمايل',
          serviceName: 'Dental checkup',
        ),
        localeOverride: const Locale('en'),
      ),
    );
    await tester.pumpAndSettle();

    // Tap 2:00 PM, the eighth tile: the chosen time must not move to the front
    // or to the end of the grid, and the tiles around it must not move either.
    final List<int> before = gridMinutes(tester);
    await tester.tap(
      find.byWidgetPredicate(
        (Widget widget) =>
            widget is Text &&
            (widget.data ?? '').replaceAll(
                  RegExp(r'[\u200e\u200f\u2066-\u2069]'),
                  '',
                ) ==
                '2:00 PM',
      ),
    );
    await tester.pumpAndSettle();
    expect(gridMinutes(tester), before);
  });

  testWidgets('a day the patient is already booked on is not offered', (
    tester,
  ) async {
    final harness = Harness(
      backend: FakeBackend()..bookedOnFirstOfferedDay = true,
    );
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: offering(),
          providerName: 'عيادة سمايل',
          serviceName: 'Dental checkup',
        ),
      ),
    );
    await tester.pumpAndSettle();

    // One visit a day is the clinic's rule, and the API refuses a second one.
    // So the day they already have a visit on is not on the row at all, and
    // the screen says why instead of going quiet about the missing day.
    expect(
      find.text(formatDayMonth(DateTime(2027, 3, 10), 'ar')),
      findsNothing,
    );
    expect(
      find.text(formatDayMonth(DateTime(2027, 3, 12), 'ar')),
      findsOneWidget,
    );
    expect(
      find.text('اليوم الذي لديك فيه موعد غير معروض هنا.'),
      findsOneWidget,
    );
  });

}
