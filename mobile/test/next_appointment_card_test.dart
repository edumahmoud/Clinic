import 'package:clinicflow/features/appointments/data/appointment_view.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/fonts.dart';
import 'support/harness.dart';

AppointmentView viewWithFace({String? photoUrl = 'https://example.test/doc.jpg'}) {
  return AppointmentView(
    appointment: Appointment.fromJson(FakeBackend().appointment()),
    providerName: 'مركز إتقان لطب الأسنان',
    doctorName: 'د. رانيا محمود',
    doctorId: 'doc-rania',
    serviceName: 'متابعة',
    doctorPhotoUrl: photoUrl,
  );
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
    await loadTestFonts();
  });

  testWidgets('the doctor on the next-appointment card stays inside it', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(const Locale('ar'));
    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          body: Padding(
            padding: const EdgeInsets.all(16),
            child: NextAppointmentCard(view: viewWithFace(), onOpen: () {}),
          ),
        ),
      ),
    );
    await tester.pump();

    final Rect card = tester.getRect(find.byType(NextAppointmentCard));
    final Finder face = find.byWidgetPredicate(
      (Widget widget) => widget is ClipOval,
    );
    expect(face, findsOneWidget, reason: 'the face is cut round');

    final Rect photo = tester.getRect(face);
    expect(photo.left, greaterThanOrEqualTo(card.left),
        reason: 'the face does not hang off the card');
    expect(photo.right, lessThanOrEqualTo(card.right));
    expect(photo.top, greaterThanOrEqualTo(card.top));
    expect(photo.bottom, lessThanOrEqualTo(card.bottom));
    // Square in a circle: the box is as tall as it is wide.
    expect((photo.width - photo.height).abs(), lessThan(0.5));
    expect(photo.width, greaterThanOrEqualTo(40));
  });

  testWidgets('the line under the doctor is their specialty, not the centre', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();
    final view = AppointmentView(
      appointment: Appointment.fromJson(FakeBackend().appointment()),
      providerName: 'مركز إتقان لطب الأسنان',
      doctorName: 'د. بيير إيهاب',
      doctorSpecialty: 'جراحة',
      serviceName: 'كشف',
    );
    await tester.pumpWidget(
      harness.screen(
        Scaffold(body: NextAppointmentCard(view: view, onOpen: () {})),
      ),
    );
    await tester.pumpAndSettle();

    // The specialty and what the visit is for, on the one line under the name.
    expect(find.text('جراحة · كشف'), findsOneWidget);
    expect(find.text('مركز إتقان لطب الأسنان'), findsNothing);
  });

  testWidgets('with no specialty the line goes instead of the centre name', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.locale.setLocale(const Locale('ar'));
    await harness.signIn();
    final view = AppointmentView(
      appointment: Appointment.fromJson(FakeBackend().appointment()),
      providerName: 'مركز إتقان لطب الأسنان',
      doctorName: 'د. بيير إيهاب',
      serviceName: 'كشف',
    );
    await tester.pumpWidget(
      harness.screen(
        Scaffold(body: NextAppointmentCard(view: view, onOpen: () {})),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('مركز إتقان لطب الأسنان'), findsNothing);
    expect(find.text('د. بيير إيهاب'), findsOneWidget);
  });
}
