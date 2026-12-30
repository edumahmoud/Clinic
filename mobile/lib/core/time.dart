/// Instants the API sends, read the way the API means them.
///
/// The API stores and sends times in UTC, but it writes them without a zone:
/// `2026-12-27 08:00:00`. Dart reads a string like that as the phone's own wall
/// clock, so 08:00 UTC reached a patient in Cairo as 08:00 instead of 10:00 —
/// every slot, every appointment, two hours early. A timestamp that does not
/// say which zone it is in is UTC, and is read as UTC here, once, for every
/// screen that shows a time.
library;

import 'package:timezone/data/latest.dart' as tzdata;
import 'package:timezone/timezone.dart' as tz;

final RegExp _zoneSuffix = RegExp(r'(Z|z|[+-]\d{2}:?\d{2})$');

bool _zonesLoaded = false;

/// Loads the zone database once, before any screen asks for a branch hour.
///
/// The names come from the API (`Africa/Cairo`), so the app needs the same
/// database the server has; a phone in London reading a Cairo clinic must show
/// the clinic's 10:00, not its own 08:00.
void initBranchTimeZones() {
  if (_zonesLoaded) {
    return;
  }
  tzdata.initializeTimeZones();
  _zonesLoaded = true;
}

/// [instant] as the clock reads it in [zone].
///
/// An unknown or missing zone falls back to the phone's own zone rather than
/// throwing: a time on screen beats a crash, and the API's names are the ones
/// the database carries.
DateTime inZone(DateTime instant, String? zone) {
  final String name = (zone ?? '').trim();
  if (name.isEmpty) {
    return instant.toLocal();
  }
  initBranchTimeZones();
  try {
    return tz.TZDateTime.from(instant, tz.getLocation(name));
  } catch (_) {
    return instant.toLocal();
  }
}

/// The instant an API field names, already read in [zone] for display.
DateTime parseApiInstantIn(String raw, String? zone) => inZone(parseApiInstantUtc(raw), zone);

/// The UTC instant [raw] names, whatever zone the phone is in.
DateTime parseApiInstantUtc(String raw) {
  final String text = raw.trim();
  final String normalized = text.contains('T') ? text : text.replaceFirst(' ', 'T');
  return _zoneSuffix.hasMatch(normalized)
      ? DateTime.parse(normalized).toUtc()
      : DateTime.parse('${normalized}Z').toUtc();
}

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
