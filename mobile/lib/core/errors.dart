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
    // The API's own reason comes first. A 403 that says the phone is not
    // confirmed yet is not "this part is not open to your account": saying so
    // left the patient on a screen whose button still worked, with no way out.
    // It comes before the status too: a 429 that names the limit - a code just
    // sent, a number already registered - says which limit, and «too many
    // tries» would throw that away.
    final String? known = reasonSentence(context, error.reason);
    if (known != null) {
      return known;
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
    return l10n.t('errors.unknown');
  }
  return l10n.t('common.somethingWrong');
}

/// The sentence for one of the API's own reasons, or null when the app does not
/// know that reason.
///
/// A screen that can say something better than the generic sentence for the
/// status asks this first: a code screen knows a 422 with a reason it does not
/// know is a wrong code, while a 422 that says the number is taken is not.
String? reasonSentence(BuildContext context, String? reason) =>
    reason == null ? null : _reason(L10n.of(context), reason);

/// The sentence for a code the API refused at the code door.
///
/// The reason the API sent is said as it is - an expired code, a number that
/// was registered while the code was in flight, attempts used up. Only a 422
/// that carries no reason the app knows is read as the one thing this screen is
/// about: a code that is not right.
String describeCodeRefusal(BuildContext context, Object error) {
  if (error is ApiException) {
    final String? known = reasonSentence(context, error.reason);
    if (known != null) {
      return known;
    }
    if (error.isValidation) {
      return L10n.of(context).t('auth.codeInvalid');
    }
  }
  return describeFailure(context, error);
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
  final String? known = reason == null ? null : _reason(l10n, reason);
  // A reason the app knows is said as it is. A reason it does not know is «could
  // not send right now» with the door that works — never a verdict on a number
  // the API did not mention.
  return known ?? l10n.t('auth.codeNotSentNow');
}

/// Whether the API said the number itself cannot receive the message.
bool numberIsUnreachable(String? reason) {
  if (reason == null) {
    return false;
  }
  final String text = reason.toLowerCase();
  for (final String mark in <String>[
    'provider_number_unreachable',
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

/// The API's own reasons, in the patient's language.
///
/// The API's set is closed on purpose (`CodeRefusal`): a `code_*` reason is a
/// limit the platform keeps, a `provider_*` reason is the message provider's,
/// and `delivery_unknown` is the API admitting it could not read the answer.
/// The app translates each one as it is — it never invents a cause, and it never
/// blames the number for something the provider did.
String? _reason(L10n l10n, String reason) {
  switch (reason) {
    case 'phone_unverified':
    case 'phone_not_verified':
      return l10n.t('errors.phoneUnverified');
    case 'phone_invalid':
      return l10n.t('auth.phoneInvalid');
    // The number is somebody's already. The sentence says whose door to use
    // next, because the patient is on the wrong screen for this number.
    case 'phone_taken':
      return l10n.t('errors.phoneTaken');
    case 'phone_not_registered':
      return l10n.t('errors.phoneNotRegistered');
    case 'name_required':
      return l10n.t('auth.nameRule');
    case 'code_invalid':
      return l10n.t('auth.codeInvalid');
    // The intent behind a registration is gone: the code outlived its row, or
    // the row was spent. Registering again is the way forward, not another code.
    case 'registration_not_found':
      return l10n.t('auth.registrationExpired');
    case 'registration_limit_reached':
      return l10n.t('auth.registrationLimit');
    case 'registration_failed':
      return l10n.t('auth.registrationFailed');
    case 'credentials_invalid':
      return l10n.t('auth.credentialsInvalid');
    case 'account_inactive':
      return l10n.t('auth.accountInactive');
    case 'staff_account':
      return l10n.t('auth.staffAccount');
    case 'too_many_attempts':
      return l10n.t('common.tooManyTries');

    // Ours: a limit this platform keeps, said plainly with what to do.
    case 'code_recently_sent':
      return l10n.t('auth.codeRecentlySent');
    case 'code_limit_reached':
      return l10n.t('auth.codeLimitReached');
    case 'code_attempts_exhausted':
      return l10n.t('auth.codeAttemptsExhausted');
    case 'code_expired':
      return l10n.t('auth.codeExpired');

    // The provider's, and never the patient's number: the code could not be
    // sent right now, and the password door is the way in.
    case 'channel_disabled':
      return l10n.t('auth.channelDisabled');
    case 'provider_credit_exhausted':
    case 'provider_rate_limited':
    case 'provider_unavailable':
    case 'provider_refused':
    case 'code_not_sent':
      return l10n.t('auth.codeNotSentNow');
    case 'delivery_unknown':
      return l10n.t('auth.codeDeliveryUnknown');

    // The one case that is about the number, because the provider said so.
    case 'provider_number_unreachable':
    case 'whatsapp_unreachable':
      return l10n.t('auth.whatsappUnreachable');

    case 'slot_taken':
    case 'slot_unavailable':
      return l10n.t('errors.slotTaken');
    // The API's own name for the day rule: one visit a day, and this patient
    // already has one. It is not the slot being taken by somebody else, and
    // saying "that was already taken" sends them to another slot on the same
    // day to be refused again.
    case 'already_booked_that_day':
    case 'already_booked':
      return l10n.t('errors.alreadyBooked');
    // The race the other way: the slot went to another patient between the
    // patient picking it and confirming. That one keeps the generic sentence.
    case 'slot_already_reserved':
      // Someone else is holding this time at this moment. That is not the same
      // as a visit that already exists, and it must not read as one.
      return l10n.t('errors.slotReserved');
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
