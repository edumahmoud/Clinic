import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// A doctor who works at two centres: the days split by branch, each branch
/// with its own name over its own hours, never one mixed week.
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

Map<String, dynamic> _offering({
  required String id,
  required String branchId,
  required String branchName,
  required int priceMinor,
}) => <String, dynamic>{
  'id': id,
  'service_id': 'svc1',
  'doctor_profile_id': 'doc1',
  'branch_id': branchId,
  'branch_name': branchName,
  'booking_mode': 'instant',
  'duration_minutes': 30,
  'price_minor': priceMinor,
  'currency': 'EGP',
  'collection_policy': 'at_clinic',
  'doctor_name': 'د. هالة منصور',
  'doctor_specialty': 'كشف',
  'photo_url': 'https://example.test/hala.jpg',
};

Map<String, dynamic> _catalogue() => <String, dynamic>{
  'provider_id': 'prov1',
  'services': <Map<String, dynamic>>[
    <String, dynamic>{
      'id': 'svc1',
      'name_ar': 'كشف',
      'name_en': 'Checkup',
      'default_duration_minutes': 30,
    },
  ],
  'offerings': <Map<String, dynamic>>[
    _offering(
      id: 'off-tamiya',
      branchId: 'br-tamiya',
      branchName: 'مركز طامية',
      priceMinor: 30000,
    ),
    _offering(
      id: 'off-masala',
      branchId: 'br-masala',
      branchName: 'مركز المسلة',
      priceMinor: 35000,
    ),
  ],
};

Map<String, dynamic> _slot(String id, String startsAt, String endsAt) =>
    <String, dynamic>{
      'id': id,
      'starts_at': startsAt,
      'ends_at': endsAt,
      'status': 'available',
    };

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  testWidgets('a doctor at two branches reads as two weeks, each named', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..availabilityByOffering = <String, List<Map<String, dynamic>>>{
        // Tamiya keeps its hours on the 3rd, Masala on the 4th: each branch
        // answers for itself.
        'off-tamiya': <Map<String, dynamic>>[
          _slot('t1', '2027-01-03 09:00:00', '2027-01-03 09:30:00'),
        ],
        'off-masala': <Map<String, dynamic>>[
          _slot('m1', '2027-01-04 10:00:00', '2027-01-04 10:30:00'),
        ],
      };
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    final ClinicCatalogue catalogue = ClinicCatalogue.fromJson(_catalogue());
    final CenterDoctor doctor = groupDoctors(catalogue, 'ar').single;

    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: doctor,
          providerName: 'مركز إتقان',
          catalogue: catalogue,
        ),
      ),
    );
    await tester.pumpAndSettle();

    // One section per branch, named, and each with the hour it holds: 09:00
    // and 10:00 UTC read at a Cairo branch.
    expect(find.text('مركز طامية'), findsOneWidget);
    expect(find.text('مركز المسلة'), findsOneWidget);
    expect(find.textContaining('١١:٠٠'), findsOneWidget);
    expect(find.textContaining('١٢:٠٠'), findsOneWidget);

    await expectLater(
      find.byType(DoctorPage),
      matchesGoldenFile('goldens/doctor_page_branches_ar.png'),
    );
  });

  testWidgets('an hour is booked at the branch that published it', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..availabilityByOffering = <String, List<Map<String, dynamic>>>{
        'off-tamiya': <Map<String, dynamic>>[
          _slot('t1', '2027-01-03 09:00:00', '2027-01-03 09:30:00'),
        ],
        'off-masala': <Map<String, dynamic>>[
          _slot('m1', '2027-01-04 10:00:00', '2027-01-04 10:30:00'),
        ],
      };
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    final ClinicCatalogue catalogue = ClinicCatalogue.fromJson(_catalogue());
    final CenterDoctor doctor = groupDoctors(catalogue, 'ar').single;

    tester.view.physicalSize = const Size(390, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: doctor,
          providerName: 'مركز إتقان',
          catalogue: catalogue,
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Masala's hour, not Tamiya's: the booking sheet opens on the offering the
    // branch published, which is the branch the patient is looking at.
    await tester.tap(find.textContaining('١٢:٠٠'));
    await tester.pumpAndSettle();
    // The sheet says which place the hour is at, and offers that hour.
    expect(find.textContaining('مركز المسلة'), findsWidgets);
    expect(find.textContaining('١٢:٠٠'), findsWidgets);
  });
}
