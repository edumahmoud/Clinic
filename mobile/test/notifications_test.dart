import 'dart:io';

import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:clinicflow/features/profile/ui/notifications_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The inbox: the API's own words, a count of what is waiting, and a row that
/// leads to the booking it is about.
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
  setUpAll(_loadFonts);

  testWidgets('a notification that arrives while the inbox is open shows up in it',
      (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('تمت الموافقة على حجزك'), findsNothing);

    // The centre approved one visit and cancelled another after the screen was
    // drawn. The rows carry facts and no sentence, and the phone got a push:
    // the list reloads itself instead of waiting for a pull.
    backend.lateNotices = true;
    harness.notifications.signalChange();
    await tester.pumpAndSettle();

    expect(find.text('تمت الموافقة على حجزك'), findsOneWidget);
    expect(
      find.text('اعتذر الطبيب عن هذا اليوم'),
      findsOneWidget,
      reason: 'the centre cancelled it, so the row reads as an apology',
    );
    // The event code never reaches the screen.
    expect(find.textContaining('appointment.'), findsNothing);
  });

  testWidgets('golden: the inbox, with the number waiting', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    // The API's sentences, in the screen's language.
    expect(find.text('تذكير بموعدك'), findsOneWidget);
    expect(find.text('موعدك في مركز إتقان غدًا الساعة ١٠ صباحًا.'), findsOneWidget);
    // An older row that only carried a payload message still reads.
    expect(
      find.text('اعتذر الطبيب عن باقي اليوم من الساعة ٥ مساءً.'),
      findsOneWidget,
    );
    // The count beside the title.
    expect(find.text('٢'), findsOneWidget);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/58_notifications_ar.png'),
    );
  });

  testWidgets('the same rows read in English', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('en'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('A reminder of your visit'), findsOneWidget);
    expect(find.text('Your visit at Itqan is tomorrow at 10 am.'), findsOneWidget);
  });

  testWidgets('show more appends the next page', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('تم تأكيد حجزك في عيادة سمايل'), findsNothing);
    await tester.scrollUntilVisible(
      find.widgetWithText(OutlinedButton, 'المزيد'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.widgetWithText(OutlinedButton, 'المزيد'));
    await tester.pumpAndSettle();

    expect(find.text('تم تأكيد حجزك في عيادة سمايل'), findsOneWidget);
    // An event with no sentence from the API reads in the app's own words, and
    // its code never shows on screen.
    expect(find.text('تم تغيير الموعد'), findsOneWidget);
    expect(find.textContaining('appointment.rescheduled'), findsNothing);
  });

  testWidgets('opening a notification marks it read and opens the booking', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    await tester.tap(find.text('تذكير بموعدك'));
    await tester.pumpAndSettle();

    expect(
      backend.requestedPaths,
      contains('POST /api/v1/me/notifications/n1/read'),
    );
    expect(find.byType(BookingDetailsPage), findsOneWidget);
  });

  testWidgets('marking all read clears the count', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    await tester.tap(find.widgetWithText(TextButton, 'تحديد الكل كمقروء'));
    await tester.pumpAndSettle();

    expect(
      backend.requestedPaths,
      contains('POST /api/v1/me/notifications/read-all'),
    );
  });

  testWidgets('a visit the centre cancelled reads as the doctor apologising', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..clinicCancelledNotice = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('اعتذر الطبيب عن هذا اليوم'), findsOneWidget);
    expect(find.text('تم إلغاء موعدك'), findsNothing);
    expect(find.textContaining('appointment.cancelled'), findsNothing);
  });

  testWidgets('a reminder reads from the hours the centre chose', (tester) async {
    final harness = Harness(backend: FakeBackend()..reminderNotice = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('موعدك بعد ٢٤ ساعة'), findsOneWidget);
    expect(find.textContaining('د. منى فؤاد'), findsWidgets);
    expect(find.textContaining('فرع مدينة نصر'), findsWidgets);
    expect(find.textContaining('appointment.reminder'), findsNothing);
  });

  testWidgets('golden: the three kinds of message on one screen', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend()
      ..reminderNotice = true
      ..clinicCancelledNotice = true
      ..manualNotice = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const NotificationsPage()));
    await tester.pumpAndSettle();

    expect(find.text('موعدك بعد ٢٤ ساعة'), findsOneWidget);
    expect(find.text('اعتذر الطبيب عن هذا اليوم'), findsOneWidget);
    expect(find.text('المركز هيكون مقفول يوم ٦ يناير'), findsOneWidget);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/59_notifications_all_ar.png'),
    );
  });
}
