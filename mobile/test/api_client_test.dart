import 'dart:async';
import 'dart:convert';

import 'package:clinicflow/core/net/api_client.dart';
import 'package:clinicflow/core/net/api_exception.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  test('presents the bearer token and asks for JSON', () async {
    late http.Request seen;
    final client = MockClient((http.Request request) async {
      seen = request;
      return http.Response(jsonEncode(<String, dynamic>{'ok': true}), 200);
    });

    final api = ApiClient(
      baseUrl: 'https://api.test/api/v1',
      client: client,
      tokenProvider: () async => 'token-123',
    );

    final body = await api.get('/auth/me');

    expect(body['ok'], isTrue);
    expect(seen.headers['Authorization'], 'Bearer token-123');
    expect(seen.headers['Accept'], 'application/json');
    expect(seen.url.toString(), 'https://api.test/api/v1/auth/me');
  });

  test('sends a JSON body and the idempotency header', () async {
    late http.Request seen;
    final client = MockClient((http.Request request) async {
      seen = request;
      return http.Response('{}', 201);
    });
    final api = ApiClient(baseUrl: 'https://api.test/api/v1', client: client);

    await api.post(
      '/appointments',
      body: <String, String>{'slot_id': 's1', 'patient_id': 'p1'},
      headers: <String, String>{'Idempotency-Key': 'key-1'},
    );

    expect(jsonDecode(seen.body), <String, dynamic>{
      'slot_id': 's1',
      'patient_id': 'p1',
    });
    expect(seen.headers['Idempotency-Key'], 'key-1');
    expect(seen.headers['Content-Type'], contains('application/json'));
  });

  test('turns a 422 into field errors', () async {
    final client = MockClient((http.Request request) async {
      return http.Response(
        jsonEncode(<String, dynamic>{
          'message': 'The given data was invalid.',
          'errors': <String, dynamic>{
            'email': <String>['The provided credentials are incorrect.'],
          },
        }),
        422,
      );
    });
    final api = ApiClient(baseUrl: 'https://api.test/api/v1', client: client);

    await expectLater(
      api.post('/auth/token', body: <String, String>{}),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.isValidation, 'isValidation', isTrue)
            .having(
              (ApiException e) => e.fieldErrors['email']!.first,
              'field error',
              'The provided credentials are incorrect.',
            ),
      ),
    );
  });

  test('reports an unauthorized answer and tells the session', () async {
    var expired = 0;
    final client = MockClient((http.Request request) async {
      return http.Response(
        jsonEncode(<String, dynamic>{'message': 'Unauthenticated.'}),
        401,
      );
    });
    final api = ApiClient(
      baseUrl: 'https://api.test/api/v1',
      client: client,
      onUnauthorized: () async => expired += 1,
    );

    await expectLater(
      api.get('/auth/me'),
      throwsA(
        isA<ApiException>().having(
          (ApiException e) => e.isUnauthorized,
          'isUnauthorized',
          isTrue,
        ),
      ),
    );
    expect(expired, 1);
  });

  test('a dead socket is a network failure, not a server error', () async {
    final client = MockClient((http.Request request) async {
      throw http.ClientException('no route to host');
    });
    final api = ApiClient(baseUrl: 'https://api.test/api/v1', client: client);

    await expectLater(
      api.get('/marketplace/providers'),
      throwsA(
        isA<ApiException>().having(
          (ApiException e) => e.isNetwork,
          'isNetwork',
          isTrue,
        ),
      ),
    );
  });

  test('a body that never finishes still times out', () async {
    // Headers arrive, the body stalls: the shape that left the specialities
    // tab on its skeletons for ever, because the timeout only covered the
    // headers and `send()` had already returned.
    final api = ApiClient(
      baseUrl: 'https://api.test/api/v1',
      client: _StalledBodyClient(),
      timeout: const Duration(milliseconds: 150),
    );

    await expectLater(
      api.get('/marketplace/providers/p1/specialties'),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.isTimeout, 'isTimeout', isTrue)
            .having((ApiException e) => e.isNetwork, 'isNetwork', isTrue),
      ),
    );
  });
}

/// Answers headers at once and then never sends a byte of body.
class _StalledBodyClient extends http.BaseClient {
  final StreamController<List<int>> _body = StreamController<List<int>>();

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async =>
      http.StreamedResponse(_body.stream, 200);
}
