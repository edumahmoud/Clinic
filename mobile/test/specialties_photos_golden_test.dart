import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/media.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';
import 'support/network_images.dart';

/// The five pictures the centre set for its five specialties, as the API serves
/// them, so the render below is the screen he sees and not a stand-in.
List<Map<String, dynamic>> _centreSpecialties() {
  const List<List<String>> rows = <List<String>>[
    <String>['فم وجراحة الأسنان', '0'],
    <String>['تقويم الأسنان', '1'],
    <String>['علاج الجذور', '2'],
    <String>['أسنان الأطفال', '3'],
    <String>['زراعة الأسنان والتركيبات', '4'],
  ];
  return <Map<String, dynamic>>[
    for (final List<String> row in rows)
      <String, dynamic>{
        'id': 'spec-${row[1]}',
        'name': row[0],
        'sort_order': int.parse(row[1]),
        'doctors_count': 1,
        'photo_url': '/api/v1/specialties/spec-${row[1]}/photo',
      },
  ];
}

Map<String, Uint8List> _pictures() {
  final Map<String, Uint8List> map = <String, Uint8List>{};
  for (int i = 0; i < 5; i++) {
    final File file = File('test/goldens/specialty/spec_$i.webp');
    if (file.existsSync()) {
      // The address the app itself builds from the path the API answers, so the
      // map keys are the URLs the screen will ask for.
      map[mediaUrl('/api/v1/specialties/spec-$i/photo')!] =
          file.readAsBytesSync();
    }
  }
  return map;
}

Future<void> settle(WidgetTester tester, {int steps = 14}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (var i = 0; i < 4; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
    final root = Platform.environment['FLUTTER_ROOT'];
    if (root != null) {
      final File file = File(
        '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
      );
      if (file.existsSync()) {
        final FontLoader loader = FontLoader('MaterialIcons');
        loader.addFont(
          Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
        );
        await loader.load();
      }
    }
  });

  testWidgets('golden: the specialties tab wears the centre\'s own pictures', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final Map<String, Uint8List> pictures = _pictures();
    expect(pictures.length, 5);
    HttpOverrides.global = ImageHttpOverrides(
      pictures.values.first,
      byUrl: pictures,
    );

    final FakeBackend backend = FakeBackend()
      ..specialtyRows = _centreSpecialties();
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(providerId: FakeBackend.departmentProviderId),
      ),
    );
    await settle(tester);

    await expectLater(
      find.byType(DepartmentsPage),
      matchesGoldenFile('goldens/specialties_photos_ar.png'),
    );
  });
}
