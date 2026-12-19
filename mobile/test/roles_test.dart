import 'package:clinicflow/features/doctor/ui/doctor_agenda_page.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:clinicflow/features/roles/ui/role_chooser_page.dart';
import 'package:clinicflow/features/roles/ui/web_only_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

Map<String, dynamic> membership({
  List<String> roles = const <String>[],
  List<String> capabilities = const <String>[],
}) =>
    <String, dynamic>{
      'provider_id': 'prov1',
      'provider_name': 'Smile Clinic',
      'provider_status': 'active',
      'membership_id': 'm1',
      'membership_status': 'active',
      'branch_id': null,
      'branch_name': null,
      'provider_wide': true,
      'roles': roles,
      'capabilities': capabilities,
    };

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('an account with no membership is a patient', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(HomePage), findsOneWidget);
    expect(find.byType(WebOnlyScreen), findsNothing);
  });

  testWidgets('a doctor opens the agenda, confirms, and can mark a no-show',
      (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    backend.hasPatientRecord = false;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(DoctorAgendaPage), findsOneWidget);
    expect(find.text('Sara Adel'), findsOneWidget);
    expect(find.byType(HomePage), findsNothing);

    await tester.tap(find.text('Sara Adel'));
    await settle(tester);
    expect(find.text('تأكيد الحضور'), findsOneWidget);
    expect(find.text('لم يحضر'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'تأكيد الحضور'));
    await settle(tester);

    expect(backend.doctorActions, <String>['check-in']);
    expect(find.byType(DoctorAgendaPage), findsOneWidget);
  });

  testWidgets('the no-show verb is its own action', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    backend.hasPatientRecord = false;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);
    await tester.tap(find.text('Sara Adel'));
    await settle(tester);

    await tester.tap(find.widgetWithText(OutlinedButton, 'لم يحضر'));
    await settle(tester);

    expect(backend.doctorActions, <String>['no-show']);
  });

  testWidgets('a no-show the server refuses is a sentence, not a code',
      (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    backend.hasPatientRecord = false;
    backend.refuseNoShow = true;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);
    await tester.tap(find.text('Sara Adel'));
    await settle(tester);
    await tester.tap(find.widgetWithText(OutlinedButton, 'لم يحضر'));
    await settle(tester);

    expect(find.text('لسه بدري على تسجيل عدم الحضور.'), findsOneWidget);
  });

  testWidgets('the confirm button follows the server\'s can_confirm', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    backend.hasPatientRecord = false;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);
    await tester.tap(find.text('Sara Adel'));
    await settle(tester);

    final button = tester.widget<FilledButton>(
      find.widgetWithText(FilledButton, 'تأكيد الحضور'),
    );
    expect(button.onPressed, isNotNull);
  });

  testWidgets('a supervisor is sent to the web, with nothing loaded', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[
      membership(roles: <String>['provider_supervisor']),
    ];
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(WebOnlyScreen), findsOneWidget);
    expect(find.text('استخدم الويب'), findsOneWidget);
    expect(find.byType(HomePage), findsNothing);
    expect(find.byType(DoctorAgendaPage), findsNothing);
    // The phone never asks for clinic data for a desk account.
    expect(backend.requestedPaths, isNot(contains('GET /api/v1/me/appointments')));
  });

  testWidgets('the front desk is closed on the phone too', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[
      membership(capabilities: <String>['operations']),
    ];
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(WebOnlyScreen), findsOneWidget);
  });

  testWidgets('a doctor who is also a patient chooses a side', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    // The account has a patient record and a doctor role, so it must choose.
    expect(find.byType(RoleChooserPage), findsOneWidget);
    await tester.tap(find.widgetWithText(OutlinedButton, 'حجوزاتي (كمريض)'));
    await settle(tester);
    expect(find.byType(HomePage), findsOneWidget);
  });

  testWidgets('a doctor agenda the API has not grown yet says so', (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[membership(roles: <String>['doctor'])];
    backend.doctorAgendaMissing = true;
    backend.hasPatientRecord = false;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.text('أجندة الطبيب مش متاحة من الموبايل لسه'), findsOneWidget);
  });
}
