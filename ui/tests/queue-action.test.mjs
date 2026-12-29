import assert from 'node:assert/strict';
import { test } from 'node:test';

import { QUEUE_ACTION_LABEL, queueAction } from '../src/lib/queue-action.js';

test('a visit the API may start offers the start', () => {
  assert.equal(queueAction({ status: 'checked_in', canStart: true, paymentState: 'paid' }), 'start');
});

test('a patient who arrived and has not paid waits for the collection', () => {
  assert.equal(queueAction({ status: 'checked_in', canStart: false, paymentState: 'unpaid' }), 'awaiting_payment');
});

test('a settled visit with nothing owed says nothing to do', () => {
  assert.equal(queueAction({ status: 'checked_in', canStart: false, paymentState: 'paid', dueMinor: 0 }), 'none');
  assert.equal(queueAction({ status: 'checked_in', canStart: false, paymentState: 'void' }), 'none');
});

test('the desk reads the remainder: money still owed is a visit not yet collected', () => {
  assert.equal(queueAction({ status: 'checked_in', canStart: false, dueMinor: 30000 }), 'awaiting_payment');
});

test('a zero remainder is not evidence of payment', () => {
  // Paid, voided and never billed all read as zero, so zero alone cannot say "collected"
  // and must not be turned into a reason either.
  assert.equal(queueAction({ status: 'checked_in', canStart: false, paymentState: null, dueMinor: 0 }), 'none');
  assert.equal(queueAction({ status: 'checked_in', canStart: false, dueMinor: null }), 'none');
});

test('only a waiting visit carries the collection line', () => {
  assert.equal(queueAction({ status: 'confirmed', canStart: false, paymentState: 'unpaid' }), 'none');
  assert.equal(queueAction({ status: 'in_progress', canStart: false, paymentState: 'unpaid' }), 'none');
});

test('every answer has its words', () => {
  assert.equal(QUEUE_ACTION_LABEL.start, 'بدء الزيارة');
  assert.equal(QUEUE_ACTION_LABEL.awaiting_payment, 'بانتظار التحصيل');
  assert.equal(QUEUE_ACTION_LABEL.none, '—');
});
