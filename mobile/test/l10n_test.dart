import 'dart:ui';

import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('all three written sets carry the same keys', () {
    const List<String> tags = <String>['en', 'ar', 'ar-EG'];
    final Set<String> reference = L10n.strings['en']!.keys.toSet();
    for (final String tag in tags) {
      expect(
        L10n.strings[tag]!.keys.toSet().difference(reference),
        isEmpty,
        reason: 'only in $tag',
      );
      expect(
        reference.difference(L10n.strings[tag]!.keys.toSet()),
        isEmpty,
        reason: 'missing in $tag',
      );
    }
  });

  test('the colloquial set is its own writing, not the standard one', () {
    final fusha = L10n.strings['ar']!;
    final ameya = L10n.strings['ar-EG']!;
    final int differing = fusha.keys.where((k) => fusha[k] != ameya[k]).length;
    expect(differing, greaterThan(80));
  });

  test('both Arabic sets keep Latin letters out of their own words', () {
    // Names of things that are Latin by nature: a brand, a product, a language
    // written in its own script, and the placeholders that get filled in.
    const Set<String> exempt = <String>{
      'account.english',
      // A language names itself in its own script, on the language pills.
      'account.pickEnglish',
      'account.pickFusha',
      'account.pickAmeya',
    };
    final RegExp placeholder = RegExp(r'\{[a-zA-Z]+\}');
    final RegExp latinWord = RegExp(r'[A-Za-z]{4,}');
    for (final String tag in <String>['ar', 'ar-EG']) {
      for (final MapEntry<String, String> e in L10n.strings[tag]!.entries) {
        if (exempt.contains(e.key)) {
          continue;
        }
        final String text = e.value
            .replaceAll(placeholder, ' ')
            .replaceAll('Authevo', ' ')
            .replaceAll('SMS', ' ')
            .replaceAll('Itqan', ' ');
        expect(
          latinWord.hasMatch(text),
          isFalse,
          reason: '$tag/${e.key} was never translated',
        );
      }
    }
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

  test('an unknown status code is shown as words, not as a code', () {
    const l10n = L10n(Locale('ar'));
    const english = L10n(Locale('en'));
    expect(l10n.status('confirmed'), isNotEmpty);
    expect(l10n.status('something_new'), 'something new');
    expect(english.status('something_new'), 'Something new');
  });
}
