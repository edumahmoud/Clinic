import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

/// Serves one image for every network request, so a golden can photograph a
/// screen that shows a doctor's photo.
///
/// flutter_test answers every HTTP request with 400, which turns every photo
/// into the initials fallback. This overrides the client instead: whatever URL
/// is asked for, the bytes below come back as a 200 image.
class ImageHttpOverrides extends HttpOverrides {
  ImageHttpOverrides(this.bytes, {this.byUrl});

  final Uint8List bytes;

  /// One picture per address, for a screen that draws several: a map from the
  /// full URL to the bytes that URL answers with. A URL missing from it falls
  /// back to [bytes].
  final Map<String, Uint8List>? byUrl;

  @override
  HttpClient createHttpClient(SecurityContext? context) =>
      _ImageClient(bytes, byUrl);
}

class _ImageClient implements HttpClient {
  _ImageClient(this.bytes, this.byUrl);

  final Uint8List bytes;
  final Map<String, Uint8List>? byUrl;

  Uint8List _bytesFor(Uri url) => byUrl?[url.toString()] ?? bytes;

  @override
  bool autoUncompress = true;

  @override
  Future<HttpClientRequest> getUrl(Uri url) async =>
      _ImageRequest(url, _bytesFor(url));

  @override
  Future<HttpClientRequest> openUrl(String method, Uri url) async =>
      _ImageRequest(url, _bytesFor(url));

  @override
  void close({bool force = false}) {}

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _ImageRequest implements HttpClientRequest {
  _ImageRequest(this.uri, this.bytes);

  @override
  final Uri uri;

  final Uint8List bytes;

  @override
  final HttpHeaders headers = _ImageHeaders();

  @override
  Future<HttpClientResponse> close() async => _ImageResponse(bytes);

  @override
  Future<HttpClientResponse> get done async => _ImageResponse(bytes);

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

class _ImageResponse extends Stream<List<int>> implements HttpClientResponse {
  _ImageResponse(this.bytes);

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

class _ImageHeaders implements HttpHeaders {
  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}
