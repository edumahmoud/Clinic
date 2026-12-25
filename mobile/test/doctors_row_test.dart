import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctors are a plain horizontal row: full-size cards, a tight gap, and the
/// first card starting at the same inset every other block on the page uses. Nothing turns,
/// shrinks or fades, and the row does not settle itself anywhere - the finger
/// does the scrolling.
void main() {
  void noop() {}

  Future<void> pumpHome(WidgetTester tester, String locale) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.departmentProviderId);
    addTearDown(() => AppConfig.overrideCenter());

    final harness = Harness(backend: FakeBackend());
    harness.backend.providers.add(<String, dynamic>{
      'id': FakeBackend.departmentProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    await harness.locale.setLocale(Locale(locale));
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(CenterHome(onOpenDoctors: noop, onOpenBookings: noop)),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
  }

  for (final String locale in <String>['ar', 'en']) {
    testWidgets('full-size cards, a 20px gap, starting inset, '
        '$locale', (tester) async {
      await pumpHome(tester, locale);

      final Finder cards = find.byType(DoctorCard);
      expect(cards.evaluate().length, greaterThan(1));

      // The card is its own size: no scale step on it.
      expect(tester.getSize(cards.at(0)).width, closeTo(172, 1));

      // And the air between two cards is the gap, nothing more.
      final Rect first = tester.getRect(cards.at(0));
      final Rect second = tester.getRect(cards.at(1));
      expect((first.left - second.left).abs(), closeTo(192, 1));

      // Inset, not full-bleed: the row's end margin is the fade's own width, so a
      // card at either end of its travel comes out from under the white edge
      // instead of touching the glass, which is what he saw on his phone.
      final double screen =
          tester.view.physicalSize.width / tester.view.devicePixelRatio;
      final bool rtl = locale == 'ar';
      expect(
        rtl ? screen - first.right : first.left,
        closeTo(AppSpacing.xxl, 1),
      );
    });
  }

  testWidgets('the row scrolls by the finger and stays where it is left', (
    tester,
  ) async {
    await pumpHome(tester, 'ar');
    final Finder row = find.byWidgetPredicate(
      (Widget widget) =>
          widget is Scrollable &&
          (widget.axisDirection == AxisDirection.left ||
              widget.axisDirection == AxisDirection.right),
    );
    final ScrollableState state = tester.state<ScrollableState>(row.first);
    expect(state.position.pixels, 0);

    // In Arabic the row starts at the right end, so the finger moves right to
    // bring the next card in.
    await tester.drag(row.first, const Offset(90, 0));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 600));

    // No settle of its own: it moved, and it did not jump to a card.
    expect(state.position.pixels, greaterThan(0));
  });
}
