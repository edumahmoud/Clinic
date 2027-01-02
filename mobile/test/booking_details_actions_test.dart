import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'dart:io';
import 'package:clinicflow/core/clock.dart';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The details of one booking: a way home, a back that leaves the booking
/// flow, and — for a booking that was moved — the way to the new one.
/// The app's own fonts, so the goldens read like the app.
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

  testWidgets('golden: a confirmed booking, with a way home', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('الرئيسية'), findsWidgets);
    expect(find.text('روح للموعد الجديد'), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/53_booking_details_home_ar.png'),
    );
  });

  testWidgets('golden: a moved booking, with the way to the new one', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend()..replacedById = 'appt2';
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('تم إعادة الجدولة'), findsWidgets);
    expect(find.text('روح للموعد الجديد'), findsOneWidget);
    // The rule the patient needs before he travels: when it was moved to, why,
    // and what happens if he is late.
    expect(find.textContaining('تم تغيير الموعد إلى الساعة'), findsOneWidget);
    expect(find.textContaining('ملاحظة المركز'), findsOneWidget);
    expect(find.textContaining('يُلغى الحجز تلقائيًا'), findsOneWidget);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/54_booking_details_moved_ar.png'),
    );
  });

  testWidgets('a no-show says why the booking is gone', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend()..noShow = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('أُلغي لعدم الحضور'), findsOneWidget);
    expect(find.textContaining('لم يحضر خلال'), findsOneWidget);
  });

  testWidgets('an internal reference is not shown as the centre note', (
    tester,
  ) async {
    final backend = FakeBackend()
      ..replacedById = 'appt2'
      ..internalReason = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('ملاحظة المركز'), findsNothing);
    expect(find.textContaining('rescheduled_to'), findsNothing);
    // The move itself is still stated, in the patient's words.
    expect(find.textContaining('تم تغيير الموعد'), findsOneWidget);
  });

  testWidgets('the money the centre recorded is on the booking', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..obligationState = 'partially_paid');
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    // The ledger's three figures, in the order a patient reads a bill.
    expect(find.text('المبلغ المطلوب'), findsOneWidget);
    expect(find.text('مدفوع'), findsOneWidget);
    expect(find.text('المستحق'), findsOneWidget);
    expect(find.text('مدفوع بالكامل'), findsNothing);
  });

  testWidgets('a visit paid in full says so', (tester) async {
    final harness = Harness(backend: FakeBackend()..obligationState = 'paid');
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('مدفوع بالكامل'), findsOneWidget);
  });

  testWidgets('a visit with no obligation keeps its own price', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('المبلغ المطلوب'), findsNothing);
    expect(find.text('السعر'), findsOneWidget);
  });

  testWidgets('a booking still ahead offers both the move and the cancel', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    // The actions sit under the card, so the list has to reach them.
    await tester.scrollUntilVisible(find.text('إلغاء الحجز'), 200);

    expect(find.text('تغيير الموعد'), findsOneWidget);
    expect(find.text('إلغاء الحجز'), findsOneWidget);
  });

  testWidgets('once the patient has arrived the app offers neither', (
    tester,
  ) async {
    final harness = Harness(
      backend: FakeBackend()..appointmentStatus = 'checked_in',
    );
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    // The status line says where the visit stands, before anything is scrolled.
    expect(find.text('تم تسجيل الحضور'), findsWidgets);

    // The visit is in the building: the desk owns it now. The way home stays;
    // the two buttons that move or end it are gone from the whole list.
    await tester.drag(find.byType(ListView), const Offset(0, -3000));
    await tester.pumpAndSettle();

    expect(find.text('الرئيسية'), findsWidgets);
    expect(find.text('تغيير الموعد'), findsNothing);
    expect(find.text('إلغاء الحجز'), findsNothing);
  });
}
