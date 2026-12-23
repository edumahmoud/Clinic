import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Where the wheel comes to rest, measured on the screen instead of pinned by
/// a scroll offset. A golden can photograph a row that was pushed to a chosen
/// offset; only this can say that the row's own resting place puts a card dead
/// centre, which is what the patient sees when the app opens and after every
/// swipe.
void main() {
  void _noop() {}

  /// The centre of the card nearest the middle of the screen, in screen pixels.
  double _nearestCentre(WidgetTester tester) {
    final Finder cards = find.byType(DoctorCard);
    final double middle = tester.view.physicalSize.width /
        tester.view.devicePixelRatio /
        2;
    double nearest = double.infinity;
    final List<double> all = <double>[];
    for (int i = 0; i < cards.evaluate().length; i++) {
      final double centre = tester.getCenter(cards.at(i)).dx;
      all.add(centre);
      if ((centre - middle).abs() < (nearest - middle).abs()) {
        nearest = centre;
      }
    }
    debugPrint('centres=$all middle=$middle nearest=$nearest');
    return nearest;
  }

  for (final String locale in <String>['ar', 'en']) {
    testWidgets('a card comes to rest dead centre, $locale', (tester) async {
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
        harness.screen(
          CenterHome(onOpenDoctors: _noop, onOpenBookings: _noop),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));

      final Finder row = find.byWidgetPredicate(
        (Widget widget) =>
            widget is Scrollable &&
            (widget.axisDirection == AxisDirection.left ||
                widget.axisDirection == AxisDirection.right),
      );
      final ScrollableState state = tester.state<ScrollableState>(row.first);
      debugPrint(
        '[$locale] at rest: offset=${state.position.pixels} '
        'max=${state.position.maxScrollExtent} '
        'viewport=${state.position.viewportDimension}',
      );

      final double middle =
          tester.view.physicalSize.width / tester.view.devicePixelRatio / 2;
      final double atRest = _nearestCentre(tester);
      expect(
        (atRest - middle).abs(),
        lessThan(2),
        reason: 'the card at rest is not centred in $locale',
      );

      // And the same after a swipe released between two cards: the settle has
      // to land on that same centred offset, not half a card away from it.
      await tester.drag(row.first, const Offset(-106, 0));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      debugPrint('[$locale] after the swipe: offset=${state.position.pixels}');
      final double settled = _nearestCentre(tester);
      expect(
        (settled - middle).abs(),
        lessThan(2),
        reason: 'the row settled between two cards in $locale',
      );
    });
  }
}
