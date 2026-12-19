import 'package:intl/intl.dart';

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

String formatDayTime(DateTime value, String locale) =>
    '${formatDay(value, locale)} · ${formatTime(value, locale)}';

/// A day label for the date strip: today and tomorrow get words, the rest a date.
String formatStripDay(DateTime value, DateTime today, String locale, {String? todayLabel, String? tomorrowLabel}) {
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
