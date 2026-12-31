import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:clinicflow/features/marketplace/ui/branch_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The branch's week as a patient reads it: start first, end second.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
}

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: the branch week, 09:00 to 23:00', (tester) async {
    final Harness harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    tester.view.physicalSize = const Size(390, 640);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      harness.screen(
        BranchPage(
          providerName: 'مركز إتقان لطب الأسنان',
          name: 'فرع مدينة نصر',
          address: '٤٥ شارع عباس العقاد',
          phone: '01000000000',
          days: <String, BranchDay>{
            'sat': const BranchDay(closed: false, windows: <String>['09:00 – 23:00']),
            'sun': const BranchDay(closed: false, windows: <String>['09:00 – 17:00']),
            'mon': const BranchDay(closed: true, windows: <String>[]),
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    // The window is a pair of isolated clock runs, and the pair must follow the
    // screen's direction. A forced left-to-right cell put the closing hour where
    // an Arabic reader starts, so a Saturday kept 09:00 to 23:00 read
    // «١١:٠٠ م – ٩:٠٠ ص». The nearest direction above the hours is the app's own.
    final Finder hours = find.textContaining('١١:٠٠ م');
    final Directionality direction = tester.widget<Directionality>(
      find.ancestor(of: hours, matching: find.byType(Directionality)).first,
    );
    expect(direction.textDirection, TextDirection.rtl);
    // And the string itself still names the opening hour first.
    expect(tester.widget<Text>(hours).data, startsWith('\u2066٩:٠٠ ص'));

    await expectLater(
      find.byType(BranchPage),
      matchesGoldenFile('goldens/branch_hours_sat.png'),
    );
  });
}
