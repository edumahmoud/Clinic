import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:clinicflow/features/auth/ui/brand_mark.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/network_images.dart';

/// How big the centre's mark is drawn.
///
/// A fixed number is a stamp on a tablet and a speck on a small phone, so the
/// size is a share of the screen with a floor and a ceiling. These pictures are
/// the same two screens at a small width and a large one, so the rule can be
/// seen rather than argued about.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
}

void main() {
  setUpAll(_loadFonts);

  setUp(() {
    Branding.current = const Branding(
      providerId: 'd5eb2c1a-3d0f-4217-81fd-cd028ebe1760',
      name: 'مركز إتقان لطب الأسنان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
    );
  });

  tearDown(() => Branding.current = const Branding());

  test('the mark is a share of the screen, kept between a floor and a ceiling', () {
    // A small phone gets a mark it can read, and a wide screen does not get one
    // that swallows the page.
    expect(BrandMark.splashSize(const Size(320, 640)), closeTo(115.2, 0.01));
    expect(BrandMark.splashSize(const Size(430, 932)), closeTo(154.8, 0.01));
    expect(BrandMark.splashSize(const Size(1024, 768)), 200);
    expect(BrandMark.splashSize(const Size(200, 400)), 104);

    expect(BrandMark.headerSize(const Size(320, 640)), 72);
    expect(BrandMark.headerSize(const Size(430, 932)), closeTo(90.3, 0.01));
    expect(BrandMark.headerSize(const Size(1024, 768)), 112);

    // Bigger screens never get a smaller mark than smaller ones.
    expect(
      BrandMark.splashSize(const Size(430, 932)),
      greaterThan(BrandMark.splashSize(const Size(320, 640))),
    );
  });

  for (final List<Object> screen in <List<Object>>[
    <Object>['small', const Size(320, 640)],
    <Object>['large', const Size(430, 932)],
  ]) {
    final String label = screen[0] as String;
    final Size size = screen[1] as Size;

    testWidgets('golden: the mark on the splash, $label screen', (tester) async {
      final ByteData bytes = await rootBundle.load('assets/branding/itqan_icon.png');
      final Uint8List png = bytes.buffer.asUint8List();
      HttpOverrides.global = ImageHttpOverrides(png);
      addTearDown(() => HttpOverrides.global = null);

      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          home: Directionality(
            textDirection: TextDirection.rtl,
            child: Builder(
              builder: (BuildContext context) => Center(
                child: BrandMark(
                  size: BrandMark.splashSize(MediaQuery.sizeOf(context)),
                ),
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();

      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('goldens/brand_splash_$label.png'),
      );
    });

    testWidgets('golden: the mark in the sign-in band, $label screen', (tester) async {
      final ByteData bytes = await rootBundle.load('assets/branding/itqan_icon.png');
      final Uint8List png = bytes.buffer.asUint8List();
      HttpOverrides.global = ImageHttpOverrides(png);
      addTearDown(() => HttpOverrides.global = null);

      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          home: Directionality(
            textDirection: TextDirection.rtl,
            child: Align(
              alignment: Alignment.topCenter,
              child: CoralWaveHeader(height: size.height * 0.36),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();

      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('goldens/brand_band_$label.png'),
      );
    });
  }
}
