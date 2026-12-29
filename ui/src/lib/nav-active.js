/**
 * Which sidebar row the current address belongs to.
 *
 * A section and the page inside it share a prefix: `/app/appointments` is the confirmed
 * list, `/app/appointments/waiting` is the queue. A plain prefix test lights both, and the
 * rail then claims the member is in two places at once. The address belongs to the
 * longest href it actually falls under - the page, not its section - and to exactly one.
 *
 * @param {string} pathname the current address, without query or hash
 * @param {string[]} hrefs every row the rail is drawing
 * @returns {string|null} the one href that owns the address, or null when none does
 */
export function activeHref(pathname, hrefs) {
  let active = null;

  for (const href of hrefs) {
    if (typeof href !== 'string' || href === '') continue;

    const owns =
      href === '/app'
        ? pathname === '/app'
        : pathname === href || pathname.startsWith(`${href}/`);

    if (!owns) continue;

    if (active === null || href.length > active.length) active = href;
  }

  return active;
}
