import 'package:clinicflow/core/countdown.dart';
import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// The words a card shows for the time left before a visit, read in one of the
/// three written sets.
String? _label(DateTime when, DateTime now, {Locale locale = const Locale('ar')}) =>
    countdownLabel(when, now, L10n(locale));

void main() {
  final DateTime now = DateTime(2027, 3, 1, 9);

  test('days away, while it is more than a day off', () {
    expect(_label(DateTime(2027, 3, 4, 9), now), 'بعد ٣ أيام');
    expect(_label(DateTime(2027, 3, 10, 8), now), 'بعد ٨ أيام');
  });

  test('one day and two days have their own words', () {
    expect(_label(DateTime(2027, 3, 2, 9), now), 'بعد يوم');
    expect(_label(DateTime(2027, 3, 3, 9), now), 'بعد يومين');
  });

  test('hours on the day', () {
    expect(_label(DateTime(2027, 3, 1, 14), now), 'بعد ٥ ساعات');
    expect(_label(DateTime(2027, 3, 1, 11), now), 'بعد ساعتين');
    expect(_label(DateTime(2027, 3, 1, 10), now), 'بعد ساعة');
  });

  test('minutes in the last hour', () {
    expect(_label(DateTime(2027, 3, 1, 9, 20), now), 'بعد ٢٠ دقيقة');
    expect(_label(DateTime(2027, 3, 1, 9, 2), now), 'بعد دقيقتين');
    expect(_label(DateTime(2027, 3, 1, 9, 1), now), 'بعد دقيقة');
  });

  test('the day itself, before and after the time', () {
    expect(_label(DateTime(2027, 3, 1, 9, 0, 30), now), 'بعد لحظات');
    expect(_label(DateTime(2027, 3, 1, 7), now), 'اليوم');
  });

  test('yesterday says so, and anything older says nothing', () {
    expect(_label(DateTime(2027, 2, 28, 12), now), 'أمس');
    expect(_label(DateTime(2027, 2, 20, 12), now), isNull);
  });

  test('the colloquial set has its own words', () {
    const Locale eg = Locale.fromSubtags(languageCode: 'ar', countryCode: 'EG');
    expect(_label(DateTime(2027, 3, 1, 7), now, locale: eg), 'النهاردة');
    expect(_label(DateTime(2027, 2, 28, 12), now, locale: eg), 'امبارح');
    // Twenty is past ten, so the colloquial set takes the singular too.
    expect(_label(DateTime(2027, 3, 1, 9, 20), now, locale: eg), 'بعد ٢٠ دقيقة');
    expect(_label(DateTime(2027, 3, 1, 9, 5), now, locale: eg), 'بعد ٥ دقايق');
  });

  test('English', () {
    const Locale en = Locale('en');
    expect(_label(DateTime(2027, 3, 4, 9), now, locale: en), 'in 3 days');
    expect(_label(DateTime(2027, 3, 1, 14), now, locale: en), 'in 5 hours');
    expect(_label(DateTime(2027, 3, 1, 9, 20), now, locale: en), 'in 20 min');
    expect(_label(DateTime(2027, 3, 1, 7), now, locale: en), 'Today');
  });
}
