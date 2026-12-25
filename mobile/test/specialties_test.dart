import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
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

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('the tab is the centre\'s specialties, including the ones no '
      'doctor is attached to yet', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.departmentProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    expect(find.text('التخصصات'), findsOneWidget);
    // Four specialties have a doctor and «تقويم» has none. It is shown all the
    // same, saying so: the centre adds its specialties before it affiliates
    // doctors to them, and a row that waits for its first doctor reads as a row
    // the app lost.
    expect(find.text('تقويم أسنان'), findsOneWidget);
    expect(find.text('علاج جذور'), findsOneWidget);
    expect(find.text('جراحة فم'), findsOneWidget);
    expect(find.text('أسنان أطفال'), findsOneWidget);
    expect(find.text('تقويم'), findsOneWidget);
    expect(find.text('لا يوجد أطباء'), findsWidgets);
    expect(find.text('لا توجد تخصصات بعد'), findsNothing);
  });

  testWidgets('a doctor without a specialty shows no second line', (
    tester,
  ) async {
    // The shape a centre has before its doctors carry a specialty: the card
    // must not borrow the name of an offering to fill the line.
    final backend = FakeBackend()..withoutDoctorSpecialty = true;
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DoctorsPage(
          providerId: FakeBackend.departmentProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    expect(find.text('د. يارا عادل'), findsWidgets);
    // None of the services the doctor gives takes the line under the name.
    expect(find.text('خلع جراحي'), findsNothing);
    expect(find.text('تقويم أسنان'), findsNothing);
    expect(find.text('جراحة فم'), findsNothing);
  });

  testWidgets('the home carries the specialties, not the service categories', (
    tester,
  ) async {
    AppConfig.overrideCenter(
      id: FakeBackend.departmentProviderId,
    );
    addTearDown(() => AppConfig.overrideCenter());
    final backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.departmentProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);
    // The row sits below the doctors, and the page builds what it shows: the
    // scroll is what puts it on screen.
    tester
        .state<ScrollableState>(
          find
              .byWidgetPredicate(
                (Widget widget) =>
                    widget is Scrollable &&
                    widget.axisDirection == AxisDirection.down,
              )
              .first,
        )
        .position
        .jumpTo(420);
    await settle(tester);

    // Scoped to the page: «التخصصات» is also the name of the tab below.
    expect(
      find.descendant(
        of: find.byType(CenterHome),
        matching: find.text('التخصصات'),
      ),
      findsOneWidget,
    );
    expect(find.text('تقويم أسنان'), findsWidgets);
    expect(find.text('جراحة فم'), findsWidgets);
    // The doctor's card and the specialty row both carry it; what must not
    // appear is a row of nothing under a title.
    expect(find.text('علاج جذور'), findsWidgets);
  });

  testWidgets('no specialties and no categories means no section at all', (
    tester,
  ) async {
    AppConfig.overrideCenter(
      id: FakeBackend.departmentProviderId,
    );
    addTearDown(() => AppConfig.overrideCenter());
    final backend = FakeBackend()
      ..failSpecialties = true
      ..failCategories = true
      ..withoutCategories = true;
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.departmentProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    // Nothing to put under the title, so the title goes too: the white band
    // the patient saw was a heading over an empty row. The tab below keeps its
    // own name, so this is scoped to the page.
    expect(
      find.descendant(
        of: find.byType(CenterHome),
        matching: find.text('التخصصات'),
      ),
      findsNothing,
    );
  });

  testWidgets('a specialty opens the doctors who work in it', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.departmentProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    await tester.tap(find.text('جراحة فم'));
    await settle(tester);

    // The specialty's own page, titled with the specialty, carrying its doctor
    // and not the other three.
    // The specialty's name is on the page it opened, in the bar: the card
    // behind it keeps its own copy, so this is at least one.
    expect(find.text('جراحة فم'), findsWidgets);
    expect(find.text('د. يارا عادل'), findsOneWidget);
    expect(find.text('د. هالة منصور'), findsNothing);
  });

  testWidgets('a row of discs that fits is centred, with the same gap at both ends', (
    tester,
  ) async {
    // Four discs of 76 and three gaps of 12 need 340 of the 342 the page leaves
    // between its margins: they fit, so the group is centred and the spare is split
    // evenly. The item used to carry 8px of slack nothing drew in, which made four
    // discs measure as a row that overflows and pushed them to one side.
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    addTearDown(() => AppConfig.overrideCenter());

    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });

    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(CenterHome(onOpenDoctors: () {}, onOpenBookings: () {})),
    );
    await settle(tester);

    // Every disc is a ClipOval, and the specialties come before the services on the
    // page: the first four ovals are the four discs of this row.
    final Finder ovals = find.byType(ClipOval);
    expect(ovals.evaluate().length, greaterThanOrEqualTo(4));

    final Rect first = tester.getRect(ovals.at(0));
    final Rect last = tester.getRect(ovals.at(3));

    expect(first.left, closeTo(390 - last.right, 1));
    expect(first.left, greaterThan(0));
  });
}
