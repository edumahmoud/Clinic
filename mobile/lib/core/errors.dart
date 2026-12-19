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
    if (error.fieldErrors.isNotEmpty) {
      return error.fieldErrors.values.first.first;
    }
    return error.message;
  }
  return l10n.t('common.somethingWrong');
}
