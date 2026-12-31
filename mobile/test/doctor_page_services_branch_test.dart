import 'dart:io';

import 'dart:typed_data';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/features/booking/ui/day_cards.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';
import 'support/network_images.dart';

/// The services under the doctor follow the branch above them: a service the
/// doctor gives at another branch is not one the patient can book here, so the
/// page does not offer it.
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
  required String serviceId,
  required String branchId,
  required String branchName,
  required int priceMinor,
  String status = 'active',
}) => <String, dynamic>{
  'id': id,
  'service_id': serviceId,
  'doctor_profile_id': 'doc1',
  'branch_id': branchId,
  'branch_name': branchName,
  'booking_mode': 'instant',
  'duration_minutes': 30,
  'price_minor': priceMinor,
  'currency': 'EGP',
  'collection_policy': 'at_clinic',
  'doctor_name': 'د. كريم عطية',
  // The hero draws the doctor's face when the centre uploaded one.
  'photo_url': 'https://example.test/karim.jpg',
  'doctor_specialty': 'كشف',
  'status': status,
};

/// One doctor, two branches, a different service in each.
Map<String, dynamic> _catalogue({String masalaStatus = 'active'}) =>
    <String, dynamic>{
      'provider_id': 'prov1',
      'services': <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 'svc-kashf',
          'name_ar': 'كشف',
          'name_en': 'Checkup',
          'default_duration_minutes': 30,
        },
        <String, dynamic>{
          'id': 'svc-hashw',
          'name_ar': 'حشو',
          'name_en': 'Filling',
          'default_duration_minutes': 45,
        },
      ],
      'offerings': <Map<String, dynamic>>[
        _offering(
          id: 'off-tamiya',
          serviceId: 'svc-kashf',
          branchId: 'br-tamiya',
          branchName: 'مركز طامية',
          priceMinor: 30000,
        ),
        _offering(
          id: 'off-masala',
          serviceId: 'svc-hashw',
          branchId: 'br-masala',
          branchName: 'مركز المسلة',
          priceMinor: 45000,
          status: masalaStatus,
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
    'off-tamiya': <Map<String, dynamic>>[
      _slot('t1', '2027-01-03 09:00:00', '2027-01-03 09:30:00'),
    ],
    'off-masala': <Map<String, dynamic>>[
      _slot('m1', '2027-01-04 10:00:00', '2027-01-04 10:30:00'),
    ],
  };

Future<CenterDoctor> _open(
  WidgetTester tester,
  FakeBackend backend, {
  String masalaStatus = 'active',
}) async {
  // Every network picture answers with the same photograph, so the golden
  // carries the face the phone would draw instead of an empty circle.
  final Uint8List face = File(
    'test/fixtures/doctor_photo.jpg',
  ).readAsBytesSync();
  HttpOverrides.global = ImageHttpOverrides(face);
  addTearDown(() => HttpOverrides.global = null);
  imageCache.clear();
  imageCache.clearLiveImages();

  final Harness harness = Harness(backend: backend);
  await harness.signIn();
  await harness.locale.setLocale(const Locale('ar'));

  final ClinicCatalogue catalogue = ClinicCatalogue.fromJson(
    _catalogue(masalaStatus: masalaStatus),
  );
  final CenterDoctor doctor = groupDoctors(catalogue, 'ar').single;

  tester.view.physicalSize = const Size(390, 1400);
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
  // A picture decodes off the frame: warm it, then draw the frames that carry
  // it, or the golden catches an empty circle where the face should be.
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (var i = 0; i < 3; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  return doctor;
}

void main() {
  setUpAll(_loadFonts);
  setUp(() => appNow = () => DateTime(2027, 1, 2, 8));
  tearDown(() => appNow = DateTime.now);

  testWidgets('the services are the chosen branch\'s services', (tester) async {
    await _open(tester, _backend());

    // Tamiya is the branch with something free, so it is the one the page
    // opens on: its own service only, and not the other branch's.
    expect(find.text('مركز طامية'), findsWidgets);
    expect(find.text('كشف'), findsWidgets);
    expect(find.text('حشو'), findsNothing);

    await expectLater(
      find.byType(DoctorPage),
      matchesGoldenFile('goldens/doctor_page_services_tamiya_ar.png'),
    );

    // The other branch: its service replaces the first one's.
    await tester.tap(find.text('مركز المسلة').first);
    await tester.pumpAndSettle();
    expect(find.text('حشو'), findsWidgets);
    expect(find.text('كشف'), findsNothing);

    await expectLater(
      find.byType(DoctorPage),
      matchesGoldenFile('goldens/doctor_page_services_masala_ar.png'),
    );
  });

  testWidgets('a branch with no service of the doctor says so', (tester) async {
    // The branch has hidden the only service this doctor gives there: the
    // patient gets the branch's name and one clear line, not two empty
    // sections.
    await _open(tester, _backend(), masalaStatus: 'paused');

    await tester.tap(find.text('مركز المسلة').first);
    await tester.pumpAndSettle();

    expect(find.text('لا توجد خدمات متاحة في هذا الفرع'), findsOneWidget);
    expect(find.byType(DayCards), findsNothing);
    expect(find.text('حشو'), findsNothing);
    expect(find.text('الخدمات'), findsNothing);
  });

  testWidgets('one branch means no branch filter at all', (tester) async {
    final FakeBackend backend = _backend();
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    final ClinicCatalogue catalogue = ClinicCatalogue.fromJson(_catalogue());
    final Offering only = catalogue.offerings.first;
    final ClinicCatalogue oneBranch = ClinicCatalogue(
      providerId: catalogue.providerId,
      services: catalogue.services,
      offerings: <Offering>[only],
    );
    final CenterDoctor doctor = groupDoctors(oneBranch, 'ar').single;

    tester.view.physicalSize = const Size(390, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      harness.screen(
        DoctorPage(
          doctor: doctor,
          providerName: 'مركز إتقان',
          catalogue: oneBranch,
        ),
      ),
    );
    await tester.pumpAndSettle();

    // No chips, and the one service the doctor gives is on the page.
    expect(find.text('مركز المسلة'), findsNothing);
    expect(find.text('كشف'), findsWidgets);
    expect(find.byType(DayCards), findsOneWidget);
  });
}
