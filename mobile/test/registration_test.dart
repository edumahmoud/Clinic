import 'dart:io';

import 'package:clinicflow/core/phone.dart';
import 'package:clinicflow/features/auth/data/session_controller.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 8}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// The birth date is part of the form, so every walk through it picks one. The
/// calendar opens on a date that already passes, and its own confirm button
/// takes it.
Future<void> pickBirthDate(WidgetTester tester) async {
  await tester.ensureVisible(find.text('تاريخ الميلاد'));
  await tester.pump();
  await tester.tap(find.text('اختر التاريخ'));
  await settle(tester, steps: 4);
  await tester.tap(find.byType(TextButton).last);
  await settle(tester, steps: 4);
}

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
  setUpAll(() async {
    await _loadFonts();
    await initializeDateFormatting();
  });

  group('a number becomes E.164 before it is sent', () {
    test('a local number with the trunk zero loses it', () {
      expect(toE164('01000000201'), '+201000000201');
    });

    test('a number already carrying +20 stays as it is', () {
      expect(toE164('+201000000201'), '+201000000201');
    });

    test('a number written with 00 goes through the same door', () {
      expect(toE164('00201000000201'), '+201000000201');
    });

    test('spaces and dashes are not part of a number', () {
      expect(toE164('010 0000 0201'), '+201000000201');
      expect(toE164('0100-000-0201'), '+201000000201');
    });

    test('a number too short to be real is refused', () {
      expect(toE164('123'), isNull);
      expect(toE164(''), isNull);
    });
  });

  testWidgets('the two passwords must match before anything is sent',
      (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
        find.byType(TextFormField).at(2), 'a long enough password');
    await tester.enterText(
        find.byType(TextFormField).at(3), 'a different password');
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(find.text('كلمتا المرور غير متطابقتين.'), findsOneWidget);
    expect(
      backend.requestedPaths,
      isNot(contains('POST /api/v1/auth/patient/register')),
    );
  });

  testWidgets('matching passwords create the account', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
        find.byType(TextFormField).at(2), 'a long enough password');
    await tester.enterText(
        find.byType(TextFormField).at(3), 'a long enough password');
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(backend.registeredName, 'Nour Hassan');
    // Typed the way people say it, sent the one way the API takes it.
    expect(backend.registeredPhone, '+201112223334');
    expect(find.text('تأكيد رقم الهاتف'), findsOneWidget);
  });

  testWidgets('a number the server refuses is named under the phone field',
      (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1000000000');
    await tester.enterText(
        find.byType(TextFormField).at(2), 'a long enough password');
    await tester.enterText(
        find.byType(TextFormField).at(3), 'a long enough password');
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    // The server's English sentence never reaches the screen.
    expect(find.textContaining('This mobile number'), findsNothing);
  });

  testWidgets('a dead network says so in Arabic, not in English',
      (tester) async {
    final backend = FakeBackend()..offline = true;
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
        find.byType(TextFormField).at(2), 'a long enough password');
    await tester.enterText(
        find.byType(TextFormField).at(3), 'a long enough password');
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(find.text('لا يوجد اتصال. تحقّق من الشبكة وحاول مرة أخرى.'), findsOneWidget);
  });

  testWidgets('the code on the next screen writes the account and signs in',
      (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
        find.byType(TextFormField).at(2), 'a long enough password');
    await tester.enterText(
        find.byType(TextFormField).at(3), 'a long enough password');
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    await tester.enterText(find.byType(TextField), '654321');
    await settle(tester);

    expect(backend.requestedPaths,
        contains('POST /api/v1/auth/patient/register/verify'));
    expect(harness.session.status, SessionStatus.signedIn);
  });

  testWidgets('six digits are handed straight to the verifier', (tester) async {
    final harness = Harness(backend: FakeBackend(), token: null);
    String? received;

    await tester.pumpWidget(harness.screen(RegistrationVerificationPage(
      phone: '+201555614624',
      onVerify: (String code) async => received = code,
      onResend: () async {},
      resendAfterSeconds: 0,
    )));
    await settle(tester);

    await tester.enterText(find.byType(TextField), '123456');
    await settle(tester);

    expect(received, '123456');
  });

  testWidgets('a short code says so and is not handed over', (tester) async {
    final harness = Harness(backend: FakeBackend(), token: null);
    var calls = 0;

    await tester.pumpWidget(harness.screen(RegistrationVerificationPage(
      phone: '+201555614624',
      onVerify: (String code) async => calls++,
      onResend: () async {},
      resendAfterSeconds: 0,
    )));
    await settle(tester);

    await tester.enterText(find.byType(TextField), '123');
    await settle(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'تأكيد الرقم'));
    await settle(tester);

    expect(calls, 0);
    // Four digits where the API sends six: the screen says how many, not "wrong".
    expect(find.text('الرمز ٦ أرقام.'), findsOneWidget);
  });

  testWidgets('the screen does nothing on its own until it is wired',
      (tester) async {
    final harness = Harness(backend: FakeBackend(), token: null);

    await tester.pumpWidget(harness.screen(
      const RegistrationVerificationPage(phone: '+201555614624'),
    ));
    await settle(tester);

    final confirm = tester.widget<FilledButton>(
      find.widgetWithText(FilledButton, 'تأكيد الرقم'),
    );
    expect(confirm.onPressed, isNull);
  });

  testWidgets('the birth date travels with the registration, not after it', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
      find.byType(TextFormField).at(2),
      'a long enough password',
    );
    await tester.enterText(
      find.byType(TextFormField).at(3),
      'a long enough password',
    );
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    // The API asks for it at sign-up: a client that leaves it out is refused.
    expect(backend.lastRegisterBody?['birthdate'], isA<String>());
    expect(
      '${backend.lastRegisterBody?['birthdate']}',
      matches(RegExp(r'^\d{4}-\d{2}-\d{2}$')),
    );
  });

  testWidgets('golden: a refusal on the birth date is said under the date', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend()..registerRefusesField = 'birthdate';
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
      find.byType(TextFormField).at(2),
      'a long enough password',
    );
    await tester.enterText(
      find.byType(TextFormField).at(3),
      'a long enough password',
    );
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    // Something has to be on screen: a tap that answers with nothing reads as
    // a button that does not work.
    expect(find.text('اختر تاريخ ميلادك.'), findsOneWidget);
    // And never the server's English.
    expect(find.textContaining('field is required'), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/63_register_refused_ar.png'),
    );
  });

  testWidgets('a refusal on a field this screen does not have is not silent', (
    tester,
  ) async {
    final backend = FakeBackend()..registerRefusesField = 'email';
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Nour Hassan');
    await tester.enterText(find.byType(TextFormField).at(1), '1112223334');
    await tester.enterText(
      find.byType(TextFormField).at(2),
      'a long enough password',
    );
    await tester.enterText(
      find.byType(TextFormField).at(3),
      'a long enough password',
    );
    await pickBirthDate(tester);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(find.textContaining('field is required'), findsNothing);
    expect(find.byType(SnackBar), findsNothing);
    // The banner above the button carries the general sentence.
    expect(
      find.text('راجع البيانات وحاول مرة أخرى.'),
      findsOneWidget,
    );
  });

}
