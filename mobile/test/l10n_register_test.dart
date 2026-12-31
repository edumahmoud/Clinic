import 'package:clinicflow/core/i18n/strings.dart';
import 'package:flutter_test/flutter_test.dart';

/// Arabic is written in فصحى, one register, everywhere: the app speaks the way
/// the clinic it belongs to writes. The guard below is the one that keeps it
/// that way - a colloquial word inside the set is exactly the muddle the patient
/// would read, and it is easy to type one without noticing.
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

  test('the app writes Arabic in فصحى and English, nothing else', () {
    expect(kStrings.keys.toSet(), <String>{'en', 'ar'});
  });

  test('the two sets carry the same keys', () {
    expect(kStrings['ar']!.keys.toSet(), kStrings['en']!.keys.toSet());
  });
}
