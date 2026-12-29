import assert from 'node:assert/strict';
import { test } from 'node:test';

import { countByDay } from '../src/lib/week-counts.js';

test('the week counts the appointments on the day each one falls on', () => {
  const visits = [
    { date: '2026-12-28' },
    { date: '2026-12-28' },
    { date: '2026-12-29' },
  ];

  assert.deepEqual(countByDay(visits), { '2026-12-28': 2, '2026-12-29': 1 });
});

test('a day with no appointment is absent, not zero', () => {
  assert.deepEqual(countByDay([{ date: '2026-12-29' }]), { '2026-12-29': 1 });
});

test('a row with no usable day is left out instead of counted under an empty key', () => {
  assert.deepEqual(countByDay([{ date: '' }, {}, { date: '2026-12-29' }]), { '2026-12-29': 1 });
});

test('a timestamp is counted on its own day', () => {
  assert.deepEqual(countByDay([{ date: '2026-12-29 11:00:00' }]), { '2026-12-29': 1 });
});
