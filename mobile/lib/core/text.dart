/// What a person wrote, or nothing at all.
///
/// The API's `reason` carries the receptionist's sentence on some bookings and
/// an internal reference on others (`…:rescheduled_to-…`, a bare id). A
/// reference is not something a patient can read, so it is dropped here and the
/// screen hides the line it would have filled.
String? patientNote(String? value) {
  final text = (value ?? '').trim();
  if (text.isEmpty) {
    return null;
  }
  // An id in the middle of the text, whatever else it says.
  if (_uuid.hasMatch(text)) {
    return null;
  }
  // One token with no spaces that carries a colon, an underscore or a long dash
  // run is a key, not a sentence.
  if (!text.contains(' ') && _codeish.hasMatch(text)) {
    return null;
  }
  return text;
}

final RegExp _uuid = RegExp(
  r'[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
);

final RegExp _codeish = RegExp(r'[:._-]{1,}');
