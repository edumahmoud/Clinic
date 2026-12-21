import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/appointments/ui/booking_details_page.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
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

/// «التفاصيل» on the next-appointment card is about that one visit. It opened
/// the bookings list instead, so the patient had to find the same card again
/// in a list he had just been sent away from.
void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('the details action opens that visit, not the bookings list', (
    tester,
  ) async {
    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend());
    await harness.signIn();

    bool openedBookings = false;
    await tester.pumpWidget(
      harness.screen(
        CenterHome(onOpenBookings: () => openedBookings = true),
      ),
    );
    await settle(tester);

    expect(find.text('التفاصيل'), findsOneWidget);
    await tester.tap(find.text('التفاصيل'));
    await settle(tester);

    // The visit's own page, for the visit on the card.
    final BookingDetailsPage page = tester.widget<BookingDetailsPage>(
      find.byType(BookingDetailsPage),
    );
    expect(page.appointmentId, 'appt1');
    // And the list is not what was opened.
    expect(openedBookings, isFalse);
  });
}
