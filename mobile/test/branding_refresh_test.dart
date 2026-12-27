import 'dart:io';
import 'dart:typed_data';

import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/net/api_client.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/auth/ui/brand_mark.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'support/network_images.dart';

/// Who the app is for, read again when it comes back to the foreground.
///
/// The first read happens before the first frame and can fail; a single failure used to
/// leave the app on its fallback for the whole session. These tests hold the three
/// promises that came out of that: the branding is re-read when the phone comes back (at
/// most once a minute), a failed read paints a palette that is deliberately not any
/// centre's colour, and a build names the centre it belongs to when it asks.
void main() {
  tearDown(() {
    Branding.current = const Branding();
    Branding.revision.value = 0;
    AppConfig.adoptBrandName('');
    AppColors.applyBrand(null);
    AppConfig.overrideCenter(id: null, icon: null);
  });

  ApiClient client(MockClientHandler handler) =>
      ApiClient(baseUrl: 'https://api.example.test/api/v1', client: MockClient(handler));

  http.Response branding(String colour, {String id = 'p-1'}) => http.Response(
        '{"provider_id":"$id","display_name":"مركز إتقان","color":"$colour","logo_url":null}',
        200,
        headers: <String, String>{'content-type': 'application/json; charset=utf-8'},
      );

  test('the branding is read again when the app comes back, once a minute', () async {
    int calls = 0;
    final api = client((http.Request request) async {
      calls++;

      return branding('#ce5840');
    });

    expect(await Branding.refresh(api, force: true), isTrue);
    expect(calls, 1);
    expect(Branding.current.name, 'مركز إتقان');
    expect(AppColors.primary, const Color(0xFFCE5840));

    // A phone that comes back twice in a minute asks the platform once.
    expect(await Branding.refresh(api), isFalse);
    expect(calls, 1);

    // A minute later, or when asked outright, it asks again.
    expect(await Branding.refresh(api, minGap: Duration.zero), isTrue);
    expect(calls, 2);
  });

  test('a read that fails leaves the palette alone and reports the failure', () async {
    final api = client((http.Request request) async =>
        http.Response('{"reason":"provider_not_found"}', 404));

    expect(await Branding.refresh(api, force: true), isFalse);
    expect(Branding.isKnown, isFalse);
  });

  test('the logo on a coloured surface is the cut-out, and the ordinary one elsewhere', () {
    const Branding withCutOut = Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
      logoTransparentUrl: '/api/v1/providers/p-1/logo?v=bbb',
    );

    expect(withCutOut.logoFor(onColour: true), '/api/v1/providers/p-1/logo?v=bbb');
    expect(withCutOut.logoFor(), '/api/v1/providers/p-1/logo?v=aaa');

    // A centre whose logo has no cut-out yet keeps the ordinary one everywhere:
    // a coloured surface must not go blank waiting for a field that is not there.
    const Branding withoutCutOut = Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
    );

    expect(withoutCutOut.logoFor(onColour: true), '/api/v1/providers/p-1/logo?v=aaa');
    expect(withoutCutOut.logoFor(), '/api/v1/providers/p-1/logo?v=aaa');
  });

  test('the transparent cut-out is read from the answer', () {
    final Branding branding = Branding.fromJson(<String, dynamic>{
      'provider_id': 'p-1',
      'display_name': 'مركز إتقان',
      'color': '#ce5840',
      'logo_url': '/api/v1/providers/p-1/logo?v=aaa',
      'logo_transparent_url': '/api/v1/providers/p-1/logo?v=bbb',
    });

    expect(branding.logoTransparentUrl, '/api/v1/providers/p-1/logo?v=bbb');
    expect(branding.logoFor(onColour: true), '/api/v1/providers/p-1/logo?v=bbb');
  });

  test('the app that could not read its centre paints a palette that is not a centre colour', () {
    AppColors.useUnbrandedPalette();

    // The app's own coral and the centre's coral are both plausible; a failure has to
    // look like a failure rather than like a colour somebody chose.
    expect(AppColors.primary, AppColors.unbrandedPrimary);
    expect(AppColors.unbrandedPrimary, isNot(const Color(0xFFC9452F)));
    expect(AppColors.unbrandedPrimary, isNot(const Color(0xFFCE5840)));
  });

  test('a build names the centre it belongs to when it asks', () async {
    AppConfig.overrideCenter(id: 'p-9', icon: null);

    Uri? asked;
    final api = client((http.Request request) async {
      asked = request.url;

      return branding('#ce5840', id: 'p-9');
    });

    await Branding.refresh(api, force: true);

    expect(asked, isNotNull);
    expect(asked!.queryParameters['provider'], 'p-9');
  });

  test('a build that names no centre asks without one', () async {
    Uri? asked;
    final api = client((http.Request request) async {
      asked = request.url;

      return branding('#ce5840');
    });

    await Branding.refresh(api, force: true);

    expect(asked!.queryParameters.containsKey('provider'), isFalse);
  });

  testWidgets('the centre logo is drawn at its own proportions, never cropped', (
    WidgetTester tester,
  ) async {
    // One real picture for every URL, so the mark draws its logo instead of its
    // initials fallback.
    final Uint8List face = File('test/fixtures/doctor_photo.jpg').readAsBytesSync();
    HttpOverrides.global = ImageHttpOverrides(face);
    addTearDown(() => HttpOverrides.global = null);

    Branding.current = const Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo',
    );

    await tester.pumpWidget(
      const MaterialApp(
        home: Center(child: BrandMark(size: 96)),
      ),
    );

    final Image image = tester.widget<Image>(find.byType(Image));

    expect(image.fit, BoxFit.contain);
  });
}
