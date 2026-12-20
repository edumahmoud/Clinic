import 'package:clinicflow/core/i18n/strings.dart';
import 'package:flutter_test/flutter_test.dart';

/// The app carries two Arabic registers side by side: فصحى, the standard the
/// platform writes in, and العامية المصرية, which a patient may pick because it
/// is the words they speak. They are never mixed: a colloquial word inside the
/// فصحى set is exactly the muddle the patient would read, and a فصحى-only
/// sentence inside the colloquial set leaves that patient reading the register
/// they did not choose.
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

  test('the three sets are فصحى, العامية المصرية and English', () {
    expect(kStrings.keys.toSet(), <String>{'en', 'ar', 'ar-EG'});
  });

  test('the colloquial set really is colloquial, not فصحى copied over', () {
    final Map<String, String> colloquial = kStrings['ar-EG']!;
    final Map<String, String> standard = kStrings['ar']!;
    int egyptianKeys = 0;
    int differs = 0;
    for (final MapEntry<String, String> entry in colloquial.entries) {
      if (entry.value != standard[entry.key]) {
        differs++;
      }
      for (final String word in egyptian) {
        if (entry.value.contains(word)) {
          egyptianKeys++;
          break;
        }
      }
    }
    // A register that only changed a handful of lines would leave the patient
    // reading فصحى with two colloquial sentences in it.
    expect(differs, greaterThan(150), reason: 'only $differs lines differ');
    expect(egyptianKeys, greaterThan(50), reason: 'only $egyptianKeys Egyptian');
  });

  test('the three sets carry the same keys', () {
    expect(kStrings['ar']!.keys.toSet(), kStrings['en']!.keys.toSet());
    expect(kStrings['ar-EG']!.keys.toSet(), kStrings['en']!.keys.toSet());
  });
}
