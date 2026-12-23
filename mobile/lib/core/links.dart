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

/// Hands a place to the phone's own maps app.
///
/// The app does not put a link on the clipboard and hope: it asks the phone for
/// the map it has. `geo:` is the address Android's maps apps answer, and the
/// web map is the fallback for a phone with no map app at all. Nothing here
/// needs a key or an account.
Future<bool> openDirections(double latitude, double longitude, {String? label}) async {
  final String point = '$latitude,$longitude';
  final String named = label == null || label.trim().isEmpty
      ? point
      : '$point(${Uri.encodeComponent(label.trim())})';
  if (await openExternal('geo:$named?q=$point')) {
    return true;
  }
  return openExternal('https://www.google.com/maps/dir/?api=1&destination=$point');
}
