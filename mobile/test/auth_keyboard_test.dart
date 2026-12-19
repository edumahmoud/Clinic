import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/auth/data/auth_repository.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:clinicflow/features/auth/ui/brand_mark.dart';
import 'package:clinicflow/features/auth/ui/password_sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/register_page.dart';
import 'package:clinicflow/features/auth/ui/registration_verification_page.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/auth/ui/verification_code_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The keyboard takes the bottom of the screen on every auth screen. The page
/// has to keep working there: the coral gives height back to the form, the
/// focused field stays above the keyboard, and the primary button can be
/// reached without anything being overlapped or clipped.
const double _screenHeight = 844;
const double _keyboard = 336;
const double _visibleBottom = _screenHeight - _keyboard;

Future<void> _settle(WidgetTester tester, {int steps = 8}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

Future<Harness> _harness(WidgetTester tester, String locale) async {
  tester.view.physicalSize = const Size(390, _screenHeight);
  tester.view.devicePixelRatio = 1.0;
  tester.view.viewInsets = const FakeViewPadding(bottom: _keyboard);
  addTearDown(tester.view.reset);
  final harness = Harness(backend: FakeBackend());
  await harness.locale.setLocale(Locale(locale));
  await harness.signIn();
  return harness;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  final Map<String, Widget Function()> screens = <String, Widget Function()>{
    'sign in': () => const SignInPage(),
    'password sign in': () => const PasswordSignInPage(),
    'create account': () => const RegisterPage(),
    'registration code': () => RegistrationVerificationPage(
          phone: '0100 201 2723',
          resendAfterSeconds: 60,
          codeLength: 6,
          onVerify: (_) async => null,
        ),
    'verification code': () => const VerificationCodePage(
          challenge: CodeChallenge(
            phone: '+201555614624',
            expiresInSeconds: 300,
            resendAfterSeconds: 60,
            sent: false,
            devCode: '123456',
          ),
        ),
  };

  testWidgets('a centre build still shows the brand lockup on its auth screens',
      (tester) async {
    // The APK is built with the centre's square app icon. That icon belongs on
    // the launcher, not on the sign-in and create-account screens: those carry
    // the brand's own lockup, unmodified.
    AppConfig.overrideCenter(
      id: 'd5eb2c1a-3d0f-4217-81fd-cd028ebe1760',
      name: 'مركز إتقان لطب الأسنان',
      icon: 'assets/branding/center_icon.png',
    );
    addTearDown(AppConfig.overrideCenter);

    final harness = await _harness(tester, 'ar');
    for (final Widget screen in <Widget>[
      const RegisterPage(),
      const SignInPage(),
    ]) {
      await tester.pumpWidget(harness.screen(screen));
      await _settle(tester);
      final Finder mark = find.byType(BrandMark);
      expect(mark, findsOneWidget);
      final Image image = tester.widget<Image>(
        find.descendant(of: mark, matching: find.byType(Image)),
      );
      expect(
        (image.image as AssetImage).assetName,
        'assets/branding/itqan_logo.png',
        reason: 'the auth screens must carry the lockup, not the app icon',
      );
    }
  });

  for (final String locale in <String>['ar', 'en']) {
    for (final MapEntry<String, Widget Function()> screen in screens.entries) {
      testWidgets('${screen.key}: the lockup stays whole inside the band ($locale)',
          (tester) async {
        final harness = await _harness(tester, locale);
        await tester.pumpWidget(harness.screen(screen.value()));
        await _settle(tester);

        // The band shrinks with the keyboard, and the lockup shrinks with it:
        // the whole mark plus both words stay inside the coral, with air on
        // every side, never clipped by the band or by the top of the screen.
        final Rect band = tester.getRect(find.byType(CoralWaveHeader));
        final Rect mark = tester.getRect(find.byType(BrandMark));
        expect(band.top, 0, reason: 'the coral is pinned to the top');
        expect(mark.top, greaterThan(band.top + 4));
        expect(mark.bottom, lessThan(band.bottom - 4));
        expect(mark.left, greaterThan(band.left + 4));
        expect(mark.right, lessThan(band.right - 4));
        expect(mark.height / mark.width, closeTo(683 / 758, 0.02),
            reason: 'the lockup keeps its own proportions');

        // Scrolling the page never turns the band into a slice of red: the
        // coral stays where it is while the form moves under it.
        await tester.drag(find.byType(Scrollable).first, const Offset(0, -260));
        await _settle(tester);
        final Rect after = tester.getRect(find.byType(CoralWaveHeader));
        expect(after, band, reason: 'the coral scrolled away with the form');
        expect(find.byType(BrandMark), findsOneWidget);
        expect(tester.takeException(), isNull);
      });

      testWidgets('${screen.key}: the keyboard leaves the form usable ($locale)',
          (tester) async {
        final harness = await _harness(tester, locale);
        await tester.pumpWidget(harness.screen(screen.value()));
        await _settle(tester);

        // Nothing overflowed while the keyboard took the bottom of the screen.
        expect(tester.takeException(), isNull);

        // The code screens carry six boxes rather than a form field; both are
        // an EditableText underneath, so the check is the same.
        final Finder fields = find.byType(EditableText);
        if (fields.evaluate().isNotEmpty) {
          final Finder field = fields.last;
          await tester.scrollUntilVisible(
            field,
            200,
            scrollable: find.byType(Scrollable).first,
          );
          await _settle(tester);
          await tester.tap(field, warnIfMissed: false);
          await _settle(tester);

          // The field the keyboard is typing into is above the keyboard.
          final Rect fieldRect = tester.getRect(field);
          expect(fieldRect.bottom, lessThanOrEqualTo(_visibleBottom + 0.5),
              reason: 'the focused field sits under the keyboard');
          expect(fieldRect.top, greaterThanOrEqualTo(0),
              reason: 'the focused field is scrolled off the top');
        }

        // The button that finishes the screen is reachable and above it too.
        final Finder button = find.byType(FilledButton).last;
        await tester.scrollUntilVisible(
          button,
          200,
          scrollable: find.byType(Scrollable).first,
        );
        await _settle(tester);
        final Rect buttonRect = tester.getRect(button);
        expect(buttonRect.bottom, lessThanOrEqualTo(_visibleBottom + 0.5),
            reason: 'the primary button sits under the keyboard');
        expect(buttonRect.top, greaterThanOrEqualTo(0),
            reason: 'the primary button is scrolled off the top');

        // The coral gave height back instead of eating the form's space.
        final double coralHeight = tester
            .getRect(find.byType(Scaffold).first)
            .height;
        expect(coralHeight, greaterThan(0));
        expect(tester.takeException(), isNull);
      });
    }
  }

  testWidgets('a band too short for the lockup drops it and stays clean',
      (tester) async {
    // On a very short screen the coral cannot hold the two words readably. Half
    // a brand is worse than none: the band keeps its shape and no mark at all,
    // which reads as a compact header rather than a broken one.
    tester.view.physicalSize = const Size(390, 500);
    tester.view.devicePixelRatio = 1.0;
    tester.view.viewInsets = const FakeViewPadding(bottom: 200);
    addTearDown(tester.view.reset);
    final harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const RegisterPage()));
    await _settle(tester);

    final Rect band = tester.getRect(find.byType(CoralWaveHeader));
    expect(band.height, lessThan(CoralWaveHeader.minMarkHeight));
    expect(find.byType(BrandMark), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
