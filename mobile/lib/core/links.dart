import 'package:flutter/foundation.dart';
import 'package:url_launcher/url_launcher.dart';

/// Set by tests, which have no phone to hand a link to.
@visibleForTesting
Future<bool> Function(String url)? debugLinkOpener;

/// Hands a link to the phone: the browser, the dialler, whichever app owns it.
///
/// The app never fetches a document itself. A clinical attachment arrives as a
/// short-lived signed link, and the phone's own browser knows what to do with
/// it.
Future<bool> openExternal(String url) async {
  final opener = debugLinkOpener;
  if (opener != null) {
    return opener(url);
  }
  final Uri? uri = Uri.tryParse(url);
  if (uri == null || !uri.hasScheme) {
    return false;
  }
  try {
    return await launchUrl(uri, mode: LaunchMode.externalApplication);
  } catch (_) {
    return false;
  }
}
