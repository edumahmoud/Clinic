import assert from 'node:assert/strict';
import { test } from 'node:test';

import { activeHref } from '../src/lib/nav-active.js';

const hrefs = ['/app', '/app/appointments', '/app/appointments/waiting', '/app/patients'];

test('a page inside a section lights the page, not the section', () => {
  assert.equal(activeHref('/app/appointments/waiting', hrefs), '/app/appointments/waiting');
});

test('the section itself lights the section', () => {
  assert.equal(activeHref('/app/appointments', hrefs), '/app/appointments');
});

test('home is its own address, not every address', () => {
  assert.equal(activeHref('/app', hrefs), '/app');
  assert.equal(activeHref('/app/patients', hrefs), '/app/patients');
});

test('a neighbour that merely shares letters is not a match', () => {
  assert.equal(activeHref('/app/appointmentsx', hrefs), null);
});

test('an address no row owns lights nothing', () => {
  assert.equal(activeHref('/app/unknown', hrefs), null);
});
