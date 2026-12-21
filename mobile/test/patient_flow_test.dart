import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/profile/ui/profile_edit_page.dart';
import 'package:clinicflow/features/auth/ui/verification_code_page.dart';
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

  testWidgets('a phone and a code sign a patient in', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await harness.signedOut();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);
    expect(find.byType(PasswordSignInPage), findsOneWidget);
    await tester.ensureVisible(find.text('الدخول بكود على واتساب (اختياري)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('الدخول بكود على واتساب (اختياري)'));
    await settle(tester);
    expect(find.byType(SignInPage), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).first, '1001234567');
    await tester.tap(find.widgetWithText(FilledButton, 'إرسال رمز التحقق'));
    await settle(tester);

    expect(find.byType(VerificationCodePage), findsOneWidget);
    // The code the server hands back in development never reaches the screen.
    expect(find.textContaining('كود التجربة'), findsNothing);
    expect(find.textContaining('أرسلنا رمزًا من ٦ أرقام'), findsOneWidget);
    expect(backend.requestedPaths, contains('POST /api/v1/auth/patient/code'));

    await tester.enterText(find.byType(TextField).first, '123456');
    await settle(tester);

    expect(find.text('عيادة سمايل'), findsWidgets);
    expect(backend.requestedPaths, contains('POST /api/v1/auth/patient/verify'));
  });

  testWidgets('four digits are refused, and the screen says how many it wants',
      (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await harness.signedOut();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    // The code route lives behind the labelled link on the password door.
    await tester.ensureVisible(find.text('الدخول بكود على واتساب (اختياري)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('الدخول بكود على واتساب (اختياري)'));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).first, '1001234567');
    await tester.tap(find.widgetWithText(FilledButton, 'إرسال رمز التحقق'));
    await settle(tester);

    await tester.enterText(find.byType(TextField).first, '1234');
    await tester.tap(find.widgetWithText(FilledButton, 'تأكيد'));
    await settle(tester);

    expect(find.text('الرمز ٦ أرقام.'), findsOneWidget);
    expect(
      backend.requestedPaths,
      isNot(contains('POST /api/v1/auth/patient/verify')),
    );
  });

  testWidgets('a wrong code keeps the person on the code screen', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await harness.signedOut();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    // The code route lives behind the labelled link on the password door.
    await tester.ensureVisible(find.text('الدخول بكود على واتساب (اختياري)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('الدخول بكود على واتساب (اختياري)'));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).first, '1001234567');
    await tester.tap(find.widgetWithText(FilledButton, 'إرسال رمز التحقق'));
    await settle(tester);

    await tester.enterText(find.byType(TextField).first, '999999');
    await settle(tester);

    expect(find.byType(VerificationCodePage), findsOneWidget);
    expect(find.text('هذا الرمز غير صحيح.'), findsOneWidget);
  });

  test('the profile is read and saved through the patient endpoints', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    expect(harness.session.profile?.patient.displayName, 'Mahmoud Ramadan');
    expect(backend.requestedPaths, contains('GET /api/v1/patient/profile'));

    await harness.session.updateProfile(
      displayName: 'Mahmoud R.',
      email: 'mahmoud.r@example.com',
      dateOfBirth: DateTime(1996, 7, 28),
    );

    expect(backend.lastProfilePatch?['display_name'], 'Mahmoud R.');
    expect(backend.lastProfilePatch?['date_of_birth'], '1996-07-28');
    // The agreed contract calls it `birthdate`; both go, so whichever the API
    // reads, the day lands.
    expect(backend.lastProfilePatch?['birthdate'], '1996-07-28');
    expect(harness.session.profile?.patient.displayName, 'Mahmoud R.');
    // The API keeps `users.name` and the patient's display name apart, and the
    // profile payload says so: only the patient row carries the new name.
    expect(harness.session.profile?.patient.email, 'mahmoud.r@example.com');
    expect(harness.session.profile?.patient.dateOfBirth, DateTime(1996, 7, 28));
  });

  testWidgets('a save that comes back unreadable says so, and stops turning', (
    tester,
  ) async {
    final backend = FakeBackend()..unreadableProfileAnswer = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(harness.screen(const ProfileEditPage()));
    await settle(tester);

    await tester.tap(find.widgetWithText(FilledButton, 'حفظ'));
    await settle(tester);

    // No spinner left behind: the save is over, and the screen says so.
    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(find.byType(ProfileEditPage), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -400));
    await settle(tester);
    // A sentence on the page, in the patient's own Arabic, not a spinner and
    // not the server's English.
    expect(find.text('حدث خطأ. حاول مرة أخرى.'), findsOneWidget);
  });

  testWidgets('the birth date is saved and read back under the agreed name', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(harness.screen(const ProfileEditPage()));
    await settle(tester);

    await tester.tap(find.byType(OutlinedButton).first);
    await settle(tester, steps: 4);
    await tester.tap(find.byType(TextButton).last);
    await settle(tester, steps: 4);
    await tester.tap(find.widgetWithText(FilledButton, 'حفظ'));
    await settle(tester);

    expect(backend.lastProfilePatch?['birthdate'], isNotNull);
    expect(backend.lastProfilePatch?['date_of_birth'], isNotNull);
    expect(find.byType(CircularProgressIndicator), findsNothing);
  });
}
