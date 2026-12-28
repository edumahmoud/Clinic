import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/network_images.dart';

/// The centre's mark on the way in.
///
/// Login, registration and the code screen all draw the same band with the same
/// mark, and the mark used to be whatever the band's padding left it: small on a
/// small phone, and smaller than the band could carry on a large one. It is now
/// a share of the screen, so these are the band at a narrow width and a wide one.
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

Future<void> _settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  // A picture decodes off the frame, so a golden taken too early catches an
  // empty box where the logo should be.
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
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

  for (final List<Object> screen in <List<Object>>[
    <Object>['small', const Size(320, 640)],
    <Object>['large', const Size(430, 932)],
  ]) {
    final String label = screen[0] as String;
    final Size size = screen[1] as Size;

    testWidgets('golden: the mark on the way in, $label screen', (tester) async {
      // The artwork is a build-time source, not a bundle asset: the app carries no
      // picture, so the test reads the file the icon is generated from.
      final ByteData bytes = ByteData.sublistView(
        File('assets/branding/center_icon.png').readAsBytesSync(),
      );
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
      await _settle(tester);

      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('goldens/brand_auth_$label.png'),
      );
    });
  }
}
