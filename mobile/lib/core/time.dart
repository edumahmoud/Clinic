/// Instants the API sends, read the way the API means them.
///
/// The API stores and sends times in UTC, but it writes them without a zone:
/// `2026-12-27 08:00:00`. Dart reads a string like that as the phone's own wall
/// clock, so 08:00 UTC reached a patient in Cairo as 08:00 instead of 10:00 —
/// every slot, every appointment, two hours early. A timestamp that does not
/// say which zone it is in is UTC, and is read as UTC here, once, for every
/// screen that shows a time.
library;

final RegExp _zoneSuffix = RegExp(r'(Z|z|[+-]\d{2}:?\d{2})$');

/// The instant [raw] names, in the phone's own zone for display.
///
/// A string that carries a zone (`…Z`, `…+02:00`) is taken at its word; one
/// that carries none is UTC. Throws [FormatException] on a string that is not
/// a time at all, the same way [DateTime.parse] does.
DateTime parseApiInstant(String raw) {
  final String text = raw.trim();
  final String normalized = text.contains('T')
      ? text
      : text.replaceFirst(' ', 'T');
  final DateTime parsed = _zoneSuffix.hasMatch(normalized)
      ? DateTime.parse(normalized)
      : DateTime.parse('${normalized}Z');
  return parsed.toLocal();
}

/// [parseApiInstant], for a field that may be absent.
DateTime? tryParseApiInstant(String? raw) {
  final String text = (raw ?? '').trim();
  if (text.isEmpty) {
    return null;
  }
  try {
    return parseApiInstant(text);
  } on FormatException {
    return null;
  }
}
