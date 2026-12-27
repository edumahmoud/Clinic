import 'dart:io';

import 'package:clinicflow/features/booking/ui/confirm_booking_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Offering _offering(FakeBackend backend) => Offering.fromJson(
  (backend.catalogue(FakeBackend.previewProviderId)['offerings']
              as List<dynamic>)
          .first
      as Map<String, dynamic>,
);

Slot _slot() => Slot.fromJson(<String, dynamic>{
  'id': 'slot-1',
  'starts_at': '2027-03-10T08:00:00Z',
  'ends_at': '2027-03-10T08:30:00Z',
});

/// Two different conflicts, two different sentences. The API names them
/// separately (`already_booked_that_day` and `slot_already_reserved`) and the
/// confirm screen shows each its own.
const String kDayRule = 'لديك بالفعل موعداً في هذا اليوم - اختر موعداً آخر';
const String kSlotTaken = 'حد تاني بيحجز الموعد ده دلوقتي. اختر موعد تاني.';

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

Future<FakeBackend> _open(WidgetTester tester, FakeBackend backend) async {
  final harness = Harness(backend: backend);
  await harness.signIn();
  await harness.locale.setLocale(const Locale('ar'));
  await tester.pumpWidget(
    harness.screen(
      ConfirmBookingPage(
        offering: _offering(backend),
        slot: _slot(),
        providerName: 'مركز إتقان لطب الأسنان',
        serviceName: 'متابعة',
      ),
    ),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.byType(FilledButton).last);
  await tester.pumpAndSettle();
  return backend;
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('a visit already booked that day says the agreed sentence', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await _open(tester, FakeBackend()..refuseBookingSameDay = true);

    expect(find.text(kDayRule), findsOneWidget);
    expect(find.text(kSlotTaken), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/83_booking_day_rule_ar.png'),
    );
  });

  testWidgets('a slot taken by someone else keeps the generic sentence', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await _open(tester, FakeBackend()..refuseBookingSlotTaken = true);

    expect(find.text(kSlotTaken), findsOneWidget);
    expect(find.text(kDayRule), findsNothing);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/84_booking_slot_taken_ar.png'),
    );
  });
}
