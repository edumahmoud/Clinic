import 'package:clinicflow/core/i18n/strings.dart';
import 'package:flutter_test/flutter_test.dart';

/// The platform speaks فصحى. The colloquial register was removed on the
/// client's word, and a colloquial word left in the Arabic set is the mix the
/// patient would read in an app that is meant to be standard Arabic.
void main() {
  const List<String> egyptian = <String>[
    'مفيش',
    'شغال',
    'مش ',
    'دلوقتي',
    'تقدر',
    'هتقبل',
    'تمام',
    'لسه',
    'كده',
    'بتاع',
    'هتدفع',
    'عشان',
    'علشان',
    'كمان',
    'برضه',
    'حاجة',
    'اللي ',
    'جرّب تاني',
    'معرفتش',
    'هتلاقي',
    'اتأجل',
    'شوف ',
    'متبق',
  ];

  test('the فصحى set carries no Egyptian words', () {
    final Map<String, String> ar = kStrings['ar']!;
    final List<String> offenders = <String>[];
    for (final MapEntry<String, String> entry in ar.entries) {
      for (final String word in egyptian) {
        if (entry.value.contains(word)) {
          offenders.add('${entry.key}: ${entry.value}');
          break;
        }
      }
    }
    expect(offenders, isEmpty, reason: offenders.join('\n'));
  });

  test('there is no colloquial set left', () {
    expect(kStrings.keys.toSet(), <String>{'en', 'ar'});
  });

  test('the two sets carry the same keys', () {
    expect(kStrings['ar']!.keys.toSet(), kStrings['en']!.keys.toSet());
  });
}
