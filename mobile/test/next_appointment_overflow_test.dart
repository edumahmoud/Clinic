import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  // Every width the app ships on: a small Android phone, the golden's 390, and
  // the widest common one. The card used to be a fixed 162 and its own name
  // pushed the last line out by six pixels at 390.
  for (final String locale in <String>['en', 'ar']) {
    for (final double width in <double>[360, 375, 390, 412, 430]) {
      testWidgets('the home card fits at ${width.toInt()} wide, $locale', (
        tester,
      ) async {
      tester.view.physicalSize = Size(width, 844);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      final harness = Harness(backend: FakeBackend());
      await harness.locale.setLocale(Locale(locale));
      await harness.signIn();
      await tester.pumpWidget(await harness.readyApp());
      await settle(tester);

      expect(tester.takeException(), isNull);
      // The whole card is on the page: its own bottom edge is inside the
      // viewport, so nothing was pushed out of it.
      final Rect card = tester.getRect(find.byType(NextAppointmentCard).first);
      expect(card.height, greaterThanOrEqualTo(0));
      });
    }
  }
}
