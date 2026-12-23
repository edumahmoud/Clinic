import 'config.dart';
import 'net/api_client.dart';
import 'net/api_exception.dart';

/// Which centre this app is for, decided at launch rather than at build time.
///
/// A single-centre build carries the centre's id in `--dart-define`, and that id
/// is right until the platform's data is rebuilt: a re-seeded database gives the
/// same centre a new id, and every provider-scoped request then answers 404 —
/// which a screen can only show as «حدث خطأ» about a centre that is perfectly
/// well. `GET /branding` is the platform's own answer to "which centre is this",
/// so when it names a different one the app follows it.
///
/// A marketplace build (no id in the build) is left alone: it is meant to show
/// every centre, and pinning it to one would be a different app.
Future<String> resolveCentreId(ApiClient api, {String? pinned}) async {
  final String buildId = (pinned ?? AppConfig.centerProviderId).trim();
  if (buildId.isEmpty) {
    return buildId;
  }
  try {
    final Map<String, dynamic> json = await api.get('/branding');
    final Object? live = json['provider_id'];
    if (live is String && live.trim().isNotEmpty) {
      return live.trim();
    }
  } on ApiException {
    // No answer is not an answer: the build's own id stays.
  }
  return buildId;
}
