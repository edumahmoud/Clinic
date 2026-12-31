import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/booking/ui/confirm_booking_page.dart';
import 'package:clinicflow/features/doctors/ui/doctor_schedule_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «مواعيد الطبيب»: the days the API published, folded, with the two facts the
/// screen must not confuse - a day that is full and a day that is not there.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root != null) {
    final File file = File(
      '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
    if (file.existsSync()) {
      final FontLoader icons = FontLoader('MaterialIcons');
      icons.addFont(
        Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
      );
      await icons.load();
    }
  }
}

Map<String, dynamic> _slot(String startsAt, {int? price = 30000}) =>
    <String, dynamic>{
      'starts_at': startsAt,
      'ends_at': startsAt,
      'offering_id': 'off1',
      'service_name': 'كشف',
      'price_minor': price,
      'currency': 'EGP',
      'duration_minutes': 30,
    };

Map<String, dynamic> _week({
  bool hasSchedule = true,
  List<Map<String, dynamic>>? days,
  List<Map<String, dynamic>>? branches,
}) => <String, dynamic>{
  'id': 'doc1',
  'provider_id': 'prov1',
  'name': 'سارة سعيد',
  'specialty': 'تقويم الأسنان',
  'photo_url': null,
  'has_schedule': hasSchedule,
  'from': '2027-01-02',
  'to': '2027-01-08',
  'branches':
      branches ??
      <Map<String, dynamic>>[
        <String, dynamic>{
          'branch_id': 'br1',
          'branch_name': 'مركز طامية',
          'timezone': 'Africa/Cairo',
          'available_count': 2,
        },
      ],
  'days': days ?? <Map<String, dynamic>>[],
  'omitted': <String, dynamic>{'closed': 3, 'no_published_week': 0, 'past': 0},
  'next_slot': <String, dynamic>{
    'starts_at': '2027-01-02 09:00:00.000000',
    'ends_at': '2027-01-02 09:30:00.000000',
    'branch_id': 'br1',
    'branch_name': 'مركز طامية',
    'offering_id': 'off1',
    'service_name': 'كشف',
    'timezone': 'Africa/Cairo',
  },
};

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  Future<Harness> open(WidgetTester tester, Map<String, dynamic> week) async {
    final Harness harness = Harness(
      backend: FakeBackend()..doctorWeekJson = week,
    );
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(const DoctorSchedulePage(doctorId: 'doc1')),
    );
    await tester.pumpAndSettle();
    return harness;
  }

  testWidgets('today opens on arrival, its hours on the branch clock', (
    tester,
  ) async {
    await open(
      tester,
      _week(
        days: <Map<String, dynamic>>[
          <String, dynamic>{
            'date': '2027-01-02',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 2,
            // 09:00 UTC is 11:00 in Cairo: a patient abroad reads the hour
            // they have to be at the clinic.
            'slots': <Map<String, dynamic>>[
              _slot('2027-01-02 09:00:00.000000'),
              _slot('2027-01-02 12:30:00.000000'),
            ],
          },
          <String, dynamic>{
            'date': '2027-01-03',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'fully_booked',
            'available_count': 0,
            'slots': <Map<String, dynamic>>[],
          },
        ],
      ),
    );

    // Today's row is open: its two hours are on the screen. 09:00 UTC is
    // 11:00 in Cairo, and the head's nearest-hour line says it too.
    expect(find.textContaining('١١:٠٠'), findsNWidgets(2));
    expect(find.textContaining('٢:٣٠'), findsOneWidget);
    // The full day is a row, and its sentence is not on screen until it opens.
    expect(find.text('كل مواعيد اليوم محجوزة'), findsNothing);
  });

  testWidgets('a day the API left out is not a row, a full day says so', (
    tester,
  ) async {
    await open(
      tester,
      _week(
        days: <Map<String, dynamic>>[
          <String, dynamic>{
            'date': '2027-01-02',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 1,
            'slots': <Map<String, dynamic>>[_slot('2027-01-02 09:00:00.000000')],
          },
          <String, dynamic>{
            'date': '2027-01-03',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'fully_booked',
            'available_count': 0,
            'slots': <Map<String, dynamic>>[],
          },
        ],
      ),
    );

    // The closed day (2027-01-04) is only counted in `omitted`: no row for it.
    expect(find.textContaining('٤ يناير'), findsNothing);
    // Opening the full day says it is full, in words.
    await tester.tap(find.textContaining('٣ يناير').first);
    await tester.pumpAndSettle();
    expect(find.text('كل مواعيد اليوم محجوزة'), findsOneWidget);
  });

  testWidgets('a doctor with no published week is told so', (tester) async {
    await open(tester, _week(hasSchedule: false));
    expect(find.text('لم تُنشر مواعيد الطبيب بعد'), findsOneWidget);
  });

  testWidgets('a branch chip narrows the week to that branch', (tester) async {
    await open(
      tester,
      _week(
        branches: <Map<String, dynamic>>[
          <String, dynamic>{
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'available_count': 1,
          },
          <String, dynamic>{
            'branch_id': 'br2',
            'branch_name': 'فرع الزمالك',
            'timezone': 'Africa/Cairo',
            'available_count': 1,
          },
        ],
        days: <Map<String, dynamic>>[
          <String, dynamic>{
            'date': '2027-01-02',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 1,
            'slots': <Map<String, dynamic>>[_slot('2027-01-02 09:00:00.000000')],
          },
          <String, dynamic>{
            'date': '2027-01-05',
            'branch_id': 'br2',
            'branch_name': 'فرع الزمالك',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 1,
            'slots': <Map<String, dynamic>>[_slot('2027-01-05 14:00:00.000000')],
          },
        ],
      ),
    );

    // Both branches, so both days are rows: the second of January twice (the
    // head's nearest hour and the row) and the fifth once.
    expect(find.textContaining('٢ يناير'), findsNWidgets(2));
    expect(find.textContaining('٥ يناير'), findsOneWidget);
    await tester.tap(find.text('فرع الزمالك').first);
    await tester.pumpAndSettle();
    // Narrowed to Zamalek: the Tamiya day is gone, with the head that named it.
    expect(find.textContaining('٢ يناير'), findsNothing);
    expect(find.textContaining('٥ يناير'), findsNWidgets(2));
  });

  testWidgets('a published hour opens the booking for that service and time', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..availabilitySlots = <Map<String, dynamic>>[
        <String, dynamic>{
          // The calendar answers the same instant the week published: the API
          // writes UTC without a suffix, and the zone is for the clock only.
          'id': 'slot-1100',
          'starts_at': '2027-01-02 09:00:00',
          'ends_at': '2027-01-02 09:30:00',
          'status': 'available',
        },
      ]
      ..doctorWeekJson = _week(
        days: <Map<String, dynamic>>[
          <String, dynamic>{
            'date': '2027-01-02',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 1,
            'slots': <Map<String, dynamic>>[_slot('2027-01-02 09:00:00.000000')],
          },
        ],
      );
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        const DoctorSchedulePage(doctorId: 'doc1', providerName: 'مركز إتقان'),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.textContaining('١١:٠٠').last);
    await tester.pumpAndSettle();

    // The confirmation screen for that hour, not a second booking path.
    expect(find.byType(ConfirmBookingPage), findsOneWidget);
    expect(find.textContaining('كشف'), findsWidgets);
  });

  testWidgets('golden: the doctor week, one day open and one full', (
    tester,
  ) async {
    await open(
      tester,
      _week(
        days: <Map<String, dynamic>>[
          <String, dynamic>{
            'date': '2027-01-02',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'open',
            'available_count': 3,
            'slots': <Map<String, dynamic>>[
              _slot('2027-01-02 09:00:00.000000'),
              _slot('2027-01-02 09:30:00.000000'),
              _slot('2027-01-02 12:30:00.000000'),
            ],
          },
          <String, dynamic>{
            'date': '2027-01-03',
            'branch_id': 'br1',
            'branch_name': 'مركز طامية',
            'timezone': 'Africa/Cairo',
            'state': 'fully_booked',
            'available_count': 0,
            'slots': <Map<String, dynamic>>[],
          },
        ],
      ),
    );

    await expectLater(
      find.byType(DoctorSchedulePage),
      matchesGoldenFile('goldens/doctor_week_ar.png'),
    );
  });
}
