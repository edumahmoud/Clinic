import 'dart:io';

import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:flutter_test/flutter_test.dart';

/// Every key the code asks for must exist in the tables.
///
/// The other localisation test proves the three written sets carry the same
/// keys; it cannot see a key that no set carries at all, which is how
/// `already_booked_that_day` reached a patient's screen as a raw identifier.
/// This one reads the code itself, collects every literal key handed to `t()`,
/// and fails if any of them is missing from a set.
void main() {
  test('every key the code asks for is in all three written sets', () {
    // `t('key')` and `t('key', {...})`, anywhere in lib. Keys built at run time
    // (`status.$code`, `countdown.${unit}One`) carry a `$` and are skipped:
    // they are families, and each family's members are asserted by their own
    // tests.
    final RegExp call = RegExp(r"""\bt\(\s*'([a-zA-Z][a-zA-Z0-9_.]*)'""");
    final Set<String> used = <String>{};

    for (final FileSystemEntity entity
        in Directory('lib').listSync(recursive: true)) {
      if (entity is! File || !entity.path.endsWith('.dart')) {
        continue;
      }
      if (entity.path.endsWith('i18n/strings.dart')) {
        continue;
      }
      for (final String line in entity.readAsLinesSync()) {
        for (final RegExpMatch match in call.allMatches(line)) {
          used.add(match.group(1)!);
        }
      }
    }

    expect(used, isNotEmpty, reason: 'no keys were found in lib at all');

    final List<String> missing = <String>[];
    for (final String tag in <String>['en', 'ar', 'ar-EG']) {
      final Map<String, String> table = L10n.strings[tag]!;
      for (final String key in used) {
        if (!table.containsKey(key)) {
          missing.add('$tag/$key');
        }
      }
    }

    expect(
      missing,
      isEmpty,
      reason:
          'these keys are asked for in the code and defined in no set: '
          '${missing.join(', ')}',
    );
  });
}
