import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/features/appointments/models/queue_place.dart';
import 'package:clinicflow/features/home/ui/queue_strip.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// What the queue card says, in each of the three written sets.
///
/// The API answers with numbers and a basis; these are the words the patient
/// reads. A wait the API could not stand behind is said in words, never as a
/// number the app invented.
void main() {
  const L10n ar = L10n(Locale('ar'));
  const L10n en = L10n(Locale('en'));

  test('a place in the queue and a wait', () {
    const QueuePlace place = QueuePlace(
      state: 'waiting',
      position: 2,
      waitingAhead: 1,
      estimatedMinutes: 30,
      basis: 'known',
    );

    expect(queueLine(ar, place), contains('٢'));
    expect(queueLine(ar, place), contains('٣٠'));
    expect(queueLine(en, place), contains('2'));
    expect(queueLine(en, place), contains('30'));
  });

  test('a wait nobody can stand behind is said in words', () {
    const QueuePlace place = QueuePlace(
      state: 'waiting',
      position: 1,
      waitingAhead: 0,
      basis: 'unknown',
    );

    expect(queueLine(ar, place), contains(ar.t('queue.unknown')));
    expect(queueLine(en, place), contains(en.t('queue.unknown')));
  });

  test('with the doctor, the card says it is his turn', () {
    const QueuePlace place = QueuePlace(state: 'with_doctor', position: 1);

    expect(queueLine(ar, place), ar.t('queue.now'));
    expect(queueLine(en, place), en.t('queue.now'));
  });

  test('a visit that is not in the building is not shown at all', () {
    const QueuePlace notYet = QueuePlace(state: 'not_waiting');
    const QueuePlace over = QueuePlace(state: 'finished');

    expect(notYet.isVisible, isFalse);
    expect(over.isVisible, isFalse);
  });
}
