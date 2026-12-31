import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/booking/ui/day_cards.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctor's page is the app's own page, with no branch in its days; the
/// branch is chosen where the patient actually books, in the booking screen.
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

FakeBackend _backend() => FakeBackend()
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

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  testWidgets('the doctor page carries no branch of its own', (tester) async {
    final Harness harness = Harness(backend: _backend());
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

    // The branches sit under the name, and the days below are the chosen
    // branch's days: Tamiya's single day, not Masala's.
    expect(find.text('مركز طامية'), findsOneWidget);
    expect(find.text('مركز المسلة'), findsOneWidget);
    expect(find.byType(DayCards), findsOneWidget);
    final DayCards cards = tester.widget<DayCards>(find.byType(DayCards));
    expect(cards.days, hasLength(1));

    await expectLater(
      find.byType(DoctorPage),
      matchesGoldenFile('goldens/doctor_page_no_branch_ar.png'),
    );
  });

  testWidgets('the branch is chosen in the booking screen, and it switches', (
    tester,
  ) async {
    final Harness harness = Harness(backend: _backend());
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

    // Another branch: its own days under the same name.
    await tester.tap(find.text('مركز المسلة').first);
    await tester.pumpAndSettle();
    expect(find.textContaining('٤ يناير'), findsWidgets);
    expect(find.textContaining('٣ يناير'), findsNothing);

    // Back to Tamiya, then the day opens the booking screen on that branch.
    await tester.tap(find.text('مركز طامية').first);
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('يناير').first);
    await tester.pumpAndSettle();
    expect(find.text('مركز طامية'), findsWidgets);
    expect(find.text('مركز المسلة'), findsWidgets);
    expect(find.textContaining('١١:٠٠'), findsWidgets);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/booking_branch_filter_ar.png'),
    );

    // Another branch: its own hours, and the first branch's are gone.
    await tester.tap(find.text('مركز المسلة').first);
    await tester.pumpAndSettle();
    expect(find.textContaining('١٢:٠٠'), findsWidgets);
    expect(find.textContaining('١١:٠٠'), findsNothing);
  });
}
