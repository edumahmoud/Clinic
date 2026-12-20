import 'dart:io';

import 'package:clinicflow/features/appointments/ui/alternatives_page.dart';
import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctor could not keep the visit: the patient reads why, owes nothing, and
/// has two ways to another time.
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

  testWidgets('golden: an apology is said plainly, with nothing owed', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend()..doctorApology = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('اعتذر الطبيب عن هذا اليوم'), findsWidgets);
    expect(
      find.text('اعتذر الطبيب عن باقي اليوم من الساعة ٥ مساءً.'),
      findsOneWidget,
    );
    expect(find.text('لا يوجد مبلغ مستحق على هذه الزيارة.'), findsOneWidget);
    // No amount anywhere on the page.
    expect(find.textContaining('٣٥٠'), findsNothing);
    expect(find.text('أقرب موعد عند نفس الطبيب'), findsOneWidget);
    expect(find.text('أقرب موعد عند طبيب آخر'), findsOneWidget);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/57_doctor_apology_ar.png'),
    );
  });

  testWidgets('the two ways to another time open the times offered', (
    tester,
  ) async {
    final backend = FakeBackend()..doctorApology = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('أقرب موعد عند طبيب آخر'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('أقرب موعد عند طبيب آخر'));
    await tester.pumpAndSettle();

    expect(find.byType(AlternativesPage), findsOneWidget);
    // Both lists, the one asked for first.
    expect(find.text('د. يوسف فتحي'), findsOneWidget);
    expect(find.text('د. منى فؤاد'), findsOneWidget);
    expect(find.text('أقرب موعد عند طبيب آخر'), findsOneWidget);
    expect(find.text('أقرب موعد عند نفس الطبيب'), findsOneWidget);
  });

  testWidgets('a booked alternative is handed to the API and confirmed', (
    tester,
  ) async {
    final backend = FakeBackend()..doctorApology = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const AlternativesPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('د. منى فؤاد'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(TextButton, 'احجز هذا الموعد'));
    await tester.pumpAndSettle();

    // The booking went through the API's own route, with the slot it offered.
    expect(
      backend.requestedPaths,
      contains('POST /api/v1/appointments'),
    );
    expect(backend.bookedSlotId, 'alt-same-1');
  });

  testWidgets('an appointment with no apology shows none of it', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('اعتذر الطبيب عن هذا اليوم'), findsNothing);
    expect(find.text('أقرب موعد عند نفس الطبيب'), findsNothing);
  });

  testWidgets('a time taken between the list and the tap is said, then asked '
      'for again', (tester) async {
    final backend = FakeBackend()
      ..doctorApology = true
      ..alternativeTaken = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const AlternativesPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    final int before = backend.requestedPaths
        .where((String p) => p.endsWith('/alternatives'))
        .length;

    await tester.tap(find.text('د. منى فؤاد'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(TextButton, 'احجز هذا الموعد'));
    await tester.pumpAndSettle();

    expect(find.text('تم حجز هذا الموعد قبلك. هذه أقرب المواعيد المتاحة.'), findsOneWidget);
    // The list was asked for again, not left stale on screen.
    expect(
      backend.requestedPaths
          .where((String p) => p.endsWith('/alternatives'))
          .length,
      before + 1,
    );
    expect(find.byType(AlternativesPage), findsOneWidget);
  });
}
