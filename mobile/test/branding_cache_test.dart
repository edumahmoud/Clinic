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

  testWidgets('a launch with a kept copy paints the mark on the first frame, '
      'with no network at all', (tester) async {
    final PrefsCacheStore cache = await _emptyCache();
    await cache.put('branding.payload', _centre.toJson());

    // The bytes this phone kept for that address: a 1x1 PNG is enough to prove
    // the picture is drawn from the copy rather than from the wire.
    final Uint8List png = base64Decode(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    );
    await cache.put('branding.logo', <String, Object?>{
      // The same address the app builds from the API's path, whatever host the
      // build points at.
      'address': mediaUrl(_centre.logoFor(onColour: true)),
      'base64': base64Encode(png),
    });

    // Nothing on this phone can reach the network: every request fails.
    HttpOverrides.global = _NoNetwork();

    final Branding? kept = await Branding.readCache(cache);
    expect(kept, isNotNull);
    Branding.apply(kept!);

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: Center(child: BrandMark(size: 120, bare: true, onColour: true))),
      ),
    );
    await tester.pump();

    final Finder image = find.byType(Image);
    expect(image, findsOneWidget);
    expect((tester.widget(image) as Image).image, isA<MemoryImage>());
  });
}

/// An HTTP client that refuses every request, so a picture can only come from
/// the bytes the phone kept.
class _NoNetwork extends HttpOverrides {
  @override
  HttpClient createHttpClient(SecurityContext? context) => _RefusingClient();
}

class _RefusingClient implements HttpClient {
  @override
  dynamic noSuchMethod(Invocation invocation) => throw const SocketException('offline');
}
