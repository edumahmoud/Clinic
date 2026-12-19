import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/auth/data/auth_repository.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:clinicflow/features/auth/ui/verification_code_page.dart';
import 'package:clinicflow/features/roles/ui/web_only_screen.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

/// The white page has to fill what the coral leaves: a short form is spread
/// over the screen instead of stopping halfway down it, and the terms hold the
/// bottom edge. These read the real boxes, so they catch a page that drifts
/// back to a dead block at the bottom.
void main() {
  setUpAll(loadTestFonts);

  Future<Harness> harnessFor(
    WidgetTester tester, {
    String locale = 'ar',
    Size size = const Size(390, 844),
  }) async {
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(Locale(locale));
    return harness;
  }

  for (final String locale in <String>['ar', 'en']) {
    testWidgets('the sign-in form is centred and the terms hold the bottom, '
        '$locale', (tester) async {
      final harness = await harnessFor(tester, locale: locale);
      await tester.pumpWidget(harness.screen(const SignInPage()));
      await tester.pump();

      final double headerBottom =
          tester.getRect(find.byType(CoralWaveHeader)).bottom;
      final double titleTop = tester.getRect(find.byType(AuthTitle)).top;
      final double formBottom =
          tester.getRect(find.byType(AuthTextLink)).bottom;
      final double footerTop = tester.getRect(find.byType(AuthFooter)).top;
      final double termsBottom = tester
          .getRect(find.byKey(const ValueKey<String>('auth.terms')))
          .bottom;

      final double above = titleTop - headerBottom;
      final double below = footerTop - formBottom;
      // ignore: avoid_print
      print('[$locale] above=$above below=$below termsBottom=$termsBottom');

      // The terms line sits on the bottom edge, inside the page's padding.
      expect(termsBottom, closeTo(844 - AppSpacing.xxl, 1));
      // Room above the heading, and no room left over under the form.
      expect(above, greaterThan(AppSpacing.xl));
      expect((above - below).abs(), lessThan(24),
          reason: 'the form is centred between the coral and the footer');
    });
  }

  testWidgets('a short screen scrolls instead of overflowing', (tester) async {
    final harness = await harnessFor(tester, size: const Size(360, 640));
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();

    expect(tester.takeException(), isNull);

    // The whole form is reachable: the page scrolls to its last line.
    final Finder scroll = find.byType(Scrollable).first;
    await tester.scrollUntilVisible(
      find.byType(AuthFooter),
      200,
      scrollable: scroll,
    );
    expect(find.byType(AuthFooter), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('the web-only notice sits in the middle of its page', (
    tester,
  ) async {
    final harness = await harnessFor(tester);
    await tester.pumpWidget(harness.screen(const WebOnlyScreen()));
    await tester.pump();

    expect(tester.takeException(), isNull);
    // The notice is one block, centred: what is above it and what is below it
    // are the same, so there is no dead band at either end.
    final Rect block = tester.getRect(find.byType(SingleChildScrollView));
    expect((block.top - (844 - block.bottom)).abs(), lessThan(2),
        reason: 'the notice is centred, not pushed to the top');
    expect(block.top, greaterThan(80));
  });

  for (final String locale in <String>['ar', 'en']) {
    testWidgets('create account ends on the phone, no scroll, $locale', (
      tester,
    ) async {
      final harness = await harnessFor(tester, locale: locale);
      await tester.pumpWidget(harness.screen(const RegisterPage()));
      await tester.pump();

      final ScrollPosition position =
          tester.state<ScrollableState>(find.byType(Scrollable).first).position;
      expect(position.maxScrollExtent, 0,
          reason: 'the whole form, footer included, fits a 390x844 phone');
      final Rect footer = tester.getRect(find.byType(AuthFooter));
      expect(footer.bottom, lessThanOrEqualTo(844 - AppSpacing.xxl));
    });
  }

  testWidgets('every auth page fills the page, footer or not', (tester) async {
    final List<Widget> pages = <Widget>[
      const PasswordSignInPage(),
      const RegisterPage(),
      RegistrationVerificationPage(
        phone: '+201555614624',
        onVerify: (String code) async {},
        onResend: () async {},
        resendAfterSeconds: 0,
      ),
      VerificationCodePage(
        challenge: CodeChallenge(
          phone: '+201555614624',
          expiresInSeconds: 300,
          sent: true,
          resendAfterSeconds: 60,
        ),
      ),
    ];
    for (final Widget page in pages) {
      final harness = await harnessFor(tester);
      await tester.pumpWidget(harness.screen(page));
      await tester.pump();
      expect(tester.takeException(), isNull);

      final double headerBottom =
          tester.getRect(find.byType(CoralWaveHeader)).bottom;
      final Rect group =
          tester.getRect(find.byKey(const ValueKey<String>('auth.body')));
      // What is above the form and what is below it, in the white page.
      final double gapAbove = group.top - headerBottom;
      final Finder footerFinder = find.byType(AuthFooter);
      final double gapBelow = footerFinder.evaluate().isNotEmpty
          ? tester.getRect(footerFinder).top - group.bottom
          : 844 - AppSpacing.xxl - group.bottom;
      // ignore: avoid_print
      print('${page.runtimeType} gapAbove=$gapAbove gapBelow=$gapBelow');
      final double above = tester.getRect(find.byType(AuthTitle)).top -
          headerBottom;
      // ignore: avoid_print
      print('${page.runtimeType} above=$above');
      expect(above, greaterThanOrEqualTo(AppSpacing.lg),
          reason: 'the form starts under the coral, never under it');
      // Evenly distributed, not dumped in one band: the gap under the coral
      // and the gap under the form (down to the footer, when there is one)
      // are the same.
      expect((gapAbove - gapBelow).abs(), lessThan(20),
          reason: 'the space above and below the form is even');

      final ScrollPosition position =
          tester.state<ScrollableState>(find.byType(Scrollable).first).position;
      final bool scrolls = position.maxScrollExtent > 0;

      if (!scrolls && find.byType(AuthFooter).evaluate().isNotEmpty) {
        final double formBottom = tester.getRect(find.byType(Form)).bottom;
        final double below =
            tester.getRect(find.byType(AuthFooter)).top - formBottom;
        // ignore: avoid_print
        print('${page.runtimeType} below=$below');
        expect((above - below).abs(), lessThan(12),
            reason: 'the form is centred between the coral and its footer');
      }
    }
  });
}
