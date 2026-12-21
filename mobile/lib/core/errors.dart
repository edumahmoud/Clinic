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
    // The API's own reason comes first. A 403 that says the phone is not
    // confirmed yet is not "this part is not open to your account": saying so
    // left the patient on a screen whose button still worked, with no way out.
    final String? reason = error.reason;
    if (reason != null) {
      final String? known = _reason(l10n, reason);
      if (known != null) {
        return known;
      }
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
    return l10n.t('errors.unknown');
  }
  return l10n.t('common.somethingWrong');
}

/// Whether a send was refused by the message provider itself — a used-up trial,
/// an empty balance, an account limit — rather than by anything about the
/// patient's number. The patient cannot fix this, so the screen must not tell
/// them to check their number: it says the code could not be sent right now and
/// offers the door that works.
bool isProviderRefusal(String? reason) {
  if (reason == null) {
    return false;
  }
  final String text = reason.toLowerCase();
  for (final String mark in <String>[
    'trial',
    'exhaust',
    'balance',
    'quota',
    'insufficient',
    'credit',
    'limit',
    'payment',
    'provider',
    'sender',
    'rate',
  ]) {
    if (text.contains(mark)) {
      return true;
    }
  }
  return false;
}

/// The sentence for a code that did not go out: the provider's own problem, or
/// the number's.
String codeNotSentSentence(BuildContext context, {String? reason}) {
  final l10n = L10n.of(context);
  // The number is blamed only when the API says the number is the problem.
  // Anything else — a provider refusal, a limit, or no word at all — is «could
  // not send right now», with the door that works.
  return numberIsUnreachable(reason)
      ? l10n.t('auth.whatsappUnreachable')
      : l10n.t('auth.codeNotSentNow');
}

/// Whether the API said the number itself cannot receive the message.
bool numberIsUnreachable(String? reason) {
  if (reason == null) {
    return false;
  }
  final String text = reason.toLowerCase();
  for (final String mark in <String>[
    'number_not_on_whatsapp',
    'not_on_whatsapp',
    'number_invalid',
    'recipient_invalid',
    'invalid_number',
  ]) {
    if (text.contains(mark)) {
      return true;
    }
  }
  return false;
}

/// The API's machine-readable reasons the app has a sentence for.
String? _reason(L10n l10n, String reason) {
  switch (reason) {
    case 'phone_unverified':
    case 'phone_not_verified':
      return l10n.t('errors.phoneUnverified');
    case 'credentials_invalid':
      return l10n.t('auth.credentialsInvalid');
    case 'phone_invalid':
      return l10n.t('auth.phoneInvalid');
    case 'too_many_attempts':
      return l10n.t('common.tooManyTries');
    case 'account_inactive':
      return l10n.t('auth.accountInactive');
    case 'staff_account':
      return l10n.t('auth.staffAccount');
    case 'slot_taken':
    case 'slot_unavailable':
      return l10n.t('errors.slotTaken');
    case 'already_booked':
      return l10n.t('errors.alreadyBooked');
  }
  return null;
}

/// Whether the API refused because the account's phone is not confirmed yet.
///
/// The answer travels as a machine-readable reason on newer deployments and as
/// the server's own sentence on older ones, so both are read. A booking is the
/// only thing this blocks: browsing stays open.
bool isPhoneUnverified(Object error) {
  if (error is! ApiException) {
    return false;
  }
  final String reason = (error.reason ?? '').toLowerCase();
  if (reason.contains('phone_unverified') ||
      reason.contains('phone_not_verified') ||
      reason.contains('unverified_phone')) {
    return true;
  }
  final String text = error.message;
  if (text.contains('تأكد رقم الموبايل') ||
      text.contains('تأكيد رقم الموبايل') ||
      text.contains('تأكد رقم الهاتف') ||
      text.contains('تأكيد رقم الهاتف') ||
      text.contains('رقم الموبايل مش متأكد') ||
      text.contains('الرقم غير مؤكد')) {
    return true;
  }
  final String lower = text.toLowerCase();
  return lower.contains('phone') &&
      (lower.contains('verif') || lower.contains('confirm'));
}
