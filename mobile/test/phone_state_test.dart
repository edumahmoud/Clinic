import 'dart:io';

import 'package:clinicflow/core/errors.dart';
import 'package:clinicflow/core/net/api_exception.dart';
import 'package:clinicflow/features/booking/ui/confirm_booking_page.dart';
import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The offering the booking screens are given, read out of the fake catalogue.
Offering _offering(FakeBackend backend) => Offering.fromJson(
  (backend.catalogue(FakeBackend.previewProviderId)['offerings'] as List<dynamic>)
          .first
      as Map<String, dynamic>,
);

Slot _slot() => Slot.fromJson(<String, dynamic>{
  'id': 'slot-1',
  'starts_at': '2027-03-10T08:00:00Z',
  'ends_at': '2027-03-10T08:30:00Z',
});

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
  setUpAll(_loadFonts);

  group('a refusal the API explains', () {
    test('a 403 with the phone reason is a phone problem, not a closed door', () {
      final error = ApiException(
        statusCode: 403,
        message: 'تأكد رقم الهاتف الأول قبل الحجز',
        reason: 'phone_unverified',
      );
      expect(isPhoneUnverified(error), isTrue);
    });

    test('the same refusal with no reason is read from its sentence', () {
      final error = ApiException(
        statusCode: 403,
        message: 'تأكد رقم الهاتف الأول قبل الحجز',
      );
      expect(isPhoneUnverified(error), isTrue);
    });

    test('a plain 403 is not a phone problem', () {
      final error = ApiException(statusCode: 403, message: 'Forbidden');
      expect(isPhoneUnverified(error), isFalse);
    });

    test('a network failure is not a phone problem', () {
      final error = ApiException(
        statusCode: null,
        message: 'offline',
        isNetwork: true,
      );
      expect(isPhoneUnverified(error), isFalse);
    });
  });

  testWidgets('the account says the number is confirmed', (tester) async {
    final backend = FakeBackend();
    backend.patient['phone_verified_at'] = '2026-12-19T20:00:00+00:00';
    backend.user['phone_verified_at'] = '2026-12-19T20:00:00+00:00';
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    // A small tick beside the number, not a line of its own.
    expect(find.byIcon(Icons.check_circle_rounded), findsWidgets);
    expect(find.text('الرقم غير مؤكد'), findsNothing);
  });

  testWidgets('an unconfirmed number says so, and offers the way to fix it', (
    tester,
  ) async {
    final backend = FakeBackend();
    backend.patient['phone_verified_at'] = null;
    backend.user['phone_verified_at'] = null;
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    expect(find.text('الرقم غير مؤكد'), findsOneWidget);
    expect(find.text('تأكيد الرقم'), findsOneWidget);
  });

  testWidgets('golden: an unconfirmed number, inline with the number', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend();
    backend.patient['phone_verified_at'] = null;
    backend.user['phone_verified_at'] = null;
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/55_account_phone_unconfirmed_ar.png'),
    );
  });

  testWidgets('the account shows the number of the account it is showing', (
    tester,
  ) async {
    final backend = FakeBackend();
    backend.user['phone'] = '+201555614624';
    backend.patient['phone'] = '+201150804903';
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    // The account's own number, and the record's when the two disagree.
    expect(find.text('+201555614624'), findsOneWidget);
    expect(
      find.text('الملف الطبي مسجل برقم +201150804903'),
      findsOneWidget,
    );
  });

  testWidgets('a refused booking says why and stops the button', (
    tester,
  ) async {
    final backend = FakeBackend()..refuseBookingForPhone = true;
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(
      harness.screen(
        ConfirmBookingPage(
          offering: _offering(backend),
          slot: _slot(),
          providerName: 'مركز إتقان لطب الأسنان',
          serviceName: 'متابعة',
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.ancestor(of: find.byWidgetPredicate((Widget w) => w is Text && (w.data ?? '').startsWith('تأكيد الحجز')), matching: find.byType(FilledButton)));
    await tester.pumpAndSettle();

    expect(
      find.text('لا يمكن تأكيد الحجز قبل تأكيد رقم الهاتف.'),
      findsOneWidget,
    );
    // The contradiction he saw: a banner saying the part is not open to the
    // account over a button that still worked.
    expect(find.text('هذا الجزء غير متاح لحسابك.'), findsNothing);
    expect(find.text('تأكيد الرقم'), findsOneWidget);

    // The banner pushed the button below the fold, and a list builds only what
    // it shows: scroll to it before reading it.
    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await tester.pumpAndSettle();
    final FilledButton cta = tester.widget<FilledButton>(
      find.ancestor(of: find.byWidgetPredicate((Widget w) => w is Text && (w.data ?? '').startsWith('تأكيد الحجز')), matching: find.byType(FilledButton)),
    );
    expect(
      cta.onPressed,
      isNull,
      reason: 'the button stops while it cannot work',
    );
  });

  testWidgets('a reschedule the API refuses offers the code, not a dead retry', (
    tester,
  ) async {
    final backend = FakeBackend()..refuseAvailabilityForPhone = true;
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: _offering(backend),
          providerName: 'مركز إتقان لطب الأسنان',
          serviceName: 'متابعة',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('أكّد رقم هاتفك أولًا.'), findsOneWidget);
    expect(find.text('تأكيد الرقم'), findsOneWidget);
    expect(find.text('حاول مرة أخرى'), findsOneWidget);
  });

  testWidgets('the specialties tab reads the specialties route', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(
      harness.screen(
        DepartmentsPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await tester.pumpAndSettle();

    // «كشف» has a doctor reachable, so it is a row. «تقويم» has none, and is a
    // row that says so rather than a row the tab hides.
    expect(find.text('تقويم أسنان'), findsOneWidget);
    expect(find.text('تقويم'), findsOneWidget);
    expect(find.text('لا يوجد أطباء'), findsWidgets);
    expect(find.text('لا توجد تخصصات بعد'), findsNothing);
    expect(
      backend.requestedPaths.any(
        (String path) => path.endsWith('/specialties'),
      ),
      isTrue,
      reason: 'the tab asks the specialties route',
    );
  });

  testWidgets('a specialties request that failed says so, and offers a retry', (
    tester,
  ) async {
    // Both routes down: the tab keeps the departments the catalogue names and
    // says the refresh failed, instead of claiming the centre has none.
    final backend = FakeBackend()
      ..failSpecialties = true
      ..failCategories = true;
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(
      harness.screen(
        DepartmentsPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Not "no departments yet": the request failed, the screen says so, and
    // the departments the catalogue still knows are shown under it.
    expect(find.text('لا توجد تخصصات بعد'), findsNothing);
    expect(
      find.text('تعذّر تحديث التخصصات الآن. هذه آخر تخصصات معروفة.'),
      findsOneWidget,
    );
    expect(find.text('كشف'), findsOneWidget);
  });
}
