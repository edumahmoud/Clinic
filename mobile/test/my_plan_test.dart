import 'dart:io';
import 'package:clinicflow/core/clock.dart';

import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:clinicflow/features/appointments/ui/my_plan_page.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «خطتي»: the doctor's plan as the patient reads it — the items, the visits
/// booked against them, and the money on each, all read-only.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root != null) {
    final File file = File(
      '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
    if (file.existsSync()) {
      final FontLoader icons = FontLoader('MaterialIcons');
      icons.addFont(
        Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
      );
      await icons.load();
    }
  }
}

void main() {
  // The countdown on a booking card is computed, not baked in: the goldens
  // photograph a fixed moment so the images stay comparable.
  setUp(() {
    appNow = () => DateTime(2027, 3, 1, 9);
  });
  tearDown(() {
    appNow = DateTime.now;
  });

  setUpAll(_loadFonts);

  testWidgets('golden: the plan, its items and what each one costs', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    // The items, in the patient's language, with the doctor's own words for
    // the tooth and the number of sessions.
    expect(find.text('حشو عصب'), findsOneWidget);
    expect(find.text('تنظيف جير'), findsOneWidget);
    expect(find.text('الضرس السفلي الأيمن'), findsOneWidget);
    expect(find.text('الجلسات'), findsWidgets);
    expect(find.text('٣'), findsWidgets);
    // Each item's money: the price, then the three figures the ledger keeps.
    expect(find.text('350 ج.م'), findsNWidgets(2));
    expect(find.text('150 ج.م'), findsOneWidget);
    expect(find.text('200 ج.م'), findsWidgets);
    // The finished item is settled, and says so.
    expect(find.text('مدفوع بالكامل'), findsOneWidget);
    // Nothing here is a control: the clinic writes the plan.
    expect(find.byType(FilledButton), findsNothing);
    expect(find.byType(TextButton), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/60_my_plan_ar.png'),
    );
  });

  testWidgets('golden: the plan in English, from the English service names', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('en'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    expect(find.text('Root canal'), findsOneWidget);
    expect(find.text('Scaling'), findsOneWidget);
    expect(find.text('حشو عصب'), findsNothing);
    expect(find.text('In progress'), findsOneWidget);
    expect(find.text('Still due'), findsWidgets);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/61_my_plan_en.png'),
    );
  });

  testWidgets('a patient with no plan reads that there is none', (tester) async {
    final harness = Harness(backend: FakeBackend()..emptyTreatmentPlans = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    expect(find.text('لا توجد خطة علاج بعد'), findsOneWidget);
  });

  testWidgets('the account carries the way to the plan', (tester) async {
    AppConfig.overrideCenter(
      id: FakeBackend.previewProviderId,
    );
    addTearDown(() => AppConfig.overrideCenter());
    final backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    // «خطتي» sits under the health summary on that page now, so the patient
    // scrolls to it: the row is still there, further down.
    await tester.scrollUntilVisible(
      find.text('خطتي'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    final Finder row = find.text('خطتي');
    expect(row, findsOneWidget);
    await tester.tap(row);
    await tester.pumpAndSettle();
    expect(find.byType(MyPlanPage), findsOneWidget);
  });

  testWidgets('golden: a visit whose money is a plan item names the item', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend()
      ..obligationState = 'partially_paid'
      ..obligationPaidMinor = 15000
      ..obligationRemainingMinor = 20000
      ..obligationPlanItemId = 'item1';
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('بند الخطة'), findsOneWidget);
    expect(find.text('حشو عصب'), findsOneWidget);
    expect(find.text('150 ج.م'), findsOneWidget);
    expect(find.text('200 ج.م'), findsOneWidget);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/62_booking_money_ar.png'),
    );
  });

  testWidgets('a visit whose money is its own names no plan item', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..obligationState = 'unpaid');
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('بند الخطة'), findsNothing);
  });
}
