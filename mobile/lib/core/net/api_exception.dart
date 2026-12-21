/// Every failure the API can produce, in one shape.
///
/// The app never shows a raw status code: it shows [message] when the server
/// sent one, and a translated sentence when it did not.
class ApiException implements Exception {
  ApiException({
    required this.statusCode,
    required this.message,
    this.fieldErrors = const <String, List<String>>{},
    this.reason,
    this.isNetwork = false,
    this.isTimeout = false,
    this.retryAfterSeconds,
  });

  /// Null when the request never reached the server.
  final int? statusCode;

  /// The server's own sentence, or a short English fallback for logging.
  final String message;

  /// Laravel's 422 `errors` map, field name to messages.
  final Map<String, List<String>> fieldErrors;

  /// The API's machine-readable `reason` when it sends one.
  final String? reason;

  final bool isNetwork;

  /// The request left, and the answer never came back in time. Registration and
  /// code requests make the API send a WhatsApp message first, so they are slow
  /// by nature.
  final bool isTimeout;

  /// On a 429, how long the server wants the app to wait before trying again.
  /// Null when it did not say.
  final int? retryAfterSeconds;

  bool get isTooManyRequests => statusCode == 429;

  bool get isUnauthorized => statusCode == 401;

  bool get isValidation => statusCode == 422;

  bool get isNotFound => statusCode == 404;

  bool get isConflict => statusCode == 409;

  @override
  String toString() => 'ApiException(${statusCode ?? 'network'}): $message';
}
