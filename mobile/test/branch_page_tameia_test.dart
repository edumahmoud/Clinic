import 'dart:io';

import 'package:clinicflow/features/marketplace/ui/branch_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'package:clinicflow/core/clock.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The centre's own week as the branches route sends it: every day written,
/// Friday opening at two in the afternoon.
const Map<String, String> _tameiaWeek = <String, String>{
  'sat': '09:00-23:00',
  'sun': '09:00-23:00',
  'mon': '09:00-23:00',
  'tue': '09:00-23:00',
  'wed': '09:00-23:00',
  'thu': '09:00-23:00',
  'fri': '14:00-23:00',
};

const Map<String, List<String>> _fonts = <String, List<String>>{
  'IBMPlexSansArabic': <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ],
  'IBMPlexSans': <String>[
    'assets/fonts/IBMPlexSans-Regular.ttf',
    'assets/fonts/IBMPlexSans-Medium.ttf',
    'assets/fonts/IBMPlexSans-SemiBold.ttf',
    'assets/fonts/IBMPlexSans-Bold.ttf',
  ],
};

Future<void> _loadFonts() async {
  for (final MapEntry<String, List<String>> entry in _fonts.entries) {
    final FontLoader loader = FontLoader(entry.key);
    for (final String path in entry.value) {
      loader.addFont(rootBundle.load(path));
    }
    await loader.load();
  }
  final String? root = Platform.environment['FLUTTER_ROOT'];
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
}

void main() {
  // The week marks the day it is today; the image is photographed at a fixed
  // moment so it does not move at midnight.
  setUp(() {
    appNow = () => DateTime(2027, 3, 1, 9);
  });
  tearDown(() {
    appNow = DateTime.now;
  });

  setUpAll(() async {
    await initializeDateFormatting();
    await _loadFonts();
  });

  testWidgets('golden: the centre\'s own week, as the branches route sends it', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        BranchPage(
          providerName: 'مركز إتقان لطب الأسنان',
          name: 'مركز طامية',
          address: 'أعلى محلات باتا بجوار مسجد النور المحمدي _ طامية , الفيوم',
          phone: '+20221259196',
          week: _tameiaWeek,
          latitude: 29.4743410,
          longitude: 30.9556780,
        ),
      ),
    );
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/56_branch_page_tameia_ar.png'),
    );
  });
}
