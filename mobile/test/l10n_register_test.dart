import 'package:clinicflow/core/i18n/strings.dart';
import 'package:flutter_test/flutter_test.dart';

/// Two Arabic registers, kept apart: `ar` is فصحى and `ar-EG` is Egyptian.
/// A colloquial word in the فصحى set is the mix the patient hears when they
/// asked for فصحى.
void main() {
  const List<String> egyptian = <String>[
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

  test('the Egyptian set is allowed its own words', () {
    final Map<String, String> eg = kStrings['ar-EG']!;
    expect(eg['appointments.cancelRefused'], contains('مش'));
  });

  test('both Arabic sets carry the same keys', () {
    expect(
      kStrings['ar']!.keys.toSet(),
      kStrings['ar-EG']!.keys.toSet(),
    );
    expect(kStrings['ar']!.keys.toSet(), kStrings['en']!.keys.toSet());
  });
}
