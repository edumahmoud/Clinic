import 'package:clinicflow/core/errors.dart';
import 'package:clinicflow/core/net/api_exception.dart';
import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

/// What the sign-up and sign-in screens say when the API refuses for a reason it
/// named.
///
/// The API answers with a machine-readable reason and a sentence of its own: a
/// number that already has an account, a name left empty, a code that expired,
/// attempts used up. Collapsing all of that into «راجع البيانات وحاول مرة أخرى»
/// leaves the patient guessing at a form that is already filled in correctly.
void main() {
  setUpAll(() async {
    await loadTestFonts();
    await initializeDateFormatting();
  });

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

  /// Fills the registration form and taps the button, stopping short of the
  /// code screen.
  Future<void> submitRegistration(
    WidgetTester tester, {
    required String phone,
    String name = 'Nour Hassan',
  }) async {
    await tester.enterText(find.byType(TextFormField).at(0), name);
    await tester.enterText(find.byType(TextFormField).at(1), phone);
    await tester.enterText(
      find.byType(TextFormField).at(2),
      'a long enough password',
    );
    await tester.enterText(
      find.byType(TextFormField).at(3),
      'a long enough password',
    );
    await pickBirthDate(tester);
    await tester.ensureVisible(
      find.widgetWithText(FilledButton, 'إنشاء الحساب'),
    );
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'إنشاء الحساب'));
    await settle(tester);
  }

  group('creating an account', () {
    testWidgets('a number that already has one says so, under the phone field', (
      tester,
    ) async {
      final backend = FakeBackend();
      final harness = Harness(backend: backend, token: null);
      await tester.pumpWidget(harness.screen(const RegisterPage()));
      await settle(tester);

      // The fake answers the way the live API does: 422, reason `phone_taken`.
      await submitRegistration(tester, phone: '1000000000');

      expect(
        find.text('هذا الرقم مسجل بحساب بالفعل. سجّل الدخول بدلًا من ذلك.'),
        findsOneWidget,
      );
      expect(find.textContaining('راجع البيانات'), findsNothing);
      expect(find.textContaining('This mobile number'), findsNothing);
    });

    testWidgets('a missing name is named, not «check the details»', (
      tester,
    ) async {
      final backend = FakeBackend()..refuseRegisterWith = 'name_required';
      final harness = Harness(backend: backend, token: null);
      await tester.pumpWidget(harness.screen(const RegisterPage()));
      await settle(tester);

      await submitRegistration(tester, phone: '1112223334');

      expect(find.text('اكتب اسمك (حرفان على الأقل).'), findsOneWidget);
      expect(find.textContaining('راجع البيانات'), findsNothing);
    });

    testWidgets('a number the API calls invalid is named as one', (
      tester,
    ) async {
      final backend = FakeBackend()..refuseRegisterWith = 'phone_invalid';
      final harness = Harness(backend: backend, token: null);
      await tester.pumpWidget(harness.screen(const RegisterPage()));
      await settle(tester);

      await submitRegistration(tester, phone: '1112223334');

      expect(
        find.text(
          'هذا الرقم غير صحيح. أحد عشر رقمًا، يبدأ بـ ٠١٠ أو ٠١١ أو ٠١٢ أو ٠١٥.',
        ),
        findsOneWidget,
      );
      expect(find.textContaining('راجع البيانات'), findsNothing);
    });
  });

  group('the code that writes the account', () {
    Future<void> enterCode(WidgetTester tester, FakeBackend backend) async {
      final harness = Harness(backend: backend, token: null);
      await tester.pumpWidget(
        harness.screen(
          RegistrationVerificationPage(
            phone: '+201112223334',
            onVerify: (String code) => harness.session.completeRegistration(
              phone: '+201112223334',
              code: code,
            ),
          ),
        ),
      );
      await settle(tester);
      await tester.enterText(find.byType(TextField).first, '000000');
      await settle(tester);
    }

    testWidgets('an expired code says it expired, not that it is wrong', (
      tester,
    ) async {
      await enterCode(tester, FakeBackend()..refuseVerifyWith = 'code_expired');

      expect(find.text('انتهت صلاحية الكود. اطلب كودًا جديدًا.'), findsOneWidget);
      expect(find.text('هذا الرمز غير صحيح.'), findsNothing);
    });

    testWidgets('used-up attempts say which limit, not «too many tries»', (
      tester,
    ) async {
      await enterCode(
        tester,
        FakeBackend()
          ..refuseVerifyWith = 'code_attempts_exhausted'
          ..refuseVerifyStatus = 429,
      );

      expect(
        find.text('محاولات كثيرة غير صحيحة. اطلب كودًا جديدًا.'),
        findsOneWidget,
      );
      expect(find.textContaining('محاولات كثيرة. انتظر'), findsNothing);
    });

    testWidgets('a number taken while the code was in flight says that', (
      tester,
    ) async {
      await enterCode(tester, FakeBackend()..refuseVerifyWith = 'phone_taken');

      expect(
        find.text('هذا الرقم مسجل بحساب بالفعل. سجّل الدخول بدلًا من ذلك.'),
        findsOneWidget,
      );
      expect(find.text('هذا الرمز غير صحيح.'), findsNothing);
    });

    testWidgets('a 422 with no reason the app knows is still a wrong code', (
      tester,
    ) async {
      await enterCode(tester, FakeBackend()..refuseVerifyWith = 'something_new');

      expect(find.text('هذا الرمز غير صحيح.'), findsOneWidget);
      expect(find.textContaining('راجع البيانات'), findsNothing);
    });
  });

  group('signing in', () {
    testWidgets('the code door says a number has no account, not «check the '
        'details»', (tester) async {
      final backend = FakeBackend()
        ..refuseCodeWith = 'phone_not_registered'
        ..refuseCodeStatus = 422;
      final harness = Harness(backend: backend);
      await tester.pumpWidget(harness.screen(const SignInPage()));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField).first, '01002012723');
      await tester.pumpAndSettle();
      await tester.tap(find.text('إرسال رمز التحقق'));
      await tester.pumpAndSettle();

      expect(find.text('هذا الرقم غير مسجل. سجّل حسابك أولًا.'), findsOneWidget);
      expect(find.textContaining('راجع البيانات'), findsNothing);
    });

    testWidgets('a registration past its limit says which limit', (
      tester,
    ) async {
      final backend = FakeBackend()
        ..refuseRegisterWith = 'registration_limit_reached'
        ..refuseRegisterStatus = 429;
      final harness = Harness(backend: backend, token: null);
      await tester.pumpWidget(harness.screen(const RegisterPage()));
      await settle(tester);

      await submitRegistration(tester, phone: '1112223334');

      expect(
        find.text('طلبت التسجيل مرات كثيرة على هذا الرقم. حاول بعد ساعة.'),
        findsOneWidget,
      );
      expect(find.textContaining('محاولات كثيرة. انتظر'), findsNothing);
    });

    testWidgets('a number with no account is sent to registering', (
      tester,
    ) async {
      final backend = FakeBackend()..refuseLoginWith = 'phone_not_registered';
      final harness = Harness(backend: backend);
      await tester.pumpWidget(harness.screen(const PasswordSignInPage()));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField).at(0), '01002012723');
      await tester.enterText(find.byType(TextField).at(1), 'password1234');
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'تسجيل الدخول'));
      await tester.pumpAndSettle();

      expect(find.text('هذا الرقم غير مسجل. سجّل حسابك أولًا.'), findsOneWidget);
      expect(find.textContaining('راجع البيانات'), findsNothing);
    });
  });

  group('the sentence for a failure', () {
    Future<void> show(WidgetTester tester, Object error) async {
      final harness = Harness(backend: FakeBackend(), token: null);
      await tester.pumpWidget(
        harness.screen(
          Builder(
            builder: (BuildContext context) => Text(describeFailure(context, error)),
          ),
        ),
      );
      await tester.pump();
    }

    testWidgets('a 422 the app cannot name keeps the generic sentence', (
      tester,
    ) async {
      await show(
        tester,
        ApiException(statusCode: 422, message: 'The given data was invalid.'),
      );

      expect(find.text('راجع البيانات وحاول مرة أخرى.'), findsOneWidget);
    });

    testWidgets('a 429 that names its limit says the limit', (tester) async {
      await show(
        tester,
        ApiException(
          statusCode: 429,
          message: 'Too many requests.',
          reason: 'code_recently_sent',
        ),
      );

      expect(
        find.text(
          'أُرسل كود قبل لحظات. انتظر انتهاء العدّاد قبل طلب كود آخر.',
        ),
        findsOneWidget,
      );
    });
  });
}
