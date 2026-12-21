import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// A code that did not arrive is not always the patient's number. The app says
/// what the API said: a provider that refused gets «the code could not be sent
/// right now» and the password door, and only a number the provider cannot
/// reach gets told to check the number.
void main() {
  Future<Harness> openSignIn(WidgetTester tester, FakeBackend backend) async {
    final harness = Harness(backend: backend);
    await tester.pumpWidget(harness.screen(const SignInPage()));
    await tester.pumpAndSettle();
    return harness;
  }

  Future<void> askForCode(WidgetTester tester) async {
    await tester.enterText(find.byType(TextField).first, '01002012723');
    await tester.pumpAndSettle();
    await tester.tap(find.text('إرسال رمز التحقق'));
    await tester.pumpAndSettle();
  }

  testWidgets('a production «sent: false» is not a verdict on the number', (
    tester,
  ) async {
    // The API answers `sent: false` on every production request because it does
    // not report delivery on that route. The screen must still open the code
    // screen instead of telling the patient their number cannot receive it.
    final harness = await openSignIn(tester, FakeBackend());
    await askForCode(tester);

    expect(find.text('رمز التحقق'), findsOneWidget);
    expect(
      find.textContaining('لا يستقبل رسائل واتساب'),
      findsNothing,
      reason: 'the number was blamed for a message the API never reported on',
    );
  });

  testWidgets('a provider that used up its trial says so and offers the password',
      (tester) async {
    final backend = FakeBackend()
      ..deliveryStatus = 'failed'
      ..deliveryReason = 'provider_credit_exhausted';
    await openSignIn(tester, backend);
    await askForCode(tester);

    // The delivery check runs a few seconds after the screen opens.
    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();

    expect(find.textContaining('تعذّر إرسال الكود الآن'), findsOneWidget);
    expect(find.textContaining('لا يستقبل رسائل واتساب'), findsNothing);
    expect(find.text('الدخول بالهاتف وكلمة المرور'), findsOneWidget);

    await tester.tap(find.text('الدخول بالهاتف وكلمة المرور'));
    await tester.pumpAndSettle();
    expect(find.byType(PasswordSignInPage), findsOneWidget);
  });

  testWidgets('a number the provider cannot reach still gets the number message',
      (tester) async {
    final backend = FakeBackend()
      ..deliveryStatus = 'failed'
      ..deliveryReason = 'provider_number_unreachable';
    await openSignIn(tester, backend);
    await askForCode(tester);

    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();

    expect(find.textContaining('لا يستقبل رسائل واتساب'), findsOneWidget);
    expect(find.textContaining('تعذّر إرسال الكود الآن'), findsNothing);
  });

  testWidgets('the API reason is shown when it refuses the request itself', (
    tester,
  ) async {
    final backend = FakeBackend()..refuseCodeWith = 'provider_credit_exhausted';
    await openSignIn(tester, backend);
    await askForCode(tester);

    expect(find.textContaining('تعذّر إرسال الكود الآن'), findsOneWidget);
    expect(find.text('الدخول بالهاتف وكلمة المرور'), findsOneWidget);
  });

  Future<void> openPasswordDoor(WidgetTester tester, FakeBackend backend) async {
    final harness = Harness(backend: backend);
    await tester.pumpWidget(harness.screen(const PasswordSignInPage()));
    await tester.pumpAndSettle();
  }

  testWidgets('a wrong password is named, not «check your data»', (
    tester,
  ) async {
    final backend = FakeBackend()..refuseLoginWith = 'credentials_invalid';
    await openPasswordDoor(tester, backend);
    await tester.enterText(find.byType(TextField).at(0), '01002012723');
    await tester.enterText(find.byType(TextField).at(1), 'wrongpassword');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'تسجيل الدخول'));
    await tester.pumpAndSettle();

    expect(find.text('رقم الموبايل أو كلمة المرور غير صحيحة.'), findsOneWidget);
    expect(find.textContaining('راجع البيانات'), findsNothing);
  });

  testWidgets('a staff account is told where it can sign in', (tester) async {
    final backend = FakeBackend()..refuseLoginWith = 'staff_account';
    await openPasswordDoor(tester, backend);
    await tester.enterText(find.byType(TextField).at(0), '01002012723');
    await tester.enterText(find.byType(TextField).at(1), 'wrongpassword');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'تسجيل الدخول'));
    await tester.pumpAndSettle();

    expect(find.text('هذا حساب موظف. ادخل من نسخة الويب.'), findsOneWidget);
  });
}
