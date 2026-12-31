import 'dart:io';

import 'package:clinicflow/features/medical_file/ui/patient_file_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// «السجل الطبي» with nothing in it: a patient who answered the health
/// questions but has not been seen yet is an empty record, not a blank page.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
  // The icon is part of the picture: without the Material font the golden
  // draws a box where the folder should be.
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

  testWidgets('a patient with a health file and no visits reads that there is none', (
    tester,
  ) async {
    // The default fixture: a filled-in health profile, no visits. This is the
    // state that used to draw nothing at all under the title.
    final Harness harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await tester.pumpAndSettle();

    expect(find.text('لا يوجد سجل طبي بعد'), findsOneWidget);
    expect(
      find.text('سيظهر هنا بعد أول زيارة: ملاحظات الطبيب والروشتة والمرفقات.'),
      findsOneWidget,
    );
    // The health file is already answered, so it is not offered again here.
    expect(find.text('المعلومات الصحية'), findsNothing);
  });

  testWidgets('a patient with nothing at all is offered the health file', (
    tester,
  ) async {
    final Harness harness = Harness(
      backend: FakeBackend()..medicalProfile = null,
    );
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await tester.pumpAndSettle();

    expect(find.text('لا يوجد سجل طبي بعد'), findsOneWidget);
    expect(find.text('المعلومات الصحية'), findsOneWidget);
  });

  testWidgets('golden: the empty record', (tester) async {
    final Harness harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(PatientFilePage),
      matchesGoldenFile('goldens/medical_file_empty_ar.png'),
    );
  });
}
