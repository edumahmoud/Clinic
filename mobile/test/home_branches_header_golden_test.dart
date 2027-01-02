import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/banners_fixture.dart';

/// The branches section with «عرض الكل» up in its own line. A file of its own:
/// a golden photographs one screen at one moment, and sharing the run with
/// other widget tests left the pictures undecoded.
void main() {
  setUpAll(loadBannerFonts);

  testWidgets('golden: the branches header', (tester) async {
    await pumpHomeWithBanners(
      tester,
      scrollToBanners: false,
      branches: branchesFixture(),
      pictures: true,
    );
    await tester.dragUntilVisible(
      find.byKey(const Key('home-header-branches')),
      find.byType(Scrollable).first,
      const Offset(0, -200),
    );
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      for (final Element element in find.byType(Image).evaluate()) {
        final Image image = element.widget as Image;
        await precacheImage(image.image, element);
      }
    });
    for (int i = 0; i < 3; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/home_branches_header_ar.png'),
    );
  });
}
