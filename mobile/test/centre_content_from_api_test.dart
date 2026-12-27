import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/core/widgets/category_placeholder.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 14}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend skinCentreBackend() {
  final backend = FakeBackend();
  backend.skinCentre = true;
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.previewProviderId,
    'display_name': 'مركز الجلدية',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('a centre with no dentistry in its catalogue is drawn from the API alone',
      (tester) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: skinCentreBackend());
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);
    tester
        .state<ScrollableState>(
          find
              .byWidgetPredicate(
                (Widget widget) =>
                    widget is Scrollable &&
                    widget.axisDirection == AxisDirection.down,
              )
              .first,
        )
        .position
        .jumpTo(420);
    await settle(tester);

    expect(find.byType(CenterHome), findsOneWidget);
    // The centre's own specialty, in its own words.
    expect(find.text('جلدية'), findsWidgets);

    // Nothing the app shipped stands in for it: the disc is the neutral plate.
    expect(
      find.byType(CategoryPlaceholder),
      findsWidgets,
      reason: 'a specialty with no picture wears the neutral plate',
    );

    // And no picture of a specialty or a doctor is drawn from the bundle at
    // all: the only asset an image may use is the centre's own mark.
    for (final Image image in tester.widgetList<Image>(find.byType(Image))) {
      final ImageProvider<Object> provider = image.image;
      if (provider is AssetImage) {
        expect(
          provider.assetName.startsWith('assets/branding/'),
          isTrue,
          reason: 'the app must not ship a picture of a specialty or a doctor',
        );
      }
    }
  });

  test('branding comes from the platform, and moves the palette with it', () {
    const Branding before = Branding();
    final Branding branding = Branding.fromJson(<String, dynamic>{
      'provider_id': 'p-1',
      'display_name': 'مركز النور',
      'name_ar': 'النور',
      'name_en': 'Al Nour',
      'color': '#2d9189',
      'logo_url': '/api/v1/providers/p-1/logo',
      'slogan': 'جلدية وتجميل',
    });

    expect(branding.providerId, 'p-1');
    expect(branding.name, 'مركز النور');
    expect(branding.initials, 'مر');
    expect(branding.logoUrl, '/api/v1/providers/p-1/logo');
    expect(branding.color, const Color(0xFF2D9189));

    final Color defaultPrimary = AppColors.primary;
    Branding.apply(branding);
    expect(Branding.current.name, 'مركز النور');
    expect(AppColors.primary, const Color(0xFF2D9189));

    // A platform that sends no colour leaves the palette where it was.
    Branding.apply(before);
    expect(AppColors.primary, defaultPrimary);
    expect(Branding.current.name, '');
  });

  test('a branding with no logo and no name draws the neutral mark', () {
    const Branding branding = Branding(name: '', logoUrl: null);
    expect(branding.initials, '؟');
    expect(branding.accent, AppColors.primary);
  });
}
