import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/shell/ui/app_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

void main() {
  testWidgets('back walks back through the app instead of closing it', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signedOut();
    await tester.pumpWidget(harness.app());
    await tester.pumpAndSettle();

    // The sign-in screen is the root: one press says what a second one does,
    // and the app stays open.
    expect(find.byType(SignInPage), findsOneWidget);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.byType(SignInPage), findsOneWidget);
  });

  testWidgets('on an inner screen back goes one step, never out', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.app());
    await tester.pumpAndSettle();

    expect(find.byType(AppShell), findsOneWidget);

    // From a tab that is not home, back lands on home and the app is still here.
    await tester.tap(find.text('حسابي'));
    await tester.pumpAndSettle();
    expect(find.text('حسابي'), findsWidgets);

    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.byType(AppShell), findsOneWidget);
    expect(find.text('أهلاً'), findsWidgets);

    // The home tab is the only place back can leave, and it asks first.
    await tester.binding.handlePopRoute();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.byType(AppShell), findsOneWidget);
    expect(find.text('اضغط مرة أخرى للخروج'), findsOneWidget);
  });
}
