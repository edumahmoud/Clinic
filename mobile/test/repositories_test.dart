import 'package:clinicflow/core/net/api_exception.dart';
import 'package:clinicflow/features/appointments/data/appointments_repository.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

void main() {
  test('the clinic list is cached and served when the network dies', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final online = await harness.marketplace.providers();
    expect(online.value, hasLength(2));
    expect(online.isStale, isFalse);

    backend.offline = true;
    final offline = await harness.marketplace.providers();
    expect(offline.value, hasLength(2));
    expect(offline.isStale, isTrue);
    expect(offline.storedAt, isNotNull);
  });

  test('a search filters the answer without a second request', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final result = await harness.marketplace.providers(search: 'nile');
    expect(result.value, hasLength(1));
    expect(result.value.single.displayName, 'Nile Clinic');
  });

  test('availability is never served from the cache', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    await harness.marketplace.availability('off1');
    backend.offline = true;

    await expectLater(
      harness.marketplace.availability('off1'),
      throwsA(isA<ApiException>().having((ApiException e) => e.isNetwork, 'isNetwork', isTrue)),
    );
  });

  test('a booking sends one idempotency key per attempt', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final keys = IdempotencyKeys();
    final key = keys.next();
    final outcome = await harness.appointments.book(
      slotId: 'slot-0',
      patientId: 'p1',
      idempotencyKey: key,
    );

    expect(outcome.status, 'confirmed');
    expect(outcome.appointmentId, 'appt1');
    expect(backend.idempotencyKeys, <String>[key]);
    expect(keys.next(), isNot(key));
  });

  test('a missing clinical note is null, not an error', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    expect(await harness.appointments.record('appt1'), isNull);
    final past = await harness.appointments.record('appt-past');
    expect(past, isNotNull);
    expect(past!.corrections, 1);
  });

  test('upcoming and past are two different questions', () async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final upcoming = await harness.appointments.list();
    final past = await harness.appointments.list(past: true);

    expect(upcoming.value.single.id, 'appt1');
    expect(past.value.single.id, 'appt-past');
  });
}
