import 'dart:io';

import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:clinicflow/features/booking/ui/service_doctors_page.dart';
import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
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

    final harness = Harness(
      backend: FakeBackend()
        ..doctorApology = true
        ..siblingDoctor = true,
    );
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

  testWidgets('another doctor opens the doctors who give the same service', (
    tester,
  ) async {
    final backend = FakeBackend()
      ..doctorApology = true
      ..siblingDoctor = true;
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

    // The catalogue's other doctor for this service, with their own calendar.
    expect(find.byType(ServiceDoctorsPage), findsOneWidget);
    expect(find.text('د. عمر فتحي'), findsOneWidget);
    // A flow that exists on the server: the availability route, not a
    // per-appointment one that never shipped.
    expect(
      backend.requestedPaths.any(
        (String p) => p.contains('/marketplace/offerings/off2/availability'),
      ),
      isTrue,
    );
    expect(
      backend.requestedPaths.any((String p) => p.endsWith('/alternatives')),
      isFalse,
    );
  });

  testWidgets('the same doctor opens the slot picker on this visit', (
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
      find.text('أقرب موعد عند نفس الطبيب'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('أقرب موعد عند نفس الطبيب'));
    await tester.pumpAndSettle();

    // The reschedule flow the page already uses: this visit's own offering,
    // and the availability the live API serves for it.
    final SlotPickerPage picker = tester.widget<SlotPickerPage>(
      find.byType(SlotPickerPage),
    );
    expect(picker.offering.id, 'off1');
    expect(picker.rescheduleFor?.id, 'appt1');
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

  testWidgets('a centre with no other doctor for the service draws no second '
      'button', (tester) async {
    final backend = FakeBackend()..doctorApology = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(const BookingDetailsPage(appointmentId: 'appt1')),
    );
    await tester.pumpAndSettle();

    // The button that would promise another doctor is not there when the
    // catalogue has none: a button is only drawn when its answer exists.
    await tester.scrollUntilVisible(
      find.text('أقرب موعد عند نفس الطبيب'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(find.text('أقرب موعد عند نفس الطبيب'), findsOneWidget);
    expect(find.text('أقرب موعد عند طبيب آخر'), findsNothing);
  });
}
