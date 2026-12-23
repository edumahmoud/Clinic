import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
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

FakeBackend centreBackend({bool empty = false}) {
  final backend = FakeBackend();
  if (empty) {
    backend.emptyCentre = true;
  }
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

  testWidgets('a centre with no specialties says so, and does not call it an '
      'error', (tester) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend(empty: true));
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    // The empty state, in the patient's own words: no specialties yet, and
    // they appear as soon as the centre adds them.
    expect(find.text('لا توجد تخصصات بعد'), findsOneWidget);
    expect(
      find.text('لم يضف المركز تخصصاته بعد. ستظهر هنا بمجرد إضافتها.'),
      findsOneWidget,
    );
    // Not a failure: the words for a broken request are not on the screen.
    expect(
      find.text('تعذّر جلب التخصصات الآن. تحقّق من الاتصال وحاول مرة أخرى.'),
      findsNothing,
    );
    expect(find.text('حدث خطأ'), findsNothing);

    await expectLater(
      find.byType(DepartmentsPage),
      matchesGoldenFile('goldens/85_departments_empty_ar.png'),
    );
  });

  testWidgets('a centre with no doctors says so, and does not call it an '
      'error', (tester) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend(empty: true));
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DoctorsPage(providerId: FakeBackend.previewProviderId),
      ),
    );
    await settle(tester);

    expect(find.text('لا يوجد أطباء بعد'), findsOneWidget);
    expect(find.text('حدث خطأ'), findsNothing);
  });

  testWidgets('a specialty the centre just added shows before it has any '
      'doctor', (tester) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: centreBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.previewProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    // «تقويم» answers with doctors_count = 0. It is on the tab, with the count
    // it has, so a specialty the centre adds is never a row the app swallowed.
    expect(find.text('تقويم'), findsOneWidget);
    expect(find.text('لا يوجد أطباء'), findsWidgets);
    // And the ones with doctors are unchanged beside it.
    expect(find.text('تقويم أسنان'), findsOneWidget);
    expect(find.text('طبيب واحد'), findsWidgets);
  });
}
