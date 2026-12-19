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

/// Drops the trunk zero as it is typed.
///
/// The field already shows a `+20` in front of it, so a number that keeps its
/// leading zero reads as `+20 01555614624` — which is not the number anybody
/// means. Taking the zero away while typing keeps the field honest, and pasting
/// a full `+20…` number is left alone.
class TrunkZeroFormatter extends TextInputFormatter {
  const TrunkZeroFormatter();

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final text = newValue.text;
    if (!text.startsWith('0')) {
      return newValue;
    }
    final trimmed = text.replaceFirst(RegExp(r'^0+'), '');
    return TextEditingValue(
      text: trimmed,
      selection: TextSelection.collapsed(offset: trimmed.length),
    );
  }
}
