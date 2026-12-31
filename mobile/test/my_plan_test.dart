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

/// «المتابعة»: the day the doctor asked the patient to come back, with the
/// doctor's own words about it, read off the visit the patient already has.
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

  testWidgets('a patient the doctor did not ask back reads that there is none', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..emptyBookings = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    expect(find.text('لا توجد متابعة بعد'), findsOneWidget);
  });

  testWidgets('the follow-up says the day, the doctor and his own words', (
    tester,
  ) async {
    final backend = FakeBackend()
      ..followUpDueOn = '2027-05-20'
      ..followUpNote = 'الجلسة التانية';
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    // The day the doctor named, and what he said about it.
    expect(find.text('موعد العودة'), findsOneWidget);
    expect(find.text('ملاحظات الطبيب'), findsOneWidget);
    expect(find.text('الجلسة التانية'), findsOneWidget);
    // The booking's own word for a request nobody has worked yet: a follow-up is a
    // booking request, and it reads exactly like one.
    expect(find.text('محجوز'), findsOneWidget);
    // Nothing here is a control: the clinic makes the booking.
    expect(find.byType(FilledButton), findsNothing);
  });

  testWidgets('the account carries the way to the follow-up', (tester) async {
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

    // «المتابعة» sits under the health summary on that page, so the patient
    // scrolls to it: the row is still there, further down.
    await tester.scrollUntilVisible(
      find.text('المتابعة'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    final Finder row = find.text('المتابعة');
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
