import 'dart:ui';

import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Screens resolve their requests in a microtask; a spinner would keep
/// pumpAndSettle spinning forever, so the tests pump in fixed steps instead.
Future<void> settle(WidgetTester tester, {int steps = 8}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('signing in reaches the shell', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.byType(SignInPage), findsOneWidget);

    await tester.tap(find.widgetWithText(TextButton, 'الدخول بالهاتف وكلمة المرور'));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).first, '1555614624');
    await tester.enterText(find.byType(TextFormField).last, 'password1234');
    await tester.tap(find.widgetWithText(FilledButton, 'تسجيل الدخول'));
    await settle(tester);

    expect(find.text('Smile Clinic'), findsWidgets);
    expect(backend.requestedPaths, contains('POST /api/v1/auth/patient/login'));
  });

  testWidgets('the whole patient path: clinic, service, slot, confirm', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.locale.setLocale(const Locale('en'));
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.text('Smile Clinic'), findsWidgets);

    // The clinic's own name now appears twice on the home screen: once on the
    // next-appointment card and once on its card in the clinics row. The row is
    // the one below, so take the second.
    await tester.tap(find.text('Smile Clinic').at(1));
    await settle(tester);
    expect(find.text('Dental checkup'), findsOneWidget);
    expect(find.text('EGP 350'), findsOneWidget);

    await tester.tap(find.widgetWithText(OutlinedButton, 'Book an appointment'));
    await settle(tester);
    expect(find.text('Choose a time'), findsOneWidget);

    await tester.tap(find.textContaining('10:00 AM'));
    await tester.pump();

    await tester.tap(find.widgetWithText(FilledButton, 'Continue'));
    await settle(tester);
    expect(find.text('Confirm booking'), findsWidgets);

    await tester.tap(find.widgetWithText(FilledButton, 'Confirm and book'));
    await settle(tester);

    expect(find.text('Booking confirmed'), findsOneWidget);
    expect(backend.bookings, 1);
    expect(backend.idempotencyKeys, hasLength(1));
    expect(backend.idempotencyKeys.single, startsWith('mobile-'));

    await tester.tap(find.widgetWithText(FilledButton, 'View booking'));
    await settle(tester);
    expect(find.text('Booking details'), findsOneWidget);
  });

  testWidgets('the bookings tab opens with its two states', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    await tester.tap(find.byIcon(Icons.calendar_month_outlined));
    await settle(tester);

    expect(find.text('حجوزاتي'), findsWidgets);
    expect(find.text('القادمة'), findsOneWidget);
  });

  testWidgets('a short number never reaches the API', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend, token: null);
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    await tester.tap(find.widgetWithText(TextButton, 'الدخول بالهاتف وكلمة المرور'));
    await settle(tester);

    await tester.enterText(find.byType(TextFormField).first, '123');
    await tester.enterText(find.byType(TextFormField).last, 'password1234');
    await tester.tap(find.widgetWithText(FilledButton, 'تسجيل الدخول'));
    await settle(tester);

    expect(find.textContaining('هذا الرقم غير صحيح'), findsOneWidget);
    expect(backend.requestedPaths, isNot(contains('POST /api/v1/auth/patient/login')));
  });
}
