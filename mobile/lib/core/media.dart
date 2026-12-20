import 'config.dart';

/// A picture's address, whether the API sent it whole or as a path.
///
/// The live API answers with a relative path (`doctors/photo-1.jpg`) and the
/// stored seed data with a full URL, so one place turns either into something
/// the phone can load. The path hangs off the host, not off `/api/v1`.
String? mediaUrl(String? value) {
  final raw = (value ?? '').trim();
  if (raw.isEmpty) {
    return null;
  }
  if (raw.startsWith('http://') || raw.startsWith('https://')) {
    return raw;
  }
  final base = AppConfig.apiBaseUrl;
  final root = base.endsWith('/api/v1')
      ? base.substring(0, base.length - '/api/v1'.length)
      : base;
  return raw.startsWith('/') ? '$root$raw' : '$root/$raw';
}
