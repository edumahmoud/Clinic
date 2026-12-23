import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The profile's face is the one thing on that page the patient changes about
/// themselves, so it leads: large and centred at the top, and as the page
/// scrolls it comes down into the bar and the name sits beside it. The move is
/// the scroll's own — no jump, and nothing drawn above the status bar.
void main() {
  final Finder face = find.byWidgetPredicate(
    (Widget widget) => widget.runtimeType.toString() == '_ProfilePhoto',
  );

  testWidgets('the face starts large and centred, and shrinks into the bar', (
    tester,
  ) async {
    // A viewport shorter than the page, so the scroll the patient makes on a
    // real phone exists here: at the full 844 the fixture's page fits and
    // there is nothing to scroll, so the header would never move.
    tester.view.physicalSize = const Size(390, 480);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    final Size atRest = tester.getSize(face);
    final double restTop = tester.getTopLeft(face).dy;
    final double screenMiddle = 390 / 2;
    final double restCentre = tester.getCenter(face).dx;
    expect(atRest.width, greaterThan(80), reason: 'the face leads the page');
    expect(
      (restCentre - screenMiddle).abs(),
      lessThan(12),
      reason: 'the face is centred at rest',
    );
    expect(restTop, greaterThanOrEqualTo(0), reason: 'nothing above the top');

    await tester.drag(find.byType(CustomScrollView), const Offset(0, -220));
    await tester.pumpAndSettle();

    final Size scrolled = tester.getSize(face);
    final double scrolledTop = tester.getTopLeft(face).dy;
    expect(
      scrolled.width,
      lessThan(atRest.width - 30),
      reason: 'the face came down into the bar',
    );
    expect(scrolledTop, greaterThanOrEqualTo(0), reason: 'the face is not cut');
    // The name sits beside it, not under it: their vertical centres meet.
    final double nameCentre = tester.getCenter(find.text('Mahmoud Ramadan')).dy;
    expect(
      (nameCentre - tester.getCenter(face).dy).abs(),
      lessThan(20),
      reason: 'the name is beside the face, not under it',
    );
  });

  testWidgets('a page with nothing left to scroll leaves the header still', (
    tester,
  ) async {
    // A viewport the whole page fits in: the content ends before the header
    // could finish folding, so the header stays as it is instead of stopping
    // halfway down the page. The page carries the health summary now, so the
    // height that used to fit it (844) no longer does - the still header is
    // the case where nothing is left to scroll at all.
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    final Size atRest = tester.getSize(face);
    final Offset before = tester.getTopLeft(face);

    await tester.drag(find.byType(CustomScrollView), const Offset(0, -220));
    await tester.pumpAndSettle();

    // Nothing moved: same size, same place, and no half-folded face.
    expect(tester.getSize(face), atRest);
    expect(tester.getTopLeft(face), before);
    expect(find.byType(SliverAppBar), findsNothing);
  });
}
