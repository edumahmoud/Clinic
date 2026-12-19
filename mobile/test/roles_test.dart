import 'package:clinicflow/features/home/ui/home_page.dart';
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

  testWidgets('an ordinary user gets the patient app', (tester) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(HomePage), findsOneWidget);
    expect(find.byType(WebOnlyScreen), findsNothing);
  });

  for (final account in <String, Map<String, dynamic>>{
    'a doctor': membership(roles: <String>['doctor']),
    'a supervisor': membership(roles: <String>['provider_supervisor']),
    'the front desk': membership(capabilities: <String>['operations']),
    'finance': membership(capabilities: <String>['finance']),
  }.entries) {
    testWidgets('${account.key} is sent to the web', (tester) async {
      final backend = FakeBackend();
      backend.memberships = <Map<String, dynamic>>[account.value];
      final harness = Harness(backend: backend);
      await harness.signedIn();

      await tester.pumpWidget(harness.app());
      await settle(tester);

      expect(find.byType(WebOnlyScreen), findsOneWidget);
      expect(find.text('استخدم الويب'), findsOneWidget);
      expect(find.byType(HomePage), findsNothing);
      // The phone asks for no clinic data on behalf of a staff account.
      expect(backend.requestedPaths, isNot(contains('GET /api/v1/me/appointments')));
      expect(backend.requestedPaths, isNot(contains('GET /api/v1/me/doctor/appointments')));
    });
  }

  testWidgets('a platform admin with no membership is still sent to the web',
      (tester) async {
    final backend = FakeBackend()..platformAdmin = true;
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(WebOnlyScreen), findsOneWidget);
    expect(find.byType(HomePage), findsNothing);
  });

  testWidgets('a suspended membership does not close the patient app',
      (tester) async {
    final backend = FakeBackend();
    backend.memberships = <Map<String, dynamic>>[
      <String, dynamic>{
        ...membership(roles: <String>['doctor']),
        'membership_status': 'suspended',
      },
    ];
    final harness = Harness(backend: backend);
    await harness.signedIn();

    await tester.pumpWidget(harness.app());
    await settle(tester);

    expect(find.byType(HomePage), findsOneWidget);
  });
}
