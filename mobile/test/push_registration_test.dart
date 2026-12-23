import 'package:clinicflow/features/appointments/data/notifications_repository.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The phone's own notifications, from the app's side of the wire.
///
/// What Firebase itself does is not tested here: a widget test has no Play
/// services and no project, and a platform channel that never answers would
/// hang the suite rather than prove anything. What is held is the contract with
/// the API - which phone is registered, and how it is taken back.
void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('the token is registered against the signed-in account', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    await NotificationsRepository(
      harness.api,
    ).registerDeviceToken('fcm-token-abc');

    expect(backend.deviceTokens, <String>['fcm-token-abc']);
    expect(
      backend.requestedPaths,
      contains('POST /api/v1/me/device-tokens'),
    );
  });

  testWidgets('leaving the account takes the phone off the API', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    await NotificationsRepository(
      harness.api,
    ).forgetDeviceToken('fcm-token-abc');

    expect(backend.forgottenDeviceTokens, <String>['fcm-token-abc']);
    expect(
      backend.requestedPaths,
      contains('DELETE /api/v1/me/device-tokens'),
    );
  });
}
