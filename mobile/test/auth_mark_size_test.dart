import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/features/auth/ui/sign_in_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The centre's mark on the way in, photographed on the screen a patient sees.
///
/// Login, registration and the code screen all draw the same coral band with the
/// same mark. This is the whole sign-in page - heading, fields, button - at a
/// narrow phone and a wide one, so the band is judged in the page it belongs to
/// rather than on its own.
///
/// The centre in the fixture has both pictures the platform keeps: the logo it
/// uploaded, which carries its own white background, and the cut-out the
/// platform made from it. The band draws the cut-out, so the mark sits on the
/// coral with no white square behind it.
Future<void> _loadFonts() async {
  const Map<String, List<String>> families = <String, List<String>>{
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

  for (final MapEntry<String, List<String>> family in families.entries) {
    final FontLoader loader = FontLoader(family.key);
    for (final String path in family.value) {
      loader.addFont(rootBundle.load(path));
    }
    await loader.load();
  }

  // flutter_test ships no icon font, so every icon would photograph as a box.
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

Future<void> _settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  // A picture decodes off the frame, so a golden taken too early catches an
  // empty box where the logo should be.
  await tester.runAsync(() async {
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      await precacheImage(image.image, element);
    }
  });
  for (var i = 0; i < 3; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// Serves a different picture per address, so the logo the centre uploaded and
/// the cut-out the platform made of it are not the same bytes.
class _BrandImages extends HttpOverrides {
  _BrandImages(this.byPath);

  final Map<String, Uint8List> byPath;

  @override
  HttpClient createHttpClient(SecurityContext? context) =>
      _BrandClient(byPath);
}

class _BrandClient implements HttpClient {
  _BrandClient(this.byPath);

  final Map<String, Uint8List> byPath;

  @override
  bool autoUncompress = true;

  Uint8List _bytesFor(Uri uri) {
    for (final MapEntry<String, Uint8List> entry in byPath.entries) {
      if (uri.path.contains(entry.key)) {
        return entry.value;
      }
    }
    return byPath.values.first;
  }

  @override
  Future<HttpClientRequest> getUrl(Uri url) async =>
      _BrandRequest(url, _bytesFor(url));

  @override
  Future<HttpClientRequest> openUrl(String method, Uri url) async =>
      _BrandRequest(url, _bytesFor(url));

  @override
  void close({bool force = false}) {}

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _BrandRequest implements HttpClientRequest {
  _BrandRequest(this.uri, this.bytes);

  @override
  final Uri uri;

  final Uint8List bytes;

  @override
  final HttpHeaders headers = _BrandHeaders();

  @override
  Future<HttpClientResponse> close() async => _BrandResponse(bytes);

  @override
  Future<HttpClientResponse> get done async => _BrandResponse(bytes);

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _BrandResponse extends Stream<List<int>> implements HttpClientResponse {
  _BrandResponse(this.bytes);

  final Uint8List bytes;

  @override
  int get statusCode => HttpStatus.ok;

  @override
  int get contentLength => bytes.length;

  @override
  HttpClientResponseCompressionState get compressionState =>
      HttpClientResponseCompressionState.notCompressed;

  @override
  StreamSubscription<List<int>> listen(
    void Function(List<int> event)? onData, {
    Function? onError,
    void Function()? onDone,
    bool? cancelOnError,
  }) {
    return Stream<List<int>>.value(bytes).listen(
      onData,
      onError: onError,
      onDone: onDone,
      cancelOnError: cancelOnError,
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _BrandHeaders implements HttpHeaders {
  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await _loadFonts();
  });

  tearDown(() => Branding.current = const Branding());

  for (final List<Object> screen in <List<Object>>[
    <Object>['320', const Size(320, 640)],
    <Object>['430', const Size(430, 932)],
  ]) {
    final String width = screen[0] as String;
    final Size size = screen[1] as Size;

    testWidgets('golden: the way in, $width wide', (WidgetTester tester) async {
      final Uint8List logo = (await rootBundle.load(
        'assets/branding/itqan_icon.png',
      ))
          .buffer
          .asUint8List();
      final Uint8List cutout = (await rootBundle.load(
        'assets/branding/itqan_logo.png',
      ))
          .buffer
          .asUint8List();

      HttpOverrides.global = _BrandImages(<String, Uint8List>{
        'logo-cutout': cutout,
        'logo': logo,
      });
      addTearDown(() => HttpOverrides.global = null);
      imageCache.clear();
      imageCache.clearLiveImages();

      // What the platform answers for a centre that uploaded a logo: the picture
      // itself, and the cut-out made from it.
      Branding.current = const Branding(
        providerId: 'd5eb2c1a-3d0f-4217-81fd-cd028ebe1760',
        name: 'مركز إتقان لطب الأسنان',
        logoUrl: 'https://clinic.example/api/v1/providers/p-1/logo?v=aaa',
        logoTransparentUrl:
            'https://clinic.example/api/v1/providers/p-1/logo-cutout?v=aaa',
      );

      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      final Harness harness = Harness(backend: FakeBackend());
      await harness.locale.setLocale(const Locale('ar'));
      await tester.pumpWidget(harness.screen(const SignInPage()));
      await _settle(tester);

      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('goldens/auth_mark_$width.png'),
      );
    });
  }
}
