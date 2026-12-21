import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/features/booking/ui/day_cards.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Seven days: two full rows and one alone. The last row must start at the same
/// edge as the rows above it, not sit in the middle.
/// The app's own fonts, so the golden reads like the app and not like boxes.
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

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: seven day cards, the last row at the edge', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();

    final Map<String, List<Slot>> grouped = <String, List<Slot>>{};
    for (int day = 10; day < 17; day++) {
      final String stamp = day.toString().padLeft(2, '0');
      grouped['2027-03-$stamp'] = <Slot>[
        Slot.fromJson(<String, dynamic>{
          'id': 'slot-$day',
          'starts_at': '2027-03-${stamp}T08:00:00Z',
          'ends_at': '2027-03-${stamp}T08:30:00Z',
        }),
      ];
    }

    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          body: Padding(
            padding: const EdgeInsets.all(16),
            child: DayCards(
              days: grouped.keys.toList(),
              grouped: grouped,
              selectedDay: null,
              today: DateTime(2027, 3, 1),
              locale: 'ar',
              l10n: L10n(const Locale('ar')),
              cardHeight: DayCards.defaultCardHeight,
              onPick: (_) {},
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/52_day_cards_seven_ar.png'),
    );
  });
}
