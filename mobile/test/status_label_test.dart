import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

/// The label the app shows for a status the API sent.
String _label(String tag, String code) =>
    L10n(tag == 'en' ? const Locale('en') : const Locale('ar')).status(code);

void main() {
  test('every status the API sends has words in the language on screen', () {
    for (final String code in <String>[
      'confirmed',
      'pending',
      'cancelled',
      'completed',
      'no_show',
      'rescheduled',
    ]) {
      expect(_label('ar', code), isNot(code), reason: 'Arabic for $code');
      expect(_label('en', code), isNot(code), reason: 'English for $code');
    }
  });

  test('the codes he saw on screen say what they mean', () {
    expect(_label('ar', 'rescheduled'), 'تم إعادة الجدولة');
    expect(_label('en', 'rescheduled'), 'Rescheduled');
    expect(_label('ar', 'confirmed'), 'تم التأكيد');
    expect(_label('ar', 'no_show'), 'زيارة فائتة');
    expect(_label('ar', 'completed'), 'زيارة مكتملة');
  });

  test('a code the app has no words for is not shown with underscores', () {
    expect(_label('en', 'some_new_state'), 'Some new state');
    expect(_label('ar', 'some_new_state'), 'some new state');
  });
}
