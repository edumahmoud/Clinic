import 'dart:io';

import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The day a patient picks on the doctor's page is the day the times screen
/// opens on. It used to be honoured only when that day still had a free time:
/// a day whose times were gone fell back to the first free day, and the patient
/// booked a date he never chose.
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

Offering _offering(FakeBackend backend) => Offering.fromJson(
  (backend.catalogue(FakeBackend.previewProviderId)['offerings']
              as List<dynamic>)
          .first
      as Map<String, dynamic>,
);

void main() {
  setUpAll(_loadFonts);

  testWidgets('a day whose times are gone keeps the screen, and says so', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    // 2027-03-11 is the day after the calendar's first free day, and the
    // fixture gives it no free time at all.
    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: _offering(backend),
          providerName: 'مركز إتقان لطب الأسنان',
          serviceName: 'متابعة',
          initialDay: '2027-03-11',
        ),
      ),
    );
    await tester.pumpAndSettle();

    // It stays on the day he picked and says the day has nothing free, instead
    // of sliding to the first free day without a word.
    expect(find.text('لا توجد مواعيد متاحة'), findsOneWidget);
  });

  testWidgets('a day with free times opens on its times', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(
      harness.screen(
        SlotPickerPage(
          offering: _offering(backend),
          providerName: 'مركز إتقان لطب الأسنان',
          serviceName: 'متابعة',
          initialDay: '2027-03-15',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('لا توجد مواعيد متاحة'), findsNothing);
    expect(find.text('اختر الوقت'), findsOneWidget);
  });
}
