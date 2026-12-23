import 'format.dart';
import 'i18n/l10n.dart';

/// How long until [when], in the shortest words a card can carry.
///
/// Days while it is more than a day away, hours on the day itself, minutes in
/// the last hour. A visit that has already started says «اليوم» on the same
/// day and «أمس» within a day of it; anything older says nothing, because the
/// card's own state already tells that story.
String? countdownLabel(DateTime when, DateTime now, L10n l10n) {
  final Duration left = when.difference(now);
  final DateTime day = DateTime(when.year, when.month, when.day);
  final DateTime today = DateTime(now.year, now.month, now.day);
  final int daysApart = day.difference(today).inDays;

  if (left.isNegative || left.inMinutes < 1) {
    if (daysApart == 0) {
      return l10n.t(left.isNegative ? 'countdown.today' : 'countdown.now');
    }
    if (daysApart == -1) {
      return l10n.t('countdown.yesterday');
    }
    return null;
  }
  if (left.inMinutes < 60) {
    final int n = left.inMinutes;
    return l10n.t(_pair('minute', n), <String, Object?>{'n': n});
  }
  if (left.inHours < 24) {
    final int n = left.inHours;
    return l10n.t(_pair('hour', n), <String, Object?>{'n': n});
  }
  final int n = left.inDays;
  return l10n.t(_pair('day', n), <String, Object?>{'n': n});
}

/// One, two and the rest each have their own sentence: Arabic does not put a
/// number in front of a dual, and «بعد ١ أيام» is not a sentence anybody says.
String _pair(String unit, int n) {
  if (n == 1) {
    return 'countdown.${unit}One';
  }
  if (n == 2) {
    return 'countdown.${unit}Two';
  }
  // Three to ten take the plural, eleven and up the singular: «بعد ٣ أيام»,
  // and «بعد ٢٠ يوم», which is the sentence Arabic actually says.
  if (n >= 11) {
    return 'countdown.${unit}sMany';
  }
  return 'countdown.${unit}s';
}
