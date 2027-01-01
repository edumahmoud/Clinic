import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/banners_fixture.dart';

/// The home with the centre's banners on it, as the phone draws them. A file of
/// its own: a golden photographs one screen at one moment, and sharing the run
/// with other widget tests left the pictures undecoded.
void main() {
  setUpAll(loadBannerFonts);

  testWidgets('golden: the home with its banners', (tester) async {
    await pumpHomeWithBanners(
      tester,
      withBanners: true,
      pictures: true,
      scrollToBanners: false,
    );
    // A picture decodes off the frame: warm it, then draw the frames that
    // carry it, or the golden catches the words that stand in for it.
    await tester.runAsync(() async {
      for (final Element element in find.byType(Image).evaluate()) {
        final Image image = element.widget as Image;
        await precacheImage(image.image, element);
      }
    });
    for (int i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/home_banners_ar.png'),
    );
  });
}
