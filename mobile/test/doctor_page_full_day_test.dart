import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctor's own page, unchanged, with the one new rule inside the days:
/// a day the clinic published and filled stays on the grid and says so.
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

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  testWidgets('a full day stays on the grid and says it is taken', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()
      ..availabilitySlots = <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 's1',
          'starts_at': '2027-01-03 09:00:00',
          'ends_at': '2027-01-03 09:30:00',
          'status': 'available',
        },
      ]
      // The same day, all taken: the API lists them apart from the free ones.
      ..availabilityTaken = <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 's2',
          'starts_at': '2027-01-04 09:00:00',
          'ends_at': '2027-01-04 09:30:00',
        },
      ];
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    final ClinicCatalogue catalogue =
        ClinicCatalogue.fromJson(backend.catalogue('prov1'));
    final CenterDoctor doctor = groupDoctors(catalogue, 'ar').first;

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

    // The days are rows now, and the first published day opens on arrival with
    // its hour: 09:00 UTC read at a Cairo branch.
    expect(find.textContaining('١١:٠٠'), findsWidgets);

    await expectLater(
      find.byType(DoctorPage),
      matchesGoldenFile('goldens/doctor_page_full_day_ar.png'),
    );

    // The filled day keeps a row of its own, and says so when it opens.
    await tester.tap(find.textContaining('٤ يناير').first);
    await tester.pumpAndSettle();
    expect(find.text('كل مواعيد اليوم محجوزة'), findsOneWidget);
  });
}
