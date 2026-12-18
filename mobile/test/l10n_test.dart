import 'dart:ui';

import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('every English key exists in Arabic and the other way round', () {
    final english = L10n.strings['en']!.keys.toSet();
    final arabic = L10n.strings['ar']!.keys.toSet();

    expect(english.difference(arabic), isEmpty, reason: 'missing in Arabic');
    expect(arabic.difference(english), isEmpty, reason: 'missing in English');
  });

  test('no string is left empty', () {
    for (final entry in L10n.strings.entries) {
      for (final string in entry.value.entries) {
        expect(string.value.trim(), isNotEmpty, reason: '${entry.key}/${string.key}');
      }
    }
  });

  test('placeholders survive both languages', () {
    for (final key in <String>['clinics.minutes', 'clinics.egp', 'record.corrected']) {
      for (final locale in L10n.strings.keys) {
        final value = L10n.strings[locale]![key]!;
        expect(value.contains('{'), isTrue, reason: '$locale/$key lost its placeholder');
      }
    }
  });

  test('an unknown status code is shown as itself', () {
    const l10n = L10n(Locale('ar'));
    expect(l10n.status('confirmed'), isNotEmpty);
    expect(l10n.status('something_new'), 'something_new');
  });
}
