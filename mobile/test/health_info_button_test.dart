import 'package:clinicflow/features/medical_file/ui/patient_file_edit_page.dart';
import 'package:clinicflow/features/medical_file/ui/patient_file_page.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('«المعلومات الصحية» opens the patient\'s own answers, not the file', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await settle(tester);

    await tester.tap(find.text('المعلومات الصحية'));
    await settle(tester);

    expect(find.byType(PatientFileEditPage), findsOneWidget);
    expect(find.byType(PatientFilePage), findsNothing);
    // The form starts from what the API stored, not from empty boxes.
    expect(find.text('البنسلين، المكسرات'), findsOneWidget);
  });

  testWidgets('a value written there is saved and comes back on reopening', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const AccountPage()));
    await settle(tester);

    await tester.tap(find.text('المعلومات الصحية'));
    await settle(tester);

    await tester.enterText(find.byType(TextField).at(0), 'البنسلين، المكسرات، الأسبرين');
    await settle(tester, steps: 4);
    await tester.tap(find.text('حفظ'));
    await settle(tester);

    // What went on the wire, and what the API kept.
    expect(backend.lastMedicalProfilePut, isNotNull);
    expect(
      backend.lastMedicalProfilePut!['allergies'],
      <String>['البنسلين', 'المكسرات', 'الأسبرين'],
    );

    // Reopened from the same button, the saved copy is what the form shows.
    await tester.tap(find.text('المعلومات الصحية'));
    await settle(tester);
    expect(find.byType(PatientFileEditPage), findsOneWidget);
    expect(find.text('البنسلين، المكسرات، الأسبرين'), findsOneWidget);
  });
}
