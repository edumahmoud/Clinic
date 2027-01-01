import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/banners_fixture.dart';

/// «عرض الكل» belongs in the section's own line, level with its name, not at the
/// foot of the section under the last card.
void main() {
  setUpAll(loadBannerFonts);

  testWidgets('the branches link sits in the branches header', (tester) async {
    await pumpHomeWithBanners(
      tester,
      scrollToBanners: false,
      branches: branchesFixture(),
    );
    await tester.dragUntilVisible(
      find.byKey(const Key('home-header-branches')),
      find.byType(Scrollable).first,
      const Offset(0, -200),
    );
    await tester.pumpAndSettle();

    final Finder header = find.byKey(const Key('home-header-branches'));
    expect(header, findsOneWidget);

    final Finder link = find.descendant(
      of: header,
      matching: find.text('عرض الكل'),
    );
    expect(link, findsOneWidget);

    // Level with the title: the two sit on the same line, one at each end.
    final Rect title = tester.getRect(
      find.descendant(of: header, matching: find.text('الفروع')),
    );
    final Rect button = tester.getRect(link);
    expect(button.center.dy, closeTo(title.center.dy, 6));
    // The link is at the far end of an Arabic line, which is the left one.
    expect(button.center.dx, lessThan(title.center.dx));
    // And nothing is left at the foot of the section.
    expect(find.text('عرض الكل'), findsOneWidget);
  });

  testWidgets('one branch has no link at all', (tester) async {
    await pumpHomeWithBanners(
      tester,
      scrollToBanners: false,
      branches: <Map<String, dynamic>>[branchesFixture().first],
    );
    // The default centre has one branch, so the header carries no link.
    await tester.dragUntilVisible(
      find.text('الفروع'),
      find.byType(Scrollable).first,
      const Offset(0, -200),
    );
    await tester.pumpAndSettle();
    // The doctors keep theirs; the branches, having one branch, carry none.
    expect(
      find.descendant(
        of: find.byKey(const Key('home-header-branches')),
        matching: find.text('عرض الكل'),
      ),
      findsNothing,
    );
  });

  testWidgets('the doctors link is in its header too', (tester) async {
    await pumpHomeWithBanners(tester, scrollToBanners: false);
    final Finder header = find.ancestor(
      of: find.text('الأطباء'),
      matching: find.byType(Row),
    );
    expect(header, findsWidgets);
    final Rect title = tester.getRect(find.text('الأطباء'));
    final Rect button = tester.getRect(
      find.descendant(of: header.first, matching: find.text('عرض الكل')),
    );
    expect(button.center.dy, closeTo(title.center.dy, 6));
    expect(button.center.dx, lessThan(title.center.dx));
  });
}
