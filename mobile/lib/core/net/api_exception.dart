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

  bool get isUnauthorized => statusCode == 401;

  bool get isValidation => statusCode == 422;

  bool get isNotFound => statusCode == 404;

  bool get isConflict => statusCode == 409;

  @override
  String toString() => 'ApiException(${statusCode ?? 'network'}): $message';
}
