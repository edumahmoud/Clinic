import 'dart:io';

import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:clinicflow/features/appointments/ui/medical_record_page.dart';
import 'package:clinicflow/features/appointments/ui/medical_record_tab.dart';
import 'package:clinicflow/core/links.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The visit's own note: what the doctor found, what he wrote, and the files he
/// attached — inside the appointment it belongs to, and on a page of its own.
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

  testWidgets('a finished visit carries the note and its files', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend()..completed = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt-done')),
    );
    await tester.pumpAndSettle();

    expect(find.text('السجل الطبي'), findsOneWidget);
    // Readable sentences, not a JSON blob.
    expect(find.text('تسوس بسيط في الضرس السفلي'), findsOneWidget);
    expect(find.text('تنظيف وحشوة، ومتابعة بعد أسبوعين.'), findsOneWidget);
    expect(find.textContaining('عُدّل'), findsOneWidget);

    // Everything the visit carries, reached the way a patient reaches it.
    final Finder scroll = find.byType(Scrollable).first;
    await tester.scrollUntilVisible(
      find.text('فتح السجل الكامل'),
      200,
      scrollable: scroll,
    );
    await tester.pumpAndSettle();
    // What the doctor ordered, and the files he attached.
    expect(find.text('الفحوصات والتحاليل'), findsOneWidget);
    expect(find.text('أشعة بانوراما'), findsOneWidget);
    expect(find.text('تحليل سكر صائم'), findsOneWidget);
    expect(find.text('تم'), findsOneWidget);
    expect(find.text('مطلوب'), findsOneWidget);
    expect(find.text('أشعة بانوراما.pdf'), findsOneWidget);
    expect(find.text('الضرس-بعد-الحشو.jpg'), findsOneWidget);
    expect(find.text('٢٤٣ كيلوبايت'), findsOneWidget);
    expect(find.textContaining('ميجابايت'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/56_details_record_ar.png'),
    );
  });

  testWidgets('a visit with no note says so, in words', (tester) async {
    final harness = Harness(backend: FakeBackend()..completed = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt-none')),
    );
    await tester.pumpAndSettle();

    expect(find.text('السجل الطبي'), findsOneWidget);
    expect(find.text('لا يوجد سجل طبي لهذه الزيارة'), findsOneWidget);
    expect(find.text('فتح السجل الكامل'), findsNothing);
  });

  testWidgets('a live booking carries no record section at all', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    expect(find.text('السجل الطبي'), findsNothing);
  });

  testWidgets('a note that cannot be read says so and can be asked for again', (
    tester,
  ) async {
    final backend = FakeBackend()..completed = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    backend.offline = true;
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt-done')),
    );
    await tester.pumpAndSettle();

    // The whole page failed, so the retry is the page's own.
    expect(find.text('لا يوجد اتصال'), findsWidgets);

    backend.offline = false;
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'حاول مرة أخرى').first);
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'حاول مرة أخرى').first);
    await tester.pumpAndSettle();
    expect(find.text('تسوس بسيط في الضرس السفلي'), findsOneWidget);
  });

  testWidgets('a file that will not open says so instead of doing nothing', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..completed = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt-done')),
    );
    await tester.pumpAndSettle();

    // No phone behind the test, so the link is captured and refused.
    String? opened;
    debugLinkOpener = (String url) async {
      opened = url;
      return false;
    };
    addTearDown(() => debugLinkOpener = null);

    await tester.ensureVisible(find.text('أشعة بانوراما.pdf'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('أشعة بانوراما.pdf'));
    await tester.pumpAndSettle();

    // The row hands over the signed link the API minted, not a path of ours.
    expect(opened, 'https://files.example.test/att1?signature=xyz');
    expect(find.text('تعذّر فتح الملف. حاول مرة أخرى.'), findsOneWidget);
  });

  testWidgets('the record tab lists the visits that have a note', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MedicalRecordTab()));
    await tester.pumpAndSettle();

    expect(find.text('سجلي الطبي'), findsOneWidget);
    expect(find.text('BK-PAST'), findsNothing);

    await tester.tap(find.byType(InkWell).first);
    await tester.pumpAndSettle();

    expect(find.byType(MedicalRecordPage), findsOneWidget);
    expect(find.text('تسوس بسيط في الضرس السفلي'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('أشعة بانوراما.pdf'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('أشعة بانوراما.pdf'), findsOneWidget);
  });

  testWidgets('the same section reads in English, left to right', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..completed = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('en'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt-done')),
    );
    await tester.pumpAndSettle();

    expect(find.text('Medical record'), findsOneWidget);
    expect(find.text('Diagnosis'), findsOneWidget);
    expect(find.text("Doctor's notes"), findsOneWidget);
    expect(find.text('Attachments'), findsOneWidget);
    expect(find.text('243 KB'), findsOneWidget);
    expect(find.text('1.3 MB'), findsOneWidget);
  });
}
