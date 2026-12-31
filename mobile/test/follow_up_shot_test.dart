import 'package:clinicflow/features/appointments/ui/my_plan_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «المتابعة» with one ask on it, in the clinic's own words.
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

  testWidgets('golden: the follow-up screen', (tester) async {
    final FakeBackend backend = FakeBackend()
      ..followUpDueOn = '2027-05-20'
      ..followUpNote = 'الجلسة التانية';
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    tester.view.physicalSize = const Size(390, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(MyPlanPage),
      matchesGoldenFile('goldens/follow_up_screen.png'),
    );
  });
}
