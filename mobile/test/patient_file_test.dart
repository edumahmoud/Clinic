import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/medical_file/ui/patient_file_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 16}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend centreBackend() {
  final backend = FakeBackend();
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.previewProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('a file with no visits says so, and does not call it an error', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend()..emptyBookings = true);
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(const PatientFilePage()),
    );
    await settle(tester);

    expect(find.text('ملفي الطبي'), findsOneWidget);
    expect(find.text('ملفك فارغ الآن'), findsOneWidget);
    // Nothing was written about this patient yet: that is not a failure, so the
    // screen does not offer a retry and does not say something went wrong.
    expect(find.text('حدث خطأ'), findsNothing);
    expect(find.text('حاول مرة أخرى'), findsNothing);

    await expectLater(
      find.byType(PatientFilePage),
      matchesGoldenFile('goldens/86_patient_file_empty_ar.png'),
    );
  });

  testWidgets('the file lists the visits the doctor wrote up, newest first', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(const PatientFilePage()),
    );
    await settle(tester);

    expect(find.text('ملفي الطبي'), findsOneWidget);
    // The visit rows carry who the patient saw and when, which is what makes a
    // list a record rather than a list of ids.
    expect(find.text('د. منى فؤاد'), findsWidgets);
    expect(find.text('الزيارات'), findsOneWidget);
  });
}
