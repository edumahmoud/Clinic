import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/features/auth/ui/auth_frame.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';
import 'support/network_images.dart';

/// The two shares of the coral band, rendered side by side in the same test so
/// the difference between them is a number in the report rather than a memory.
const double _before = 0.50;
const double _after = 0.65;

Future<void> _settle(WidgetTester tester) async {
  for (var i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (var i = 0; i < 4; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// The centre as the platform describes it, so the band draws its real logo.
void _centre() {
  Branding.apply(
    Branding.fromJson(<String, dynamic>{
      'provider_id': 'provider-centre',
      'name_ar': 'إتقان',
      'name_en': 'Itqan',
      'display_name': 'مركز إتقان لطب الأسنان',
      'color': '#ce5840',
      'logo_url': 'https://api.test/logo.png',
      'logo_transparent_url': 'https://api.test/logo-transparent.png',
    }),
  );
}

Future<void> _shoot(WidgetTester tester, double scale, String file) async {
  _centre();
  final Harness harness = Harness(backend: FakeBackend());
  await harness.signIn();
  await tester.pumpWidget(
    harness.screen(
      AuthScaffold(
        markScale: scale,
        title: 'تسجيل الدخول',
        subtitle: 'ادخل برقم الموبايل',
        children: const <Widget>[SizedBox(height: 240)],
      ),
    ),
  );
  await _settle(tester);
  await expectLater(find.byType(AuthScaffold), matchesGoldenFile('goldens/$file'));
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
    final root = Platform.environment['FLUTTER_ROOT'];
    if (root != null) {
      final File file = File(
        '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
      );
      if (file.existsSync()) {
        final FontLoader loader = FontLoader('MaterialIcons');
        loader.addFont(
          Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
        );
        await loader.load();
      }
    }
  });

  testWidgets('golden: the mark at the share it had before', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    HttpOverrides.global = ImageHttpOverrides(
      File('test/goldens/centre_logo.png').readAsBytesSync(),
    );
    await _shoot(tester, _before, 'auth_mark_050_390.png');
  });

  testWidgets('golden: the mark at the share he chose', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    HttpOverrides.global = ImageHttpOverrides(
      File('test/goldens/centre_logo.png').readAsBytesSync(),
    );
    await _shoot(tester, _after, 'auth_mark_065_390.png');
  });
}
