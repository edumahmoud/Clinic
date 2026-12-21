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

  testWidgets('the error line under the last field keeps off the button', (
    tester,
  ) async {
    final harness = await harnessFor(tester);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).at(0), 'نور حسن');
    await tester.enterText(find.byType(TextFormField).at(1), '01555614624');
    await tester.enterText(find.byType(TextFormField).at(2), 'a long password');
    await tester.enterText(find.byType(TextFormField).at(3), 'a longer passwor');
    await tester.pumpAndSettle();

    await tester.tap(find.text('إنشاء الحساب').last);
    await tester.pumpAndSettle();

    // The mismatch sentence belongs to the field above it; the page's one
    // action keeps its own air, so the two never touch.
    final Rect line = tester.getRect(find.text('كلمتا المرور غير متطابقتين.'));
    final Rect button = tester.getRect(find.byType(FilledButton));
    expect(button.top - line.bottom, greaterThanOrEqualTo(16));
  });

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

  testWidgets('every auth page fills the page with even gaps', (tester) async {
    final List<Widget> pages = <Widget>[
      const SignInPage(),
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
      for (final String locale in <String>['ar', 'en']) {
        final harness = await harnessFor(tester, locale: locale);
        await tester.pumpWidget(harness.screen(page));
        await tester.pump();
        expect(tester.takeException(), isNull);

        // Every gap inside the form group is the same, so the page reads full
        // from the coral to the bottom instead of holding one dead band.
        final Element group = find
            .byKey(const ValueKey<String>('auth.body'))
            .evaluate()
            .single;
        final RenderBox box = group.renderObject! as RenderBox;
        final List<double> gaps = <double>[];
        double edge = box.localToGlobal(Offset.zero).dy;
        final List<Element> children = <Element>[];
        group.visitChildren(children.add);
        for (final Element child in children) {
          final RenderBox childBox = child.renderObject! as RenderBox;
          final double top = childBox.localToGlobal(Offset.zero).dy;
          gaps.add(top - edge);
          edge = top + childBox.size.height;
        }
        gaps.add(box.localToGlobal(Offset.zero).dy + box.size.height - edge);

        final double smallest = gaps.reduce((double a, double b) => a < b ? a : b);
        final double largest = gaps.reduce((double a, double b) => a > b ? a : b);
        // ignore: avoid_print
        print('${page.runtimeType} $locale gaps=${gaps.map((double g) => g.round()).toList()}');
        expect(largest - smallest, lessThan(6),
            reason: 'the gaps in the group are equal');
        expect(smallest, greaterThan(AppSpacing.md),
            reason: 'nothing is squeezed against anything else');
      }
    }
  });
}
