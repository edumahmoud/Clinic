import assert from 'node:assert/strict';
import { test } from 'node:test';

import { afterVerifyTarget } from '../src/lib/after-verify.js';

test('a member of a centre opens the console', () => {
  assert.equal(afterVerifyTarget([{ provider_id: 'p-1' }]), '/app');
});

test('an account with no centre is sent to the setup step', () => {
  assert.equal(afterVerifyTarget([]), '/start');
});

test('a read that failed is not an account without a centre', () => {
  assert.equal(afterVerifyTarget(null), '/start');
});
