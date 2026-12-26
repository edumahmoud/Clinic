import 'dart:convert';
import 'dart:io';

import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:clinicflow/features/marketplace/ui/branch_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'package:clinicflow/core/clock.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The offering the live API returned on 2026-12-20, read from the capture so
/// the page is drawn from the centre's own data and not from a fixture written
/// by hand.
Map<String, dynamic> _liveOffering() {
  final Map<String, dynamic> file =
      jsonDecode(File('test/fixtures/live_api_evidence_2026-12-20-6ac612b2.json')
              .readAsStringSync())
          as Map<String, dynamic>;
  final Map<String, dynamic> endpoints =
      file['endpoints'] as Map<String, dynamic>;
  for (final MapEntry<String, dynamic> entry in endpoints.entries) {
    if (!entry.key.endsWith('/offerings')) {
      continue;
    }
    final Map<String, dynamic> body =
        (entry.value as Map<String, dynamic>)['body'] as Map<String, dynamic>;
    return (body['offerings'] as List<dynamic>).first as Map<String, dynamic>;
  }
  throw StateError('no offerings in the capture');
}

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

/// The app's own fonts: without them every Arabic word photographs as a box.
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
        Future<ByteData>.value(
          ByteData.view(file.readAsBytesSync().buffer),
        ),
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

  test('the live offering carries its branch and its doctor', () {
    final Offering offering = Offering.fromJson(_liveOffering());
    expect(offering.branchName, 'فرع الزمالك');
    expect(offering.branchAddress, '٥ شارع البرازيل، القاهرة');
    expect(offering.branchPhone, '+20227350011');
    expect(offering.branchHours?['mon'], '09:00 - 17:00');
    expect(offering.doctorName, 'د. يوسف فتحي');
    expect(offering.doctorPhotoUrl, startsWith('https://'));
    expect(offering.category, 'علاج جذور');
    expect(offering.priceMinor, 180000);
  });

  testWidgets('golden: the branch page from the live offering', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final Offering offering = Offering.fromJson(_liveOffering());
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        BranchPage(
          providerName: 'مركز إتقان لطب الأسنان',
          name: offering.branchName ?? '',
          address: offering.branchAddress,
          phone: offering.branchPhone,
          hours: offering.branchOpeningHours,
          week: offering.branchHours,
        ),
      ),
    );
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/50_branch_page_live_ar.png'),
    );
  });
}
