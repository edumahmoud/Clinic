import 'package:flutter/services.dart';

/// One way to write a mobile number, and the only one the API accepts.
///
/// Patients type their number the way they say it — `01000000201`, sometimes with
/// a `+20` already in front of it, sometimes with spaces or dashes — and the
/// server normalises all of it. The app does the same before it sends, so what
/// goes on the wire is one shape and the screen can show exactly what was sent:
/// `+201000000201`.
///
/// This mirrors `PatientLogin::normalize` in the API: strip everything that is
/// not a digit, drop an international `00`, and treat a leading `20` or `0` as
/// Egypt. Anything that is not a plausible number comes back null, so the field
/// can say so before a request is made.
String? toE164(String raw) {
  var digits = raw.replaceAll(RegExp(r'\D'), '');

  if (digits.startsWith('00')) {
    digits = digits.substring(2);
  }
  if (digits.isEmpty) {
    return null;
  }
  if (digits.startsWith('20')) {
    return _checked('+$digits');
  }
  if (digits.startsWith('0')) {
    return _checked('+20${digits.substring(1)}');
  }
  return _checked('+20$digits');
}

String? _checked(String candidate) {
  final match = RegExp(r'^\+[1-9][0-9]{7,14}$').hasMatch(candidate);
  return match ? candidate : null;
}

/// True when [raw] normalises to something the API will take.
bool isPhoneNumber(String raw) => toE164(raw) != null;

/// The example a phone field shows: Latin digits, wrapped in left-to-right
/// isolates so neither the page's direction nor the bidi algorithm can turn it
/// around.
const String kPhoneHint =
    '\u2066'
    '0100 201 2723'
    '\u2069';

/// The number as it is typed, untouched.
///
/// Earlier versions regrouped the digits while typing and put the caret at the
/// end; in a right-to-left screen that reordered them, and a patient's code went
/// to the wrong number. The field now keeps exactly what was typed: digits only,
/// at most eleven of them.
class PhoneDigitsFormatter extends TextInputFormatter {
  const PhoneDigitsFormatter();

  static const int _maxDigits = 11;

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    var text = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (text.length > _maxDigits) {
      text = text.substring(0, _maxDigits);
    }
    if (text == newValue.text) {
      return newValue;
    }
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}

/// An Egyptian mobile as people write it: eleven digits with a leading zero, or
/// ten without it. Anything else is worth asking about before a code is sent.
bool isEgyptianMobile(String raw) {
  final digits = raw.replaceAll(RegExp(r'\D'), '');
  final local = digits.startsWith('20') ? '0${digits.substring(2)}' : digits;
  return RegExp(r'^01[0-9]{9}$').hasMatch(local) ||
      RegExp(r'^1[0-9]{9}$').hasMatch(local);
}

/// What to say about a number the app will not send: empty when it is fine.
String? phoneProblem(String raw) {
  final digits = raw.replaceAll(RegExp(r'\D'), '');
  if (digits.isEmpty) {
    return 'empty';
  }
  return isEgyptianMobile(raw) ? null : 'shape';
}
