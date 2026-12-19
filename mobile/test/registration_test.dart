import 'package:clinicflow/features/auth/data/session_controller.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 8}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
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
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(find.text('كلمتا المرور مش زي بعض.'), findsOneWidget);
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
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);

    expect(backend.registeredName, 'Nour Hassan');
    expect(backend.registeredPhone, '1112223334');
    expect(find.text('تأكيد رقم الموبايل'), findsOneWidget);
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
      expiresInSeconds: 0,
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
      expiresInSeconds: 0,
    )));
    await settle(tester);

    await tester.enterText(find.byType(TextField), '123');
    await settle(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'تأكيد الرقم'));
    await settle(tester);

    expect(calls, 0);
    expect(find.text('الكود مش صح.'), findsOneWidget);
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
}
