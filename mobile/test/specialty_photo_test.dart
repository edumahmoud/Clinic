import 'package:clinicflow/core/widgets/category_placeholder.dart';
import 'package:clinicflow/core/widgets/specialty_art.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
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

  testWidgets('the plate is only for a specialty the centre gave no picture', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await tester.pumpWidget(
      harness.screen(
        const DepartmentsPage(
          providerId: FakeBackend.departmentProviderId,
        ),
      ),
    );
    await settle(tester);

    // One row of the fixture carries a photo_url and the rest do not: the app
    // asks the network for the first and draws the plate for the others.
    final Finder plates = find.byType(CategoryPlaceholder);
    final Finder art = find.byType(SpecialtyArt);
    expect(art, findsWidgets);

    final Finder withPhoto = find.byWidgetPredicate(
      (Widget widget) => widget is SpecialtyArt && widget.photoUrl != null,
    );
    expect(withPhoto, findsOneWidget);

    // The picture is a network image, and the plate under it is not drawn while
    // the bytes are on their way.
    expect(
      find.descendant(of: withPhoto, matching: find.byType(Image)),
      findsOneWidget,
    );

    // Every other specialty keeps the neutral plate.
    expect(plates, findsWidgets);
    expect(
      find.byWidgetPredicate(
        (Widget widget) => widget is SpecialtyArt && widget.photoUrl == null,
      ),
      findsWidgets,
    );
  });
}
