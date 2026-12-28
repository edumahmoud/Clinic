import assert from 'node:assert/strict';
import { test } from 'node:test';

import { recordTarget, recordsScope, writesThisVisit } from '../src/lib/records-scope.js';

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

test('a screen sent to a visit opens that visit', () => {
  const visits = [
    { id: 'v1', doctorId: 'd1' },
    { id: 'v2', doctorId: 'd1' },
  ];

  assert.equal(recordTarget(visits, 'v2'), 'v2');
});

test('a visit this member may not see is not opened', () => {
  const visits = [{ id: 'v1', doctorId: 'd1' }];

  // The id belongs to a colleague's visit, which the scoped list never carried.
  assert.equal(recordTarget(visits, 'v9'), null);
  assert.equal(recordTarget(visits, null), null);
  assert.equal(recordTarget(visits, ''), null);
  assert.equal(recordTarget(undefined, 'v1'), null);
});

test('with nothing asked for, the screen chooses for itself', () => {
  assert.equal(recordTarget([{ id: 'v1' }], undefined), null);
});
