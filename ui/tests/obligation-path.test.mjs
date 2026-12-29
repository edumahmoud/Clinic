import assert from 'node:assert/strict';
import { test } from 'node:test';

import { obligationPath } from '../src/lib/obligation-path.js';

test('the visit branch travels with the obligation read', () => {
  // A grant made for one branch is a grant for that branch: the route answers
  // branch_scope_required without it, and the sheet then reads "nothing owed".
  assert.equal(
    obligationPath('p1', 'a1', 'b1'),
    'providers/p1/appointments/a1/obligation?branch_id=b1',
  );
});

test('a provider-wide visit asks without a branch', () => {
  assert.equal(obligationPath('p1', 'a1'), 'providers/p1/appointments/a1/obligation');
  assert.equal(obligationPath('p1', 'a1', ''), 'providers/p1/appointments/a1/obligation');
});
