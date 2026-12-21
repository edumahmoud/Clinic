import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/appointments/data/appointment_view.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

AppointmentView _view({String? service, String? specialty, String? doctor}) {
  final backend = FakeBackend();
  final Appointment appointment = Appointment.fromJson(backend.appointment());
  return AppointmentView(
    appointment: appointment,
    doctorName: doctor ?? 'د. منى فؤاد',
    serviceName: service,
    doctorSpecialty: specialty,
  );
}

/// The card says what the visit is for, in the centre's own words, on the line
/// the specialty already had - so it grows by nothing.
void main() {
  tearDown(() => AppConfig.overrideCenter());

  testWidgets('the card carries the service the visit was booked for', (
    tester,
  ) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          body: SingleChildScrollView(
            child: NextAppointmentCard(
              view: _view(service: 'كشف أول', specialty: 'تقويم أسنان'),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('تقويم أسنان · كشف أول'), findsOneWidget);
  });

  testWidgets('a visit with no service says nothing extra', (tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          body: SingleChildScrollView(
            child: NextAppointmentCard(view: _view(specialty: 'تقويم أسنان')),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // The specialty alone, no separator and no placeholder.
    expect(find.text('تقويم أسنان'), findsOneWidget);
    expect(find.textContaining('تقويم أسنان ·'), findsNothing);
  });
}
