import 'package:clinicflow/app.dart' show appRouteObserver;
import 'package:clinicflow/core/refresh.dart';
import 'package:clinicflow/core/widgets/state_views.dart';
import 'package:clinicflow/features/appointments/ui/my_bookings_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

/// A screen keeps itself current: it reads again when it comes back into view,
/// when the app comes back to the front, and when something it shows changed
/// somewhere else - and the one screen where another person moves the data asks
/// again on a clock, quietly, without a spinner.
void main() {
  setUpAll(loadTestFonts);

  Future<void> settle(WidgetTester tester, {int steps = 10}) async {
    for (var i = 0; i < steps; i++) {
      await tester.pump(const Duration(milliseconds: 60));
    }
  }

  int listReads(FakeBackend backend) => backend.requestedPaths
      .where((String path) => path.startsWith('GET /api/v1/me/appointments'))
      .length;

  Future<Harness> openBookings(WidgetTester tester, FakeBackend backend) async {
    final harness = Harness(backend: backend);
    await harness.signedIn();
    await tester.pumpWidget(
      harness.screen(
        const MyBookingsPage(),
        observers: <NavigatorObserver>[appRouteObserver],
      ),
    );
    await settle(tester);
    return harness;
  }

  testWidgets('coming back from a page reads the list again, with no spinner', (
    tester,
  ) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);
    expect(listReads(backend), 1);

    final NavigatorState navigator = tester.state<NavigatorState>(
      find.byType(Navigator).first,
    );
    navigator.push(
      MaterialPageRoute<void>(
        builder: (_) => const Scaffold(body: Text('صفحة تانية')),
      ),
    );
    await settle(tester);
    navigator.pop();
    await settle(tester);

    expect(
      listReads(backend),
      2,
      reason: 'the way back is a read, so a booking made on that page is here',
    );
    // Quiet: the list was on screen the whole time, and no loading view was
    // drawn over it while the read was in flight.
    expect(find.byType(LoadingView), findsNothing);
  });

  testWidgets('a change made elsewhere reads the list again', (tester) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);
    expect(listReads(backend), 1);

    // What a booking, a cancellation or a saved profile does.
    DataRevision.changed();
    await settle(tester);

    expect(listReads(backend), 2);
  });

  testWidgets('coming back to the app reads the list again', (tester) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);
    expect(listReads(backend), 1);

    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    await settle(tester, steps: 2);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await settle(tester);

    expect(listReads(backend), 2);
  });

  testWidgets('a quiet read that fails leaves the list on screen', (
    tester,
  ) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);
    expect(find.byType(ErrorView), findsNothing);

    backend.offline = true;
    DataRevision.changed();
    await settle(tester);

    expect(
      find.byType(ErrorView),
      findsNothing,
      reason: 'a background read must not turn a working screen into an error',
    );
    expect(find.byType(MyBookingsPage), findsOneWidget);
  });

  testWidgets('the bookings list asks again once a minute while it is on top', (
    tester,
  ) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);
    expect(listReads(backend), 1);

    await tester.pump(const Duration(seconds: 61));
    await settle(tester);
    expect(listReads(backend), 2, reason: 'the desk moved a visit along');

    // A page on top stops the clock: nothing is asked while nobody is looking.
    final NavigatorState navigator = tester.state<NavigatorState>(
      find.byType(Navigator).first,
    );
    navigator.push(
      MaterialPageRoute<void>(
        builder: (_) => const Scaffold(body: Text('صفحة تانية')),
      ),
    );
    await settle(tester);
    final int whileCovered = listReads(backend);
    await tester.pump(const Duration(minutes: 3));
    await settle(tester);
    expect(listReads(backend), whileCovered);
  });

  testWidgets('no page polls faster than the minute it is given', (
    tester,
  ) async {
    final backend = FakeBackend();
    await openBookings(tester, backend);

    await tester.pump(const Duration(minutes: 5));
    await settle(tester);

    // Five minutes on screen is five asks, not a busy loop.
    expect(listReads(backend), lessThanOrEqualTo(6));
  });
}
