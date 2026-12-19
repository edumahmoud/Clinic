import 'package:flutter/widgets.dart';

import 'i18n/l10n.dart';
import 'net/api_exception.dart';

/// The sentence a screen shows when something fails, in the language on screen.
///
/// The API's own sentences are English, and a raw "The request timed out" is
/// useless to a patient standing in a clinic. Everything the app can say better
/// itself is said here; anything else falls back to what the server wrote.
String describeFailure(BuildContext context, Object error) {
  final l10n = L10n.of(context);

  if (error is ApiException) {
    if (error.isTimeout) {
      return l10n.t('common.slowServer');
    }
    if (error.isNetwork) {
      return l10n.t('common.noConnection');
    }
    if (error.statusCode == 429) {
      return l10n.t('common.tooManyTries');
    }
    // A code the app knows, said in the patient's language. The server's own
    // sentence is English, and it never goes on screen.
    switch (error.statusCode) {
      case 401:
        return l10n.t('errors.unauthorized');
      case 403:
        return l10n.t('errors.forbidden');
      case 404:
        return l10n.t('errors.notFound');
      case 409:
        return l10n.t('errors.conflict');
      case 422:
        return l10n.t('errors.validation');
      case 500:
      case 502:
      case 503:
        return l10n.t('errors.server');
    }
    if (error.reason != null) {
      final String? known = _reason(l10n, error.reason!);
      if (known != null) {
        return known;
      }
    }
    return l10n.t('errors.unknown');
  }
  return l10n.t('common.somethingWrong');
}

/// The API's machine-readable reasons the app has a sentence for.
String? _reason(L10n l10n, String reason) {
  switch (reason) {
    case 'phone_unverified':
    case 'phone_not_verified':
      return l10n.t('errors.phoneUnverified');
    case 'whatsapp_unreachable':
      return l10n.t('auth.whatsappUnreachable');
    case 'slot_taken':
    case 'slot_unavailable':
      return l10n.t('errors.slotTaken');
    case 'already_booked':
      return l10n.t('errors.alreadyBooked');
  }
  return null;
}
