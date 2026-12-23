import 'dart:ui';

import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/features/appointments/ui/my_plan_page.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The patient picks the register, and the screen speaks it. The two Arabic
/// sets are not decoration: a choice that leaves the same words on the screen
/// is not a choice.
void main() {
  testWidgets('العامية المصرية reads the patient their own words', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..emptyTreatmentPlans = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar', 'EG'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    expect(harness.locale.tag, 'ar-EG');
    expect(find.text('مفيش خطة علاج لسه'), findsOneWidget);
    expect(find.text('لا توجد خطة علاج بعد'), findsNothing);
  });

  testWidgets('فصحى reads the standard sentence for the same screen', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend()..emptyTreatmentPlans = true);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const MyPlanPage()));
    await tester.pumpAndSettle();

    expect(find.text('لا توجد خطة علاج بعد'), findsOneWidget);
    expect(find.text('مفيش خطة علاج لسه'), findsNothing);
  });

  testWidgets('the language switch offers all three and keeps the choice', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    // The switch sits below the health summary on this page, so on a phone
    // it is reached by scrolling - which is the point of the check that
    // follows: the choice is still on the screen, just further down.
    await tester.scrollUntilVisible(
      find.text('العربية (فصحى)'),
      240,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    // فصحى is the one the app opens in, so it is the one that is filled.
    expect(find.text('العربية (فصحى)'), findsOneWidget);
    expect(find.text('العربية (عامية)'), findsOneWidget);
    expect(find.text('English'), findsOneWidget);

    await tester.tap(find.text('العربية (عامية)'));
    await tester.pumpAndSettle();

    expect(harness.locale.tag, 'ar-EG');
    // And it is the tag that is remembered, not the Arabic language alone.
    expect(L10n.tagOf(harness.locale.locale), 'ar-EG');
  });
}
