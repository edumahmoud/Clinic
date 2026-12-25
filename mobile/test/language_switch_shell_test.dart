import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The language switch in «حسابي», walked inside the real app: the tab is
/// opened, a pill is tapped, and the words on the screen change in the same
/// frame. A control that changes a stored value but not the screen is a control
/// that does nothing.
void main() {
  testWidgets('tapping a language pill changes the screen, not just a value', (
    tester,
  ) async {
    // The phone in the recording: 480 by 1046.
    tester.view.physicalSize = const Size(480, 1046);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.app());
    await tester.pumpAndSettle();

    // Walk to the account tab.
    await tester.tap(find.text('حسابي').last);
    await tester.pumpAndSettle();
    expect(find.byType(AccountPage), findsOneWidget);

    // The page is in فصحى.
    expect(find.text('اللغة'), findsOneWidget);

    await tester.dragUntilVisible(
      find.text('English'),
      find.byType(CustomScrollView),
      const Offset(0, -200),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('English'));
    await tester.pumpAndSettle();

    expect(harness.locale.tag, 'en');
    // The screen answered the tap: the chosen pill carries the tick, and the app
    // is reading English from now on. العامية is not offered at all.
    expect(
      find.descendant(
        of: find.ancestor(
          of: find.text('English'),
          matching: find.byType(InkWell),
        ),
        matching: find.byIcon(Icons.check_rounded),
      ),
      findsOneWidget,
    );
    expect(find.text('العربية (عامية)'), findsNothing);
    // The page is in English now, so the label reads English too.
    expect(find.text('Language'), findsOneWidget);
  });
}
