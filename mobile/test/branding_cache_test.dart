import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/core/media.dart';
import 'package:clinicflow/core/storage/cache_store.dart';
import 'package:clinicflow/features/auth/ui/brand_mark.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

const Branding _centre = Branding(
  providerId: 'provider-centre',
  name: 'إتقان',
  slogan: 'مركز إتقان لطب الأسنان',
  color: Color(0xFFCE5840),
  logoUrl: '/api/v1/providers/provider-centre/logo?v=1',
  logoTransparentUrl: '/api/v1/providers/provider-centre/logo?variant=transparent&v=2',
);

/// The two addresses the app draws: the ordinary logo (the centre's header and
/// the launch panel) and the cut-out one (the auth band).
String get _plainAddress => mediaUrl(_centre.logoFor())!;
String get _cutoutAddress => mediaUrl(_centre.logoFor(onColour: true))!;

/// A 1x1 PNG, standing in for the centre's picture.
final Uint8List _png = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
);

Future<PrefsCacheStore> _emptyCache() async {
  SharedPreferences.setMockInitialValues(<String, Object>{});
  return PrefsCacheStore(prefs: await SharedPreferences.getInstance());
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('a first launch has nothing kept, and says so', () async {
    final PrefsCacheStore cache = await _emptyCache();
    expect(await Branding.readCache(cache), isNull);
  });

  test('the answer the phone keeps comes back with its name, colour and logo',
      () async {
    final PrefsCacheStore cache = await _emptyCache();
    await cache.put('branding.payload', _centre.toJson());

    final Branding? kept = await Branding.readCache(cache);
    expect(kept, isNotNull);
    expect(kept!.providerId, 'provider-centre');
    expect(kept.name, 'إتقان');
    expect(kept.color, const Color(0xFFCE5840));
    expect(kept.logoFor(onColour: true), _centre.logoTransparentUrl);
  });

  testWidgets('a second launch paints both surfaces from the kept bytes, with '
      'no request for either picture', (tester) async {
    final PrefsCacheStore cache = await _emptyCache();
    await cache.put('branding.payload', _centre.toJson());
    await cache.put('branding.logo', <String, Object?>{
      'pictures': <String, Object?>{
        _plainAddress: base64Encode(_png),
        _cutoutAddress: base64Encode(_png),
      },
    });

    final _CountingNetwork network = _CountingNetwork(_png);
    HttpOverrides.global = network;

    final Branding? kept = await Branding.readCache(cache);
    expect(kept, isNotNull);
    Branding.apply(kept!);
    expect(Branding.logoBytesFor(_plainAddress), isNotNull);
    expect(Branding.logoBytesFor(_cutoutAddress), isNotNull);

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Column(
            children: <Widget>[
              // The centre's header mark.
              BrandMark(size: 96, bare: true),
              // The auth band's mark.
              BrandMark(size: 120, bare: true, onColour: true),
            ],
          ),
        ),
      ),
    );
    await tester.pump();

    final List<Image> images = tester
        .widgetList<Image>(find.byType(Image))
        .toList(growable: false);
    expect(images.length, 2);
    for (final Image image in images) {
      expect(image.image, isA<MemoryImage>());
    }
    // Not one request for either picture: both came off the phone.
    expect(network.requests, 0);
  });

  testWidgets('a logo the centre replaces is fetched once and the old one goes',
      (tester) async {
    final PrefsCacheStore cache = await _emptyCache();
    final _CountingNetwork network = _CountingNetwork(_png);
    HttpOverrides.global = network;

    const Branding before = Branding(
      providerId: 'provider-centre',
      name: 'إتقان',
      logoUrl: '/api/v1/providers/provider-centre/logo?v=1',
      logoTransparentUrl: '/api/v1/providers/provider-centre/logo?variant=transparent&v=2',
    );
    await Branding.keep(cache, before);
    final String oldAddress = mediaUrl(before.logoFor())!;
    expect(Branding.logoBytesFor(oldAddress), isNotNull);

    const Branding after = Branding(
      providerId: 'provider-centre',
      name: 'إتقان',
      logoUrl: '/api/v1/providers/provider-centre/logo?v=9',
      logoTransparentUrl: '/api/v1/providers/provider-centre/logo?variant=transparent&v=10',
    );
    await Branding.keep(cache, after);

    expect(Branding.logoBytesFor(mediaUrl(after.logoFor())), isNotNull);
    expect(Branding.logoBytesFor(mediaUrl(after.logoFor(onColour: true))), isNotNull);
    // The address the centre no longer names is gone from the phone.
    expect(Branding.logoBytesFor(oldAddress), isNull);

    // The kept copy is what the next launch reads.
    final Branding? kept = await Branding.readCache(cache);
    expect(kept!.logoUrl, after.logoUrl);
    expect(Branding.logoBytesFor(mediaUrl(after.logoFor())), isNotNull);
  });
}

/// Serves the same bytes to every request, and counts how many were made.
class _CountingNetwork extends HttpOverrides {
  _CountingNetwork(this.bytes);

  final Uint8List bytes;
  int requests = 0;

  @override
  HttpClient createHttpClient(SecurityContext? context) =>
      _CountingClient(this);
}

class _CountingClient implements HttpClient {
  _CountingClient(this.network);

  final _CountingNetwork network;

  @override
  Future<HttpClientRequest> getUrl(Uri url) async {
    network.requests++;
    return _CountingRequest(url, network.bytes);
  }

  @override
  Future<HttpClientRequest> openUrl(String method, Uri url) => getUrl(url);

  @override
  bool autoUncompress = true;

  @override
  void close({bool force = false}) {}

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _CountingRequest implements HttpClientRequest {
  _CountingRequest(this.uri, this.bytes);

  @override
  final Uri uri;
  final Uint8List bytes;

  @override
  final HttpHeaders headers = _Headers();

  @override
  Future<HttpClientResponse> close() async => _Response(bytes);

  @override
  Future<HttpClientResponse> get done async => _Response(bytes);

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _Response extends Stream<List<int>> implements HttpClientResponse {
  _Response(this.bytes);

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
  }) =>
      Stream<List<int>>.value(bytes).listen(
        onData,
        onError: onError,
        onDone: onDone,
        cancelOnError: cancelOnError,
      );

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _Headers implements HttpHeaders {
  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}
