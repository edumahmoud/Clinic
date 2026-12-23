import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/appointments/ui/my_bookings_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend centre() {
  final backend = FakeBackend();
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.departmentProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

Future<void> openCentre(WidgetTester tester, {String locale = 'ar'}) async {
  AppConfig.overrideCenter(
    id: FakeBackend.departmentProviderId,
  );
  addTearDown(() => AppConfig.overrideCenter());
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
  final harness = Harness(backend: centre());
  await harness.locale.setLocale(Locale(locale));
  await harness.signIn();
  await tester.pumpWidget(await harness.readyApp());
  await settle(tester);
}

/// A sideways flick from the upper half of the page: away from the horizontal
/// rows further down, which own their own drags. On an Arabic screen the next
/// tab is to the right, so a flick to the right advances.
Future<void> swipe(WidgetTester tester, {bool next = true}) async {
  await tester.flingFrom(
    const Offset(200, 140),
    Offset(next ? 300 : -300, 0),
    1200,
  );
  await settle(tester);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('a jump to a far tab never builds the ones in between', (
    tester,
  ) async {
    await openCentre(tester);
    expect(find.byType(CenterHome), findsOneWidget);

    // Home is the third of five tabs; the account tab is the fifth, with the
    // appointments tab between them. Going straight there must not wake the
    // tab it passes.
    await tester.tap(find.text('حسابي'));
    await settle(tester);
    expect(find.byType(AccountPage), findsOneWidget);
    expect(
      find.byType(MyBookingsPage, skipOffstage: false),
      findsNothing,
      reason: 'the tab that was passed over was never built',
    );

    // And a swipe moves exactly one tab, to its neighbour.
    await swipe(tester, next: false);
    expect(find.byType(MyBookingsPage), findsOneWidget);
    await swipe(tester, next: false);
    expect(find.byType(CenterHome), findsOneWidget);
  });

  testWidgets('a tab keeps its place when the patient comes back to it', (
    tester,
  ) async {
    await openCentre(tester);
    final Finder vertical = find.byWidgetPredicate(
      (Widget widget) =>
          widget is Scrollable && widget.axisDirection == AxisDirection.down,
    );
    tester.state<ScrollableState>(vertical.first).position.jumpTo(150);
    await settle(tester);
    final double kept = tester.state<ScrollableState>(vertical.first).position.pixels;
    expect(kept, greaterThan(0));

    // The way back is through the appointments tab, not the branches: the map
    // on that tab owns the sideways drag now, which is the whole point of it
    // being a live map.
    await swipe(tester, next: true); // appointments
    expect(find.byType(MyBookingsPage), findsOneWidget);
    await swipe(tester, next: false); // back to home
    expect(find.byType(CenterHome), findsOneWidget);
    expect(
      tester.state<ScrollableState>(vertical.first).position.pixels,
      kept,
      reason: 'the home came back where it was left',
    );
  });
}
