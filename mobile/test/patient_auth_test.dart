import 'package:clinicflow/core/net/api_exception.dart';
import 'package:clinicflow/features/auth/data/session_controller.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The two doors a patient actually uses: creating an account with a name, a
/// number and a password, and signing in with that number and password.
void main() {
  test('registering sends the name, the number and the password and signs in',
      () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedOut();

    await harness.session.register(
      name: 'Nour Hassan',
      phone: '+201111222333',
      password: 'a long enough password',
    );

    expect(harness.session.status, SessionStatus.signedIn);
    expect(backend.registeredName, 'Nour Hassan');
    expect(backend.registeredPhone, '+201111222333');
    expect(harness.session.token, isNotNull);
  });

  test('a number that already has an account is refused, not silently accepted',
      () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedOut();

    await expectLater(
      harness.session.register(
        name: 'Nour Hassan',
        phone: '+201000000000',
        password: 'a long enough password',
      ),
      throwsA(isA<ApiException>()),
    );
    expect(harness.session.status, SessionStatus.signedOut);
  });

  test('the number and the password open the app', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedOut();

    await harness.session.signInWithPassword(
      phone: '+201555614624',
      password: 'password1234',
    );

    expect(harness.session.status, SessionStatus.signedIn);
    expect(harness.session.user?.phone, '+201555614624');
  });

  test('a wrong password leaves the session signed out', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signedOut();

    await expectLater(
      harness.session.signInWithPassword(
        phone: '+201555614624',
        password: 'wrong password',
      ),
      throwsA(isA<ApiException>()),
    );
    expect(harness.session.status, SessionStatus.signedOut);
  });
}
