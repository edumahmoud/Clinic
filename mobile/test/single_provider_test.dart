import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:clinicflow/features/marketplace/ui/search_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend centreBackend() {
  final backend = FakeBackend();
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.previewProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('a build that names one clinic opens on that clinic', (
    tester,
  ) async {
    AppConfig.overrideCenter(
      id: FakeBackend.previewProviderId,
    );
    final harness = Harness(backend: centreBackend());
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    // No list to choose from: the centre's own home is the first screen.
    expect(find.byType(CenterHome), findsOneWidget);
    expect(find.byType(HomePage), findsNothing);
    // skipOffstage: false, because a marketplace tab lives offstage in the
    // shell's IndexedStack and a default finder would not see it either way.
    expect(find.byType(SearchPage, skipOffstage: false), findsNothing);
    // The centre's name is data from the API; the app never prints one of its
    // own.
    // The centre's own catalogue: its doctors, its services, its branch.
    expect(find.text('د. هالة منصور'), findsWidgets);
    // No speciality word on a doctor card: every doctor in this app is a
    // dentist, so the card carries the face and the name only.
    expect(find.text('أسنان'), findsNothing);
    // The branch sits below the fold of a 390×844 phone, and the doctor card
    // is taller than it was: the scroll has to go further to reach it. The
    // page is a CustomScrollView now, and the first Scrollable on screen is
    // the tab pager, so the page's own vertical one is the one to move.
    final Finder vertical = find.byWidgetPredicate(
      (Widget widget) =>
          widget is Scrollable && widget.axisDirection == AxisDirection.down,
    );
    tester.state<ScrollableState>(vertical.first).position.jumpTo(700);
    await settle(tester);
    expect(find.text('فرع مدينة نصر'), findsWidgets);
  });

  testWidgets('the centre bar is departments, branches, home, appointments, account', (
    tester,
  ) async {
    AppConfig.overrideCenter(
      id: FakeBackend.previewProviderId,
    );
    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    for (final String label in <String>['التخصصات', 'الفروع', 'مواعيدي', 'حسابي']) {
      expect(
        find.descendant(
          of: find.byKey(const Key('bottom-bar')),
          matching: find.text(label),
        ),
        findsOneWidget,
      );
    }

    // The doctors are a page of their own now: the bar's second tab is the
    // branches, and the doctors open from the home page's «عرض الكل».
    await tester.tap(find.text('عرض الكل').first);
    await settle(tester);

    expect(find.byType(DoctorsPage), findsOneWidget);
    expect(find.text('د. هالة منصور'), findsWidgets);

    // The doctor's own page: their services and the door into booking.
    await tester.tap(find.text('د. هالة منصور').last);
    await settle(tester);

    expect(find.byType(DoctorPage), findsOneWidget);
    // The centre's own name for its own service, printed whole. The card used
    // to drop the word «كشف» from the front and show «أسنان» instead. The days
    // take the top of the page now, so the services are read after scrolling
    // to them.
    await tester.scrollUntilVisible(
      find.text('كشف أسنان'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await settle(tester);
    expect(find.text('كشف أسنان'), findsWidgets);
    expect(find.text('حجز موعد'), findsWidgets);
  });

  testWidgets('a doctor is one entry however many services they give', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final backend = centreBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(DoctorsPage(providerId: FakeBackend.previewProviderId)),
    );
    await settle(tester);

    // The fake catalogue gives one doctor one service: one card, one name.
    expect(find.text('د. هالة منصور'), findsOneWidget);
    // No price on a doctor's card: it belongs to the booking, not the listing.
    expect(find.textContaining('ج.م'), findsNothing);
  });

  testWidgets('the medical record sits inside the account in a centre build', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    await tester.tap(
      find.descendant(
        of: find.byKey(const Key('bottom-bar')),
        matching: find.text('حسابي'),
      ),
    );
    await settle(tester);

    // Under the health summary, which the page carries above it now.
    await tester.scrollUntilVisible(
      find.text('السجل الطبي'),
      200,
      scrollable: find.byWidgetPredicate(
        (Widget widget) =>
            widget is Scrollable && widget.axisDirection == AxisDirection.down,
      ).first,
    );
    await tester.pumpAndSettle();

    expect(find.text('السجل الطبي'), findsOneWidget);
  });

  testWidgets('without a provider id the marketplace is unchanged', (
    tester,
  ) async {
    AppConfig.overrideCenter();
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.byType(HomePage), findsOneWidget);
    expect(find.byType(CenterHome), findsNothing);
    // The tabs are pages now, built as they come into view: the search tab is
    // the one the bar names, and opening it shows the marketplace search.
    await tester.tap(find.text('بحث'));
    await settle(tester);
    expect(find.byType(SearchPage), findsOneWidget);
  });

  testWidgets('a provider id that is not on the server says so', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: 'no-such-provider');
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.text('هذا المركز غير متاح الآن.'), findsOneWidget);
  });
}
