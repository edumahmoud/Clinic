import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/media.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'fake_backend.dart';
import 'harness.dart';
import 'network_images.dart';

/// Everything a banners test needs: the fonts the goldens photograph, a home
/// with the centre's banners on it, and the ids the taps have to open.

Future<void> loadBannerFonts() async {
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

/// Every test asks for its pictures under its own address: a picture a previous
/// test already failed to load stays failed in the image cache, and the golden
/// would photograph the words that stand in for it.
int _pictures = 0;

Map<String, dynamic> bannerRow(
  String id,
  String title, {
  required String type,
  String? targetId,
  required int order,
}) => <String, dynamic>{
  'id': id,
  'title': title,
  'image_url': 'banners/$id/image?v=${_pictures++}',
  'target': <String, dynamic>{'type': type, 'id': targetId},
  'sort_order': order,
};

/// The three banners the tests use, aimed at the doctor and the offering the
/// fake backend's own catalogue carries.
Map<String, dynamic> bannersPayload(
  FakeBackend backend, {
  bool enabled = true,
  String? only,
}) {
  final Map<String, dynamic> catalogue = backend.departmentCatalogue(
    FakeBackend.departmentProviderId,
  );
  final List<Map<String, dynamic>> offerings =
      (catalogue['offerings'] as List<Object?>).cast<Map<String, dynamic>>();
  final String doctorId = '${offerings.first['doctor_profile_id']}';
  final String offeringId = '${offerings.first['id']}';

  final List<Map<String, dynamic>> rows = <Map<String, dynamic>>[
    bannerRow(
      'ban-doctor',
      'عرض الشهر على الكشف',
      type: 'doctor',
      targetId: doctorId,
      order: 2,
    ),
    bannerRow(
      'ban-offering',
      'احجز تقويم الأسنان',
      type: 'offering',
      targetId: offeringId,
      order: 1,
    ),
    bannerRow('ban-none', 'صورة بلا وجهة', type: 'none', order: 3),
    <String, dynamic>{
      'id': 'ban-nopicture',
      'title': 'بانر بدون صورة',
      'image_url': '',
      'target': <String, dynamic>{'type': 'none', 'id': null},
      'sort_order': 4,
    },
  ];

  return <String, dynamic>{
    'provider_id': FakeBackend.departmentProviderId,
    'enabled': enabled,
    'banners': only == null
        ? rows
        : rows.where((Map<String, dynamic> row) => row['id'] == only).toList(),
  };
}

Future<Harness> pumpHomeWithBanners(
  WidgetTester tester, {
  bool withBanners = false,
  bool enabled = true,
  String? only,
  bool fail = false,
  bool pictures = false,
  bool scrollToBanners = true,
  List<Map<String, dynamic>>? branches,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);

  AppConfig.overrideCenter(id: FakeBackend.departmentProviderId);
  addTearDown(() => AppConfig.overrideCenter());

  final FakeBackend backend = FakeBackend();
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.departmentProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  if (withBanners) {
    backend.bannersJson = bannersPayload(backend, enabled: enabled, only: only);
  }
  backend.failBanners = fail;
  backend.branchesJson = branches;

  if (pictures) {
    final Uint8List face = File(
      'test/fixtures/doctor_photo.jpg',
    ).readAsBytesSync();
    // A banner is not a face: the golden photographs the centre's artwork, so
    // every banner address answers with a banner-shaped picture.
    final Uint8List artwork = File(
      'test/fixtures/banner.png',
    ).readAsBytesSync();
    final Map<String, Uint8List> byUrl = <String, Uint8List>{};
    for (final Object? row
        in (backend.bannersJson?['banners'] as List<Object?>?) ??
            const <Object?>[]) {
      if (row is! Map<String, dynamic>) {
        continue;
      }
      final String? url = mediaUrl('${row['image_url']}');
      if (url != null) {
        byUrl[url] = artwork;
      }
    }
    HttpOverrides.global = ImageHttpOverrides(face, byUrl: byUrl);
    addTearDown(() => HttpOverrides.global = null);
    imageCache.clear();
    imageCache.clearLiveImages();
  }

  final Harness harness = Harness(backend: backend);
  await harness.locale.setLocale(const Locale('ar'));
  await harness.signIn();
  await tester.pumpWidget(
    harness.screen(CenterHome(onOpenDoctors: () {}, onOpenBookings: () {})),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  if (scrollToBanners &&
      find.byKey(const Key('home-banners')).evaluate().isNotEmpty) {
    await tester.ensureVisible(find.byKey(const Key('home-banners')));
    await tester.pumpAndSettle();
  }
  return harness;
}

/// The row's own centre: the picture the patient sees, wherever the swipe sits.
Offset bannerRowCentre(WidgetTester tester) =>
    tester.getCenter(find.byKey(const Key('home-banners')));

/// Two branches, the way the centre's own route lists them: enough for the
/// section to carry a «عرض الكل» in its header.
List<Map<String, dynamic>> branchesFixture() => <Map<String, dynamic>>[
  <String, dynamic>{
    'id': 'br-nasr',
    'name': 'فرع مدينة نصر',
    'address': 'ميدان المسلة _ الفيوم',
    'phone': '01000000000',
  },
  <String, dynamic>{
    'id': 'br-masala',
    'name': 'مركز المسلة',
    'address': 'أعلى محلات باتا',
    'phone': '01000000001',
  },
];
