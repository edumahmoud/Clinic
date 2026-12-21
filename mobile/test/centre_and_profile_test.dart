import 'package:clinicflow/core/centre.dart';
import 'package:clinicflow/core/net/api_client.dart';
import 'package:clinicflow/features/profile/ui/profile_edit_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Two defects from the phone, at their roots:
///  - a build pinned to a centre id that a re-seeded platform has replaced asks
///    about a centre that no longer exists, and every screen says «حدث خطأ»;
///  - a profile save sent the unchanged sign-in number, so the API read it as a
///    request to change the number and never answered with the saved record.
void main() {
  group('the centre is confirmed with the platform', () {
    ApiClient apiAnswering(Map<String, dynamic> body, {int status = 200}) {
      return ApiClient(
        baseUrl: 'https://example.test/api/v1',
        client: MockClient(
          (http.Request request) async => http.Response(
            '${_json(body)}',
            status,
            headers: <String, String>{'content-type': 'application/json'},
          ),
        ),
      );
    }

    test('a new id on the platform wins over the one in the build', () async {
      final String id = await resolveCentreId(
        apiAnswering(<String, dynamic>{'provider_id': 'b20590d4-live'}),
        pinned: 'd5eb2c1a-stale',
      );
      expect(id, 'b20590d4-live');
    });

    test('a platform that cannot answer leaves the build alone', () async {
      final String id = await resolveCentreId(
        apiAnswering(<String, dynamic>{'message': 'boom'}, status: 500),
        pinned: 'd5eb2c1a-stale',
      );
      expect(id, 'd5eb2c1a-stale');
    });

    test('a marketplace build stays a marketplace', () async {
      final String id = await resolveCentreId(
        apiAnswering(<String, dynamic>{'provider_id': 'b20590d4-live'}),
        pinned: '',
      );
      expect(id, isEmpty);
    });
  });

  testWidgets('saving the profile does not ask to change the number', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const ProfileEditPage()));
    await tester.pumpAndSettle();

    // The number on screen is the account's own; saving must not send it back
    // as if the patient had typed a new one.
    await tester.enterText(find.byType(TextFormField).first, 'Mahmoud R');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'حفظ'));
    await tester.pumpAndSettle();

    final Map<String, dynamic>? sent = backend.lastProfilePatch;
    expect(sent, isNotNull);
    expect(sent!.containsKey('phone'), isFalse, reason: 'phone went back to the API');
    expect(sent['display_name'], 'Mahmoud R');
  });

  testWidgets('the birth date is edited and sent in the agreed shape', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const ProfileEditPage()));
    await tester.pumpAndSettle();

    // The date is a field of its own: its button opens the calendar, and the
    // calendar's own confirm takes the day it opened on.
    await tester.ensureVisible(find.byType(OutlinedButton).first);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(OutlinedButton).first);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(TextButton).last);
    await tester.pumpAndSettle();

    await tester.tap(find.widgetWithText(FilledButton, 'حفظ'));
    await tester.pumpAndSettle();

    final Map<String, dynamic>? sent = backend.lastProfilePatch;
    expect(sent, isNotNull);
    expect(sent!['birthdate'], isA<String>());
    expect(
      RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch('${sent['birthdate']}'),
      isTrue,
      reason: 'the API takes Y-m-d',
    );
  });
}

String _json(Map<String, dynamic> body) {
  final StringBuffer out = StringBuffer('{');
  bool first = true;
  body.forEach((String key, dynamic value) {
    if (!first) {
      out.write(',');
    }
    first = false;
    out.write('"$key":');
    out.write(value is String ? '"$value"' : 'null');
  });
  out.write('}');
  return out.toString();
}
