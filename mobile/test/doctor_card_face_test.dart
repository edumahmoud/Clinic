import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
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

/// The doctor's face on their card is one rounded square, the same size on
/// every card, with the photograph or the initials inside it. It used to be a
/// circle scaled up to the card's whole width.
void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('a card with a photograph wears it in the same square', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'مركز إتقان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    final Finder face = find.byKey(const Key('doctor-card-face'));
    expect(face, findsWidgets);
    expect(
      tester.getSize(face.first),
      const Size(kDoctorCardAvatarSize, kDoctorCardAvatarSize),
    );
    // Square, not round: nothing clips the face to a circle.
    expect(
      find.descendant(
        of: find.byType(DoctorCard).first,
        matching: find.byType(ClipOval),
      ),
      findsNothing,
    );
  });

  testWidgets('the initials fall back inside the same square', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final backend = FakeBackend()..servicesWithoutPhoto = true;
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'مركز إتقان',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();

    // The doctor's own card, without a photograph on the record.
    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          body: Center(
            child: SizedBox(
              width: 172,
              child: DoctorCard(
                doctor: const CenterDoctor(
                  id: 'doc1',
                  name: 'د. هالة منصور',
                  offerings: <Offering>[],
                  serviceNames: <String>['كشف'],
                  specialty: 'تقويم أسنان',
                ),
                onTap: () {},
              ),
            ),
          ),
        ),
      ),
    );
    await settle(tester);

    final Finder face = find.byKey(const Key('doctor-card-face'));
    expect(
      tester.getSize(face),
      const Size(kDoctorCardAvatarSize, kDoctorCardAvatarSize),
    );
    // The letters are inside that square, not on a plate behind it.
    expect(
      find.descendant(of: face, matching: find.text('هم')),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: find.byType(DoctorCard),
        matching: find.byType(ClipOval),
      ),
      findsNothing,
    );
  });
}
