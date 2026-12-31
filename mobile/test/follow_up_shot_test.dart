import 'package:clinicflow/features/appointments/ui/my_plan_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «المتابعة» with both states on it: one ask nobody has booked yet, and one
/// the clinic booked.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: the follow-up screen, pending and booked', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..followUpDueOn = '2027-05-20'
      ..followUpNote = 'الجلسة التانية'
      // 07:30 UTC at a Riyadh branch is 10:30 on the clinic's clock. The test
      // machine runs in UTC, so a screen that read the phone's zone would print
      // 07:30 and this golden would catch it.
      ..followUpBookedAt = '2027-05-27 07:30:00'
      ..followUpZone = 'Asia/Riyadh';
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    // Both states on one screen, each saying what is true for the patient.
    expect(find.text('لم يُحجز بعد'), findsOneWidget);
    expect(find.text('تم التأكيد'), findsOneWidget);
    // The booked visit's hour, on the branch's clock. The line is pinned as a
    // whole string, not just a fragment, so the picture and the fixture cannot
    // drift apart: 07:30 UTC at Asia/Riyadh is 10:30 there, twelve-hour clock.
    final Text line = tester.widget<Text>(find.textContaining('١٠:٣٠'));
    expect(line.data, contains('١٠:٣٠'));
    expect(line.data, isNot(contains('٠٧:٣٠')));
    expect(line.data, isNot(contains('١:٣٠ م')));
    expect(find.textContaining('٠٧:٣٠'), findsNothing);

    await expectLater(
      find.byType(MyPlanPage),
      matchesGoldenFile('goldens/follow_up_screen.png'),
    );
  });
}
