import 'package:clinicflow/features/booking/ui/day_cards.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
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

/// A doctor who gives two services, and whose catalogue saved each of them
/// twice - the shape the live centre's data has.
Map<String, dynamic> doctorCatalogue() => <String, dynamic>{
      'provider_id': FakeBackend.previewProviderId,
      'services': <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 'svc-follow',
          'name_ar': 'متابعة',
          'name_en': 'Follow-up',
          'default_duration_minutes': 30,
        },
        <String, dynamic>{
          'id': 'svc-consult',
          'name_ar': 'استشارة باطنة',
          'name_en': 'Internal medicine consult',
          'category': 'كشف',
          'default_duration_minutes': 45,
        },
      ],
      'offerings': <Map<String, dynamic>>[
        for (final List<Object> row in <List<Object>>[
          <Object>['off-follow-a', 'svc-follow', 30, 35000, 'فرع مدينة نصر'],
          <Object>['off-follow-b', 'svc-follow', 30, 35000, 'فرع مدينة نصر'],
          <Object>['off-consult-a', 'svc-consult', 45, 25000, 'فرع الزمالك'],
          <Object>['off-consult-b', 'svc-consult', 45, 25000, 'فرع الزمالك'],
        ])
          <String, dynamic>{
            'id': row[0],
            'service_id': row[1],
            'doctor_profile_id': 'doc-rania',
            'branch_id': 'br-${row[1]}',
            'booking_mode': 'instant',
            'duration_minutes': row[2],
            'price_minor': row[3],
            'currency': 'EGP',
            'collection_policy': 'at_clinic',
            'doctor_name': 'د. رانيا محمود',
            'category': 'كشف',
            'branch_name': row[4],
          },
      ],
    };

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  test('a service saved twice is one doctor, and one card', () {
    final catalogue = ClinicCatalogue.fromJson(doctorCatalogue());
    final doctors = groupDoctors(catalogue, 'ar');

    expect(doctors, hasLength(1));
    // Four rows in, two services out: the repeat carries nothing that tells it
    // apart from its twin.
    expect(doctors.single.offerings, hasLength(2));
    expect(
      doctors.single.offerings.map((Offering o) => o.serviceId).toList(),
      <String>['svc-follow', 'svc-consult'],
    );
  });

  test('two appointments that differ in length are both kept', () {
    final offerings = <Offering>[
      Offering.fromJson(<String, dynamic>{
        'id': 'a',
        'service_id': 'svc',
        'doctor_profile_id': 'doc',
        'branch_id': 'br',
        'duration_minutes': 30,
        'price_minor': 35000,
        'currency': 'EGP',
        'collection_policy': 'at_clinic',
      }),
      Offering.fromJson(<String, dynamic>{
        'id': 'b',
        'service_id': 'svc',
        'doctor_profile_id': 'doc',
        'branch_id': 'br',
        'duration_minutes': 45,
        'price_minor': 35000,
        'currency': 'EGP',
        'collection_policy': 'at_clinic',
      }),
    ];

    expect(distinctOfferings(offerings), hasLength(2));
  });

  testWidgets('the doctor page shows only the days with a free time', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();
    final catalogue = ClinicCatalogue.fromJson(doctorCatalogue());
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: groupDoctors(catalogue, 'ar').single,
          providerName: 'مركز إتقان لطب الأسنان',
          catalogue: catalogue,
        ),
      ),
    );
    await settle(tester);

    // Six of the fourteen days in the window hold a free time, so six rows.
    expect(find.byType(DayCards), findsOneWidget);
    final DayCards cards = tester.widget<DayCards>(find.byType(DayCards));
    expect(cards.days, hasLength(6));

    // No row for a day with nothing behind it, and no "none" anywhere.
    expect(find.text('لا شيء'), findsNothing);

    // The name is in the app bar, once, and the centre's name is not on this
    // page at all: the patient reached it through the centre's own logo.
    expect(find.text('د. رانيا محمود'), findsOneWidget);
    expect(find.text('مركز إتقان لطب الأسنان'), findsNothing);

    // The services are the chosen branch's: «متابعة» is given at مدينة نصر and
    // «استشارة باطنة» at الزمالك, so the page carries the first one only, once.
    // The header takes the top of the page, so the rows are read after
    // scrolling to them rather than assumed to be on screen already.
    await tester.scrollUntilVisible(
      find.text('متابعة'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await settle(tester);
    expect(find.text('متابعة'), findsOneWidget);
    expect(find.text('استشارة باطنة'), findsNothing);
    expect(find.text('حجز موعد'), findsWidgets);

    // The other branch, chosen under the name, brings its own service.
    await tester.scrollUntilVisible(
      find.text('فرع الزمالك'),
      -300,
      scrollable: find.byType(Scrollable).first,
    );
    await settle(tester);
    await tester.tap(find.text('فرع الزمالك').first);
    await settle(tester);
    await tester.scrollUntilVisible(
      find.text('استشارة باطنة'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await settle(tester);
    expect(find.text('استشارة باطنة'), findsOneWidget);
    expect(find.text('متابعة'), findsNothing);
  });

  testWidgets('a calendar that cannot be read says so, and retries', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();
    // Signed in, then the connection goes: only the calendar is unreachable.
    backend.offline = true;
    final catalogue = ClinicCatalogue.fromJson(doctorCatalogue());
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: groupDoctors(catalogue, 'ar').single,
          providerName: 'مركز إتقان لطب الأسنان',
          catalogue: catalogue,
        ),
      ),
    );
    await settle(tester);

    // Not an empty week: the screen says the calendar could not be read.
    expect(find.text('حدث خطأ. حاول مرة أخرى.'), findsOneWidget);
    expect(find.byType(DayCards), findsNothing);

    backend.offline = false;
    await tester.tap(find.text('حاول مرة أخرى').last);
    await settle(tester);

    expect(find.byType(DayCards), findsOneWidget);
  });

  testWidgets('when the cheapest service has nothing free, the next speaks', (
    tester,
  ) async {
    // The internal-medicine consult is the cheaper of the two, so it speaks
    // first; its calendar is empty here.
    final backend = FakeBackend()..emptyOfferings.add('off-consult-a');
    final harness = Harness(backend: backend);
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();
    final catalogue = ClinicCatalogue.fromJson(doctorCatalogue());
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: groupDoctors(catalogue, 'ar').single,
          providerName: 'مركز إتقان لطب الأسنان',
          catalogue: catalogue,
        ),
      ),
    );
    await settle(tester);

    // The cheaper service is empty; the strip shows the other one's calendar
    // instead of an empty week under a heading that promises free days.
    final DayCards cards = tester.widget<DayCards>(find.byType(DayCards));
    expect(cards.days, hasLength(6));
    expect(find.text('لا توجد مواعيد متاحة'), findsNothing);
  });
}
