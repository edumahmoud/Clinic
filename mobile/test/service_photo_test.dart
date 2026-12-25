import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/widgets/service_thumb.dart';
import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:clinicflow/features/marketplace/ui/clinic_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';
import 'support/network_images.dart';

/// The clinic's own picture of a service, on the cards that sell it — and the
/// same box, in the same place, when the clinic has not given one.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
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

/// A picture decodes off the frame: warm every image on screen, then draw the
/// frames that carry it, or the golden catches an empty box.
Future<void> _settle(WidgetTester tester, {int steps = 10}) async {
  for (int i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (int i = 0; i < 3; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

Future<Harness> _harness(WidgetTester tester, {required bool withPhoto}) async {
  final Uint8List picture = File(
    'test/fixtures/doctor_photo.jpg',
  ).readAsBytesSync();
  HttpOverrides.global = ImageHttpOverrides(picture);
  addTearDown(() => HttpOverrides.global = null);
  imageCache.clear();
  imageCache.clearLiveImages();

  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);

  final harness = Harness(
    backend: FakeBackend()..servicesWithoutPhoto = !withPhoto,
  );
  await harness.signIn();
  await harness.locale.setLocale(const Locale('ar'));
  return harness;
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: the service card carries the clinic\'s own picture', (
    tester,
  ) async {
    final harness = await _harness(tester, withPhoto: true);
    await tester.pumpWidget(
      harness.screen(
        const ClinicPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await _settle(tester);

    // One box, the size the layout reserved for it.
    expect(tester.getSize(find.byType(ServiceThumb).first), const Size(56, 56));

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/64_service_photo_ar.png'),
    );
  });

  testWidgets('a service with no picture keeps the same box and an icon', (
    tester,
  ) async {
    final harness = await _harness(tester, withPhoto: false);
    await tester.pumpWidget(
      harness.screen(
        const ClinicPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await _settle(tester);

    // The list does not move because a clinic uploaded nothing: the box is
    // the same box, with the icon of the work on it.
    expect(tester.getSize(find.byType(ServiceThumb).first), const Size(56, 56));
    expect(find.byIcon(Icons.medical_services_outlined), findsWidgets);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/65_service_photo_fallback_ar.png'),
    );
  });

  testWidgets('the centre page gives each service its own picture, not a face', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    addTearDown(() => AppConfig.overrideCenter());
    final Uint8List picture = File(
      'test/fixtures/doctor_photo.jpg',
    ).readAsBytesSync();
    HttpOverrides.global = ImageHttpOverrides(picture);
    addTearDown(() => HttpOverrides.global = null);
    imageCache.clear();
    imageCache.clearLiveImages();
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    // The centre the home page reads: its own provider row, its catalogue.
    final FakeBackend backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'مركز إتقان لطب الأسنان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(CenterHome(onOpenDoctors: () {}, onOpenBookings: () {})),
    );
    await _settle(tester);

    // The services row reads the picture off the service it sells. A service card
    // that showed a doctor's photograph would tell a patient who will treat them,
    // so the two addresses are pinned apart here.
    final ServiceThumb thumb = tester.widget<ServiceThumb>(
      find.byType(ServiceThumb).first,
    );
    expect(thumb.photoUrl, contains('services/'));
    expect(thumb.photoUrl, isNot(contains('doctors/')));
  });
}
