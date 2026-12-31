import 'dart:io';

import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The doctors screen as the app already has it - the search box and the grid
/// of faces - with the branch under the specialty and a branch filter that
/// works with the search rather than instead of it.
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

Future<void> _settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('the branches sit under the search and filter the grid', (
    tester,
  ) async {
    final FakeBackend backend = FakeBackend()..secondBranch = true;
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
    await _settle(tester);

    // The screen is the one the app already has: the search box, the grid, and
    // a branch line on every card.
    expect(find.byKey(const Key('doctors-search')), findsOneWidget);
    expect(find.text('كل الفروع'), findsOneWidget);
    expect(find.text('فرع مدينة نصر'), findsWidgets);
    expect(find.text('مركز المسلة'), findsWidgets);
    expect(find.text('د. هالة منصور'), findsOneWidget);
    expect(find.text('د. عمر فتحي'), findsOneWidget);

    await expectLater(
      find.byType(DoctorsPage),
      matchesGoldenFile('goldens/doctors_branch_filter_ar.png'),
    );

    // One branch: only the doctor who works there stays on the grid.
    await tester.tap(find.text('مركز المسلة').first);
    await _settle(tester);
    expect(find.text('د. عمر فتحي'), findsOneWidget);
    expect(find.text('د. هالة منصور'), findsNothing);

    // The search works inside the branch: a name from the other branch finds
    // nothing here, and the same name finds its doctor once all are back.
    await tester.enterText(find.byKey(const Key('doctors-search')), 'هالة');
    await _settle(tester);
    expect(find.text('د. هالة منصور'), findsNothing);

    await tester.tap(find.text('كل الفروع'));
    await _settle(tester);
    expect(find.text('د. هالة منصور'), findsOneWidget);
    expect(find.text('د. عمر فتحي'), findsNothing);
  });
}
