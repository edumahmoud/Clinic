import 'dart:io';

import 'package:clinicflow/features/medical_file/ui/patient_file_edit_page.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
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

  testWidgets('golden: the health answers come back after saving and reopening', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await settle(tester);

    await tester.tap(find.text('المعلومات الصحية'));
    await settle(tester);
    await tester.enterText(find.byType(TextField).at(0), 'البنسلين، المكسرات، الأسبرين');
    await settle(tester, steps: 4);
    await tester.tap(find.text('حفظ'));
    await settle(tester);

    // The button again, from the account page, after the save.
    await tester.tap(find.text('المعلومات الصحية'));
    await settle(tester);
    expect(find.byType(PatientFileEditPage), findsOneWidget);

    await expectLater(
      find.byType(PatientFileEditPage),
      matchesGoldenFile('goldens/health_info_saved_ar.png'),
    );
  });
}
