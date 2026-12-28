import assert from 'node:assert/strict';
import { test } from 'node:test';

import { recordsScope, writesThisVisit } from '../src/lib/records-scope.js';

const visits = [
  { id: 'v-1', doctorId: 'd-1' },
  { id: 'v-2', doctorId: 'd-2' },
];

test('a doctor sees only their own visits', () => {
  assert.deepEqual(recordsScope(visits, 'd-1').map((row) => row.id), ['v-1']);
});

test('another doctor\'s visit is not in the list at all', () => {
  assert.equal(recordsScope(visits, 'd-1').some((row) => row.id === 'v-2'), false);
});

test('a member with no doctor profile keeps the whole day', () => {
  assert.deepEqual(recordsScope(visits, null).map((row) => row.id), ['v-1', 'v-2']);
});

test('the note is written on your own visit only', () => {
  assert.equal(writesThisVisit({ doctorId: 'd-1' }, 'd-1'), true);
  assert.equal(writesThisVisit({ doctorId: 'd-2' }, 'd-1'), false);
  assert.equal(writesThisVisit(undefined, 'd-1'), false);
  assert.equal(writesThisVisit({ doctorId: 'd-1' }, null), false);
});
