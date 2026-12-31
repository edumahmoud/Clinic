import 'dart:io';

import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Arabic is one register: the two screens a patient meets first, and the
/// language row that used to offer a second one.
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

void main() {
  setUpAll(_loadFonts);

  testWidgets('golden: the sign-in screen, فصحى', (tester) async {
    final Harness harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const SignInPage()));
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(SignInPage),
      matchesGoldenFile('goldens/register_signin_ar.png'),
    );
  });

  testWidgets('golden: the account language row offers two, not three', (
    tester,
  ) async {
    final Harness harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    await tester.drag(find.byType(Scrollable).first, const Offset(0, -420));
    await tester.pumpAndSettle();

    expect(find.text('العربية (عامية)'), findsNothing);
    await expectLater(
      find.byType(AccountPage),
      matchesGoldenFile('goldens/register_language_row_ar.png'),
    );
  });
}
