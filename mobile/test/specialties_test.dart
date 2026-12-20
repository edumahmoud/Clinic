import 'package:clinicflow/features/departments/ui/departments_page.dart';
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

  testWidgets('the tab is the centre\'s specialties, with nobody-less ones left '
      'out', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.departmentProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    expect(find.text('التخصصات'), findsOneWidget);
    // Four specialties have a doctor; «تقويم» has none, so it is not a place
    // to send a patient and the tab does not show it.
    expect(find.text('كشف'), findsOneWidget);
    expect(find.text('علاج جذور'), findsOneWidget);
    expect(find.text('جراحة فم'), findsOneWidget);
    expect(find.text('أسنان أطفال'), findsOneWidget);
    expect(find.text('تقويم'), findsNothing);
    expect(find.text('لا توجد تخصصات بعد'), findsNothing);
  });

  testWidgets('a specialty opens the doctors who work in it', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.departmentProviderId,
          providerName: 'مركز إتقان لطب الأسنان',
        ),
      ),
    );
    await settle(tester);

    await tester.tap(find.text('جراحة فم'));
    await settle(tester);

    // The specialty's own page, titled with the specialty, carrying its doctor
    // and not the other three.
    // The specialty's name is on the page it opened, in the bar: the card
    // behind it keeps its own copy, so this is at least one.
    expect(find.text('جراحة فم'), findsWidgets);
    expect(find.text('د. يارا عادل'), findsOneWidget);
    expect(find.text('د. هالة منصور'), findsNothing);
  });
}
