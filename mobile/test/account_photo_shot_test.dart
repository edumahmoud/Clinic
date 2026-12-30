import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';
import 'support/network_images.dart';

/// The account screen with a picture on it: the payload carries a whole address
/// under `patient.photo_url`, and that address serves bytes.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: the account screen with a picture', (tester) async {
    final FakeBackend backend = FakeBackend();
    backend.patient['photo_url'] = 'https://example.test/me.png';

    final Harness harness = Harness(backend: backend);
    await harness.signIn();

    // A picture nobody could mistake for a bundled asset: a gradient with a
    // yellow sun, a green square and a white triangle. If the avatar draws this,
    // it drew the photo the payload named, over the network.
    final ByteData bytes = ByteData.sublistView(
      File('test/support/fixtures/face.png').readAsBytesSync(),
    );
    HttpOverrides.global = ImageHttpOverrides(bytes.buffer.asUint8List());
    addTearDown(() => HttpOverrides.global = null);

    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      for (final Element element in find.byType(Image).evaluate()) {
        final Image image = element.widget as Image;
        await precacheImage(image.image, element);
      }
    });
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(AccountPage),
      matchesGoldenFile('goldens/account_with_photo.png'),
    );
  });
}
