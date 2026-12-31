import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctors list: the tile exactly as it was, with the week's three lines
/// under it.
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

Map<String, dynamic> _doctor({
  required String id,
  required String name,
  required String specialty,
  List<Map<String, dynamic>>? days,
  bool hasSchedule = true,
  String branchId = 'br1',
  String branchName = 'مركز طامية',
}) => <String, dynamic>{
  'id': id,
  'name': name,
  'specialty': specialty,
  'photo_url': null,
  'has_schedule': hasSchedule,
  'branches': <Map<String, dynamic>>[
    <String, dynamic>{
      'branch_id': branchId,
      'branch_name': branchName,
      'timezone': 'Africa/Cairo',
      'available_count': 4,
    },
  ],
  // A doctor with no published week has no nearest hour either: the API sends
  // null, and the card says the week is not published.
  'next_slot': hasSchedule
      ? <String, dynamic>{
          'starts_at': '2027-01-02 09:00:00.000000',
          'ends_at': '2027-01-02 09:30:00.000000',
          'branch_id': branchId,
          'branch_name': branchName,
          'offering_id': 'off1',
          'service_name': 'كشف',
          'timezone': 'Africa/Cairo',
        }
      : null,
  'days':
      days ??
      <Map<String, dynamic>>[
        <String, dynamic>{
          'date': '2027-01-02',
          'available_count': 4,
          'state': 'open',
        },
      ],
  'omitted': <String, dynamic>{'closed': 3, 'no_published_week': 0, 'past': 0},
  'services': <Map<String, dynamic>>[],
};

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  testWidgets('the nearest hour, the week dots and the way in sit under the card', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..doctorsList = <Map<String, dynamic>>[
        _doctor(id: 'doc1', name: 'د. هالة منصور', specialty: 'كشف'),
      ]
      ..doctorWeekJson = <String, dynamic>{
        'id': 'doc1',
        'provider_id': 'prov1',
        'name': 'د. هالة منصور',
        'specialty': 'كشف',
        'has_schedule': true,
        'branches': <Map<String, dynamic>>[],
        'days': <Map<String, dynamic>>[],
        'next_slot': null,
      };
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        const DoctorsPage(providerId: 'prov1', providerName: 'مركز إتقان'),
      ),
    );
    await tester.pumpAndSettle();

    // The card is still the card: its own name is there, once.
    expect(find.text('د. هالة منصور'), findsOneWidget);
    // Under it: the nearest hour, in the branch's clock (09:00 UTC = 11:00).
    // The label sits over the hour, so the phrase appears with the line.
    expect(find.textContaining('أقرب موعد متاح'), findsWidgets);
    expect(find.textContaining('١١:٠٠'), findsOneWidget);
    // And the way into the whole week.
    expect(find.text('أسبوعه'), findsOneWidget);

    await tester.tap(find.text('أسبوعه'));
    await tester.pumpAndSettle();
    // The doctor's own page, the one the app already has.
    expect(find.byType(DoctorPage), findsOneWidget);
  });

  testWidgets('golden: three doctors, each with its week', (tester) async {
    final FakeBackend backend = FakeBackend()
      ..thirdDoctor = true
      ..siblingDoctor = true
      ..doctorsList = <Map<String, dynamic>>[
        _doctor(
          id: 'doc1',
          name: 'د. هالة منصور',
          specialty: 'تقويم أسنان',
          days: <Map<String, dynamic>>[
            <String, dynamic>{'date': '2027-01-02', 'available_count': 4, 'state': 'open'},
            <String, dynamic>{'date': '2027-01-03', 'available_count': 2, 'state': 'open'},
            <String, dynamic>{'date': '2027-01-05', 'available_count': 3, 'state': 'open'},
          ],
        ),
        _doctor(
          id: 'doc2',
          name: 'د. عمر فتحي',
          specialty: 'علاج الجذور',
          days: <Map<String, dynamic>>[
            <String, dynamic>{'date': '2027-01-04', 'available_count': 0, 'state': 'fully_booked'},
          ],
        ),
        _doctor(
          id: 'doc3',
          name: 'د. كريم عطية',
          specialty: 'زراعة الأسنان',
          hasSchedule: false,
          days: <Map<String, dynamic>>[],
        ),
      ];
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        const DoctorsPage(providerId: 'prov1', providerName: 'مركز إتقان'),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(DoctorsPage),
      matchesGoldenFile('goldens/doctors_week_strip_ar.png'),
    );
  });

  testWidgets('the branches filter the list, and each card names its own', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..doctorsList = <Map<String, dynamic>>[
        _doctor(id: 'doc1', name: 'د. هالة منصور', specialty: 'تقويم أسنان'),
        _doctor(
          id: 'doc3',
          name: 'د. كريم عطية',
          specialty: 'علاج الجذور',
          branchId: 'br2',
          branchName: 'مركز المسلة',
        ),
      ];
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        const DoctorsPage(providerId: 'prov1', providerName: 'مركز إتقان'),
      ),
    );
    await tester.pumpAndSettle();

    // Every branch the centre's doctors work at is a chip, and the default is
    // all of them.
    expect(find.text('كل الفروع'), findsOneWidget);
    expect(find.text('مركز طامية'), findsWidgets);
    expect(find.text('مركز المسلة'), findsWidgets);
    expect(find.text('د. هالة منصور'), findsOneWidget);
    expect(find.text('د. كريم عطية'), findsOneWidget);

    await expectLater(
      find.byType(DoctorsPage),
      matchesGoldenFile('goldens/doctors_list_branches_ar.png'),
    );

    // Picking a branch leaves only the doctor who works there.
    await tester.tap(find.text('مركز المسلة').first);
    await tester.pumpAndSettle();
    expect(find.text('د. كريم عطية'), findsOneWidget);
    expect(find.text('د. هالة منصور'), findsNothing);
  });
}
