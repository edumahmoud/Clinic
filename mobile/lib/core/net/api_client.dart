import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import '../config.dart';
import 'api_exception.dart';

/// Reads the bearer token the client should present, if any.
typedef TokenProvider = Future<String?> Function();

/// The one place HTTP happens.
///
/// It speaks JSON, adds the bearer token, and turns every failure into an
/// [ApiException] so a screen only ever deals with one error type.
class ApiClient {
  ApiClient({
    required this.baseUrl,
    http.Client? client,
    this.tokenProvider,
    this.onUnauthorized,
    this.timeout = AppConfig.requestTimeout,
  }) : _client = client ?? http.Client();

  final String baseUrl;
  final TokenProvider? tokenProvider;

  /// Called when the server rejects the token, so the app can drop the session
  /// once instead of in every screen.
  final Future<void> Function()? onUnauthorized;

  final Duration timeout;
  final http.Client _client;

  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query}) =>
      _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(
    String path, {
    Object? body,
    Map<String, String>? headers,
    Duration? timeout,
  }) => _send('POST', path, body: body, headers: headers, timeout: timeout);

  Future<Map<String, dynamic>> patch(String path, {Object? body}) =>
      _send('PATCH', path, body: body);

  Future<Map<String, dynamic>> put(String path, {Object? body}) =>
      _send('PUT', path, body: body);

  Future<Map<String, dynamic>> delete(String path, {Object? body}) =>
      _send('DELETE', path, body: body);

  /// One file, one field. The photo endpoints take a single image and answer
  /// with its address, so nothing else travels with it.
  Future<Map<String, dynamic>> upload(
    String path, {
    required String field,
    required List<int> bytes,
    required String filename,
    Duration? timeout,
  }) async {
    final uri = Uri.parse('$baseUrl$path');
    final request = http.MultipartRequest('POST', uri)
      ..headers['Accept'] = 'application/json'
      ..files.add(
        http.MultipartFile.fromBytes(field, bytes, filename: filename),
      );

    final token = await tokenProvider?.call();
    if (token != null && token.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $token';
    }

    http.Response response;
    try {
      response = await _readResponse(request, timeout ?? this.timeout);
    } on TimeoutException {
      throw ApiException(
        statusCode: null,
        message: 'The request timed out.',
        isNetwork: true,
        isTimeout: true,
      );
    } catch (_) {
      throw ApiException(
        statusCode: null,
        message: 'The server could not be reached.',
        isNetwork: true,
      );
    }

    return _complete(response);
  }

  /// Sends [request] and reads the whole answer within one [limit].
  ///
  /// The timeout has to cover the body, not only the headers. A serverless
  /// function that answers its headers and then stalls left the screen on its
  /// skeleton for ever: `send()` had returned, so the timeout never fired, and
  /// the body was still being awaited. One deadline for both halves is what
  /// makes a slow answer an error the patient can retry.
  Future<http.Response> _readResponse(
    http.BaseRequest request,
    Duration limit,
  ) async {
    final DateTime deadline = DateTime.now().add(limit);
    final http.StreamedResponse streamed = await _client
        .send(request)
        .timeout(limit);
    final Duration left = deadline.difference(DateTime.now());
    return http.Response.fromStream(
      streamed,
    ).timeout(left.isNegative ? Duration.zero : left);
  }

  void close() => _client.close();

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Object? body,
    Map<String, String>? headers,
    Duration? timeout,
  }) async {
    final uri = Uri.parse(
      '$baseUrl$path',
    ).replace(queryParameters: query == null || query.isEmpty ? null : query);

    final request = http.Request(method, uri)
      ..headers['Accept'] = 'application/json';

    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }

    final token = await tokenProvider?.call();
    if (token != null && token.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $token';
    }
    if (headers != null) {
      request.headers.addAll(headers);
    }

    http.Response response;
    try {
      response = await _readResponse(request, timeout ?? this.timeout);
    } on TimeoutException {
      throw ApiException(
        statusCode: null,
        message: 'The request timed out.',
        isNetwork: true,
        isTimeout: true,
      );
    } catch (_) {
      throw ApiException(
        statusCode: null,
        message: 'The server could not be reached.',
        isNetwork: true,
      );
    }

    return _complete(response);
  }

  /// One answer, one meaning, whether it came from a JSON request or a file.
  Future<Map<String, dynamic>> _complete(http.Response response) async {
    final decoded = _decode(response.body);

    if (response.statusCode == 401) {
      await onUnauthorized?.call();
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded ?? <String, dynamic>{};
    }

    throw ApiException(
      statusCode: response.statusCode,
      message: _message(decoded, response.statusCode),
      fieldErrors: _fieldErrors(decoded),
      reason: decoded?['reason'] is String
          ? decoded!['reason'] as String
          : null,
      retryAfterSeconds: _retryAfter(decoded, response),
    );
  }

  /// How long a 429 asks the app to wait, in seconds: the body's `retry_after`
  /// when the API sends one, else the `Retry-After` header.
  int? _retryAfter(Map<String, dynamic>? decoded, dynamic response) {
    for (final String key in <String>['retry_after', 'retry_after_seconds']) {
      final int? value = int.tryParse('${decoded?[key] ?? ''}');
      if (value != null && value > 0) {
        return value;
      }
    }
    final String? header = response.headers['retry-after'] as String?;
    final int? fromHeader = int.tryParse(header ?? '');
    return fromHeader != null && fromHeader > 0 ? fromHeader : null;
  }

  Map<String, dynamic>? _decode(String body) {
    if (body.trim().isEmpty) {
      return null;
    }
    try {
      final value = jsonDecode(body);
      return value is Map<String, dynamic> ? value : null;
    } on FormatException {
      return null;
    }
  }

  String _message(Map<String, dynamic>? body, int status) {
    final message = body?['message'];
    if (message is String && message.trim().isNotEmpty) {
      return message;
    }
    final reason = body?['reason'];
    if (reason is String && reason.trim().isNotEmpty) {
      return reason;
    }
    return 'HTTP $status';
  }

  Map<String, List<String>> _fieldErrors(Map<String, dynamic>? body) {
    final errors = body?['errors'];
    if (errors is! Map) {
      return const <String, List<String>>{};
    }
    final result = <String, List<String>>{};
    errors.forEach((key, value) {
      if (value is List) {
        result['$key'] = value.map((item) => '$item').toList();
      } else if (value != null) {
        result['$key'] = <String>['$value'];
      }
    });
    return result;
  }
}
