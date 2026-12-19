import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

/// flutter_test draws every letter as a square of the font size unless the app
/// fonts are loaded, which makes any width measured in a test wrong. Load what
/// the app ships, plus the Material icon font the framework keeps in the SDK.
Future<void> loadTestFonts() async {
  const Map<String, List<String>> fonts = <String, List<String>>{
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
  for (final MapEntry<String, List<String>> entry in fonts.entries) {
    final FontLoader loader = FontLoader(entry.key);
    for (final String path in entry.value) {
      loader.addFont(rootBundle.load(path));
    }
    await loader.load();
  }

  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root == null) {
    return;
  }
  final File icons = File(
    '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
  );
  if (!icons.existsSync()) {
    return;
  }
  final FontLoader loader = FontLoader('MaterialIcons');
  loader.addFont(
    Future<ByteData>.value(ByteData.view(icons.readAsBytesSync().buffer)),
  );
  await loader.load();
}
