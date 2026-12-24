import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «حسابي» is four groups, not one long list: who the patient is, what the
/// clinic knows about his health, what he prefers, and the way out. And the
/// health file is one block on that page - a second copy would read as a bug.
void main() {
  testWidgets('four named groups, and the health file appears once', (
    tester,
  ) async {
    // Tall enough that every group is laid out at once, so the count is of the
    // page, not of what happened to be on screen.
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    expect(find.text('البيانات الشخصية'), findsOneWidget);
    expect(find.text('المعلومات الصحية'), findsOneWidget);
    expect(find.text('التفضيلات'), findsOneWidget);
    expect(find.text('الحساب'), findsOneWidget);

    // The health group is one wide button that opens the file, and nothing
    // else: blood type, allergies, medication and the chronic list live inside
    // the file, so repeating them on this page said the same thing twice.
    expect(find.text('افتح الملف'), findsNothing);
    expect(find.text('الملف الصحي'), findsNothing);
    expect(find.text('المعلومات الصحية'), findsOneWidget);
    expect(find.text('فصيلة الدم'), findsNothing);
    expect(find.text('الحساسية'), findsNothing);
    expect(find.text('أدوية حالية'), findsNothing);
    expect(find.text('أمراض مزمنة'), findsNothing);

    // And the groups run in that order down the page.
    final double personal = tester.getTopLeft(find.text('البيانات الشخصية')).dy;
    final double health = tester.getTopLeft(find.text('المعلومات الصحية')).dy;
    final double preferences = tester.getTopLeft(find.text('التفضيلات')).dy;
    final double account = tester.getTopLeft(find.text('الحساب')).dy;
    expect(personal, lessThan(health));
    expect(health, lessThan(preferences));
    expect(preferences, lessThan(account));
  });
}
