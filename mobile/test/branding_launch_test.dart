import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// What colour the app paints at launch.
///
/// The centre's colour is data from the platform. The app's own coral is what a
/// centre without one gets, and the teal is what a phone that has never heard
/// who its centre is gets. A read that failed is not that phone: it kept the
/// last answer for this exact moment, and painting the failure palette over it
/// turned a working app teal because a server was down once.
void main() {
  const Branding red = Branding(
    providerId: 'provider-itqan',
    name: 'إتقان',
    color: Color(0xFFCE5840),
  );
  const Branding green = Branding(
    providerId: 'provider-itqan',
    name: 'إتقان',
    color: Color(0xFF2F6455),
  );

  tearDown(() {
    // The palette is a static: put it back where the next test expects it.
    Branding.current = const Branding();
    AppColors.applyBrand(null);
  });

  test('a fresh answer is the palette, whatever the phone kept', () {
    Branding.applyLaunch(kept: red, fresh: green);

    expect(AppColors.primary, const Color(0xFF2F6455));
    expect(Branding.current.providerId, 'provider-itqan');
  });

  test('a failed read keeps the colour the phone already knew', () {
    Branding.applyLaunch(kept: red, fresh: null);

    expect(
      AppColors.primary,
      const Color(0xFFCE5840),
      reason: 'the phone knows its centre; a failed read must not repaint it',
    );
    expect(Branding.current.name, 'إتقان');
  });

  test('a phone that has never heard who its centre is gets the unbranded one',
      () {
    Branding.applyLaunch(kept: null, fresh: null);

    expect(AppColors.primary, AppColors.unbrandedPrimary);
    expect(AppColors.primary, isNot(const Color(0xFFCE5840)));
  });

  test('a centre with no colour of its own gets the app coral', () {
    Branding.applyLaunch(kept: null, fresh: const Branding(providerId: 'p'));

    expect(AppColors.primary, const Color(0xFFC9452F));
  });
}
