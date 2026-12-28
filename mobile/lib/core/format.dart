import 'package:intl/intl.dart';

import 'clock.dart';

/// What the patient sees on a service card: the name the centre wrote.
///
/// The app used to strip «كشف», «فحص» and «كشف وفحص» from the front of every
/// service name, on the theory that the word said nothing. It is the centre's
/// own word for its own service, and a service really called «كشف وفحص» came
/// out of the card as nothing at all. The name is printed as the manager typed
/// it, trimmed of the spaces around it and nothing else.
String cleanServiceName(String name) => name.trim();

const String _arabicIndic = '٠١٢٣٤٥٦٧٨٩';
const String _persian = '۰۱۲۳۴۵۶۷۸۹';

String _toArabic(String digits) {
  final buffer = StringBuffer();
  for (final rune in digits.runes) {
    buffer.write(
      rune >= 0x30 && rune <= 0x39 ? _arabicIndic[rune - 0x30] : rune,
    );
  }
  return buffer.toString();
}

/// Latin digits become the Arabic-Indic ones Arabic reads, everywhere the app
/// prints a number. A run that carries a leading '+' is a phone number and
/// keeps its Latin digits: nobody dials ٠١٠.
String arabicDigits(String text) => text.replaceAllMapped(
  RegExp(r'(\+)?([0-9]+)'),
  (Match match) => match[1] != null ? match[0]! : _toArabic(match[2]!),
);

/// The other direction, for a code typed on an Arabic keyboard.
String latinDigits(String text) {
  final buffer = StringBuffer();
  for (final rune in text.runes) {
    final arabic = _arabicIndic.indexOf(String.fromCharCode(rune));
    final persian = _persian.indexOf(String.fromCharCode(rune));
    if (arabic >= 0) {
      buffer.write(arabic);
    } else if (persian >= 0) {
      buffer.write(persian);
    } else {
      buffer.writeCharCode(rune);
    }
  }
  return buffer.toString();
}

/// Prices arrive in minor units (piastres) and leave as something a patient
/// reads: "EGP 350" in English, "350 ج.م" in Arabic.
String formatMoney(int minorUnits, String currency, String locale) {
  final amount = minorUnits / 100;
  final pattern = amount == amount.roundToDouble() ? '#,##0' : '#,##0.00';
  final formatted = NumberFormat(pattern, locale).format(amount);
  if (locale == 'ar') {
    return '$formatted ج.م';
  }
  final code = currency.isEmpty ? 'EGP' : currency;
  return '$code $formatted';
}

/// A file size a person can picture: kilobytes under a megabyte, one decimal
/// above it.
String formatSize(int bytes, String locale) {
  if (bytes <= 0) {
    return '';
  }
  const int kb = 1024;
  if (bytes < kb * kb) {
    return NumberFormat('#,##0', locale).format((bytes / kb).ceil());
  }
  return NumberFormat('0.0', locale).format(bytes / (kb * kb));
}

/// "Wed, Dec 24" — the weekday matters because a patient books by the day.
String formatDay(DateTime value, String locale) =>
    DateFormat('EEE, d MMM', locale).format(value);

/// "6:00 PM" / "٦:٠٠ م".
///
/// A time is a left-to-right run. Left inside an Arabic sentence the colon and
/// the digits are reordered by the bidi algorithm — "١٠:٠٠" comes out as "١٠٠:" —
/// so the run is isolated (LRI … PDI) and always reads the same way.
String formatTime(DateTime value, String locale) {
  final text = DateFormat('h:mm a', locale).format(value);
  return '\u2066$text\u2069';
}

/// A clock time the API writes as "HH:mm" — the hour a branch opens, the hour
/// it shuts — printed the way every other time in the app is printed: twelve
/// hours with ص/م. A string that is not a clock time comes back as it went in,
/// so a day the clinic wrote as a word stays that word.
String formatClock(String value, String locale) {
  final RegExpMatch? match =
      RegExp(r'^(\d{1,2}):(\d{2})(?::\d{2})?$').firstMatch(value.trim());
  if (match == null) {
    return value;
  }
  final int hour = int.parse(match.group(1)!);
  final int minute = int.parse(match.group(2)!);
  if (hour > 23 || minute > 59) {
    return value;
  }
  return formatTime(DateTime(2000, 1, 1, hour, minute), locale);
}

/// A window — "09:00-23:00", with the API's hyphen or an en dash — with each
/// end printed as a clock time. Anything else, such as «مقفول», is left alone.
String formatWindow(String value, String locale) {
  final RegExpMatch? match = RegExp(
    r'^\s*(\d{1,2}:\d{2}(?::\d{2})?)\s*[-–—]\s*(\d{1,2}:\d{2}(?::\d{2})?)\s*$',
  ).firstMatch(value);
  if (match == null) {
    return value;
  }
  return '${formatClock(match.group(1)!, locale)} – '
      '${formatClock(match.group(2)!, locale)}';
}

/// "الأربعاء، ١٠ مارس، ١٠:٠٠ ص" - the weekday, then the date, then the time.
///
/// One order everywhere the app prints an appointment: the weekday first because a
/// patient books by the day, then the date, then the hour. The year is written only when
/// the visit is not in this year - a year on every line is noise, and a year on none is
/// wrong the moment a visit is booked for next January.
String formatDayTime(DateTime value, String locale, {DateTime? now}) {
  final String comma = locale.startsWith('ar') ? '،' : ',';
  final DateTime today = now ?? appNow();
  final bool sameYear = value.year == today.year;
  final String date = DateFormat(
    sameYear ? 'EEEE d MMM' : 'EEEE d MMM yyyy',
    locale,
  ).format(value);

  return '$date$comma ${formatTime(value, locale)}';
}

/// A day label for the date strip: today and tomorrow get words, the rest a date.
String formatStripDay(
  DateTime value,
  DateTime today,
  String locale, {
  String? todayLabel,
  String? tomorrowLabel,
}) {
  final date = DateTime(value.year, value.month, value.day);
  final base = DateTime(today.year, today.month, today.day);
  final difference = date.difference(base).inDays;
  if (difference == 0 && todayLabel != null) {
    return todayLabel;
  }
  if (difference == 1 && tomorrowLabel != null) {
    return tomorrowLabel;
  }
  return DateFormat('EEE d', locale).format(value);
}

/// The weekday alone, for a day card: "الأربعاء" / "Wednesday". Today and
/// tomorrow get their own words, because that is how a patient says them.
String formatWeekdayName(
  DateTime value,
  DateTime today,
  String locale, {
  String? todayLabel,
  String? tomorrowLabel,
}) {
  final date = DateTime(value.year, value.month, value.day);
  final base = DateTime(today.year, today.month, today.day);
  final difference = date.difference(base).inDays;
  if (difference == 0 && todayLabel != null) {
    return todayLabel;
  }
  if (difference == 1 && tomorrowLabel != null) {
    return tomorrowLabel;
  }
  return DateFormat('EEEE', locale).format(value);
}

/// A full date: "٢٨ يوليو ١٩٩٦" / "28 July 1996". The birth date is the one
/// date a patient reads about themselves, so it gets the whole month's name.
String formatFullDate(DateTime value, String locale) =>
    DateFormat('d MMMM y', locale).format(value);

/// The day and the month, for a day card: "١٠ مارس" / "10 Mar".
String formatDayMonth(DateTime value, String locale) =>
    DateFormat('d MMM', locale).format(value);
