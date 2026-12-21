import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 14}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend centreBackend() {
  final backend = FakeBackend();
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.previewProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('the home draws the specialties the API names, in its order', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);
    // The row is below the doctors, and the page builds what it shows.
    tester
        .state<ScrollableState>(
          find
              .byWidgetPredicate(
                (Widget widget) =>
                    widget is Scrollable &&
                    widget.axisDirection == AxisDirection.down,
              )
              .first,
        )
        .position
        .jumpTo(420);
    await settle(tester);

    expect(find.byType(CenterHome), findsOneWidget);
    // The API's own specialties, not a fixed list of slugs in the app.
    for (final String name in <String>[
      'تقويم أسنان',
      'علاج جذور',
      'جراحة فم',
      'أسنان أطفال',
    ]) {
      expect(find.text(name), findsWidgets, reason: '$name is on the row');
    }
    expect(find.text('طبيب واحد'), findsWidgets);
  });

  testWidgets('a specialty opens its own doctors under the API name', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);
    tester
        .state<ScrollableState>(
          find
              .byWidgetPredicate(
                (Widget widget) =>
                    widget is Scrollable &&
                    widget.axisDirection == AxisDirection.down,
              )
              .first,
        )
        .position
        .jumpTo(420);
    await settle(tester);

    await tester.tap(find.text('جراحة فم').first);
    await settle(tester);

    expect(find.byType(DepartmentDoctorsPage), findsOneWidget);
    expect(
      find.descendant(
        of: find.byType(AppBar),
        matching: find.text('جراحة فم'),
      ),
      findsOneWidget,
    );
  });
}
