import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/auth/data/auth_repository.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/verification_code_page.dart';
import 'package:clinicflow/features/shell/ui/app_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

/// The room a phone keeps for itself at the bottom of the screen.
///
/// Three navigation buttons take more of it than a gesture handle, and a phone
/// that hides both takes none - which is why no page may carry a height of its
/// own: the same screen has to end above whatever the phone reports today.
const double _threeButtons = 48;
const double _gesture = 24;
const double _notch = 44;
const double _keyboard = 336;
const double _width = 390;
const double _height = 844;

/// A phone that keeps [bottom] at the bottom and [top] at the top, and has its
/// keyboard open when [keyboard] is not zero.
///
/// The framework reports the room it keeps twice: `viewPadding` names the bar,
/// and `padding` is the same bar with the keyboard taken out of it - which is
/// what a page is handed while somebody is typing, because the keyboard is
/// covering the bar rather than sitting beside it.
Future<Harness> _phone(
  WidgetTester tester, {
  double top = 0,
  double bottom = _threeButtons,
  double keyboard = 0,
  String locale = 'ar',
}) async {
  tester.view.physicalSize = const Size(_width, _height);
  tester.view.devicePixelRatio = 1.0;
  tester.view.viewPadding = FakeViewPadding(top: top, bottom: bottom);
  tester.view.padding = FakeViewPadding(
    top: top,
    bottom: keyboard > 0 ? 0 : bottom,
  );
  tester.view.viewInsets = FakeViewPadding(bottom: keyboard);
  addTearDown(tester.view.reset);
  final Harness harness = Harness(backend: FakeBackend());
  await harness.locale.setLocale(Locale(locale));
  return harness;
}

/// The page's own scroll view, taken to its end: what the last line does when
/// somebody has scrolled as far as the page goes.
Future<void> _scrollToEnd(WidgetTester tester) async {
  final ScrollableState scrollable = tester.state<ScrollableState>(
    find.byType(Scrollable).first,
  );
  scrollable.position.jumpTo(scrollable.position.maxScrollExtent);
  await tester.pump();
}

List<Widget> _pagesBeforeSigningIn() => <Widget>[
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

void main() {
  // The app's own fonts: without them every letter is a square of the font size,
  // and a line measured that way is not the line the phone draws.
  setUpAll(loadTestFonts);

  // The reported bug, held to: on a phone with three navigation buttons the
  // last line of the create-account page - the way to the sign-in screen - sat
  // under the buttons instead of on the page.
  testWidgets('create account: the last line ends above the navigation bar', (
    tester,
  ) async {
    final Harness harness = await _phone(tester);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();
    await _scrollToEnd(tester);

    final Rect footer = tester.getRect(find.byType(AuthFooter));
    final double barTop = _height - _threeButtons;
    expect(footer.bottom, lessThanOrEqualTo(barTop + 0.5));
    expect(
      footer.top,
      greaterThan(barTop - 120),
      reason: 'the line is on the page, not scrolled off the top of it',
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('create account: the link to sign in is whole, not clipped', (
    tester,
  ) async {
    final Harness harness = await _phone(tester);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();
    await _scrollToEnd(tester);

    final Rect link = tester.getRect(
      find.descendant(
        of: find.byType(AuthFooter),
        matching: find.byType(TextButton),
      ),
    );
    expect(link.bottom, lessThanOrEqualTo(_height - _threeButtons + 0.5));
    // A word cut by the edge of the screen is the same bug seen from the side.
    expect(link.height, greaterThan(16));
  });

  for (final double bottom in <double>[_threeButtons, _gesture, 0]) {
    testWidgets('every page before signing in ends above a $bottom bar', (
      tester,
    ) async {
      for (final Widget page in _pagesBeforeSigningIn()) {
        final Harness harness = await _phone(tester, bottom: bottom);
        await tester.pumpWidget(harness.screen(page));
        await tester.pump();
        await _scrollToEnd(tester);

        // The lowest line on the page, once it has been scrolled as far as it
        // goes: it is on the page, not under the phone's own bar.
        final Finder texts = find.descendant(
          of: find.byType(SingleChildScrollView).first,
          matching: find.byType(Text),
        );
        expect(texts, findsWidgets);
        double lowest = 0;
        for (int i = 0; i < texts.evaluate().length; i++) {
          final Rect line = tester.getRect(texts.at(i));
          if (line.bottom > lowest) {
            lowest = line.bottom;
          }
        }
        expect(
          lowest,
          lessThanOrEqualTo(_height - bottom + 0.5),
          reason: '${page.runtimeType} ends above the $bottom bar',
        );
        expect(tester.takeException(), isNull);
      }
    });
  }

  testWidgets('a notch is the coral\'s to carry, and the mark sits below it', (
    tester,
  ) async {
    Branding.current = const Branding(name: 'مركز إتقان');
    addTearDown(() => Branding.current = const Branding());
    final Harness harness = await _phone(tester, top: _notch);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();

    // The coral is drawn from the top edge of the screen, so the status bar and
    // the camera sit on it - but the centre's own mark does not.
    final Rect coral = tester.getRect(find.byType(CoralWaveHeader));
    expect(coral.top, 0);
    final Rect mark = tester.getRect(find.text('مركز إتقان'));
    expect(mark.top, greaterThanOrEqualTo(_notch));
    expect(tester.takeException(), isNull);
  });

  testWidgets('typing on a phone with a bar: the keyboard takes the bottom, '
      'not both', (tester) async {
    final Harness harness = await _phone(tester, keyboard: _keyboard);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();

    // The page is laid out in the room above the keyboard: the bar the keyboard
    // covers is not taken a second time, which would leave the form in a strip.
    final Rect coral = tester.getRect(find.byType(CoralWaveHeader));
    final double formTop = tester.getRect(find.byType(AuthTitle)).top;
    expect(formTop, greaterThan(coral.bottom));
    expect(coral.height, lessThanOrEqualTo(_height - _keyboard));
    expect(find.byType(AuthPillButton), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  for (final double bottom in <double>[_threeButtons, _gesture]) {
    testWidgets('the tabs keep their labels above a $bottom bar', (
      tester,
    ) async {
      AppConfig.overrideCenter(id: FakeBackend.departmentProviderId);
      addTearDown(() => AppConfig.overrideCenter());
      final Harness harness = await _phone(tester, bottom: bottom);
      await harness.signIn();
      await tester.pumpWidget(harness.screen(const AppShell(initialIndex: 3)));
      await tester.pump();

      // The bar is the page's own height plus the room the phone keeps under it.
      final Rect bar = tester.getRect(find.byKey(const Key('bottom-bar')));
      expect(bar.bottom, closeTo(_height, 0.5));
      expect(bar.height, closeTo(68 + bottom, 0.5));

      final Finder labels = find.descendant(
        of: find.byKey(const Key('bottom-bar')),
        matching: find.byType(Text),
      );
      expect(labels, findsWidgets);
      for (int i = 0; i < labels.evaluate().length; i++) {
        final Rect label = tester.getRect(labels.at(i));
        expect(
          label.bottom,
          lessThanOrEqualTo(_height - bottom + 0.5),
          reason: 'tab label $i is not under the phone\'s own buttons',
        );
      }
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('a page with no bar at all is unchanged', (tester) async {
    // The pictures the project keeps are drawn on a screen that keeps nothing,
    // so the room this change adds has to be nothing there too.
    final Harness harness = await _phone(tester, bottom: 0);
    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await tester.pump();

    final Rect footer = tester.getRect(find.byType(AuthFooter));
    expect(footer.bottom, closeTo(_height - AppSpacing.xxl, 1));
  });
}
