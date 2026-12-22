/**
 * An address the browser may actually load.
 *
 * The API answers with addresses of its own: some relative (`/api/v1/services/x/photo`),
 * some absolute, because a route name is rendered into a full URL (`https://api…/api/v1/…`).
 * The browser talks to this app's origin only, so every picture is drawn through the proxy
 * that carries the session. Pasting an absolute address behind the proxy prefix produced
 * `/api/proxyhttps://…`, which loads nothing - that is why a service with a picture showed
 * a broken image while a service without one showed its placeholder.
 */

/**
 * @param {string | null | undefined} url an address as the API sent it
 * @returns {string | null} the same resource, on this origin, or null when there is none
 */
export function proxied(url) {
  if (url === null || url === undefined) return null;

  const raw = String(url).trim();

  if (raw === '') return null;

  // Already drawn through this app's own proxy: asking again would put the prefix on
  // the prefix - `/api/proxy/api/proxy/...` - and the browser would ask for a route
  // that does not exist. A picture that is already loadable is left exactly as it is.
  if (raw.startsWith('/api/proxy/')) return raw;

  // Already on this origin: only the API's own prefix has to go.
  if (raw.startsWith('/')) return `/api/proxy${raw.replace(/^\/api\/v1/, '')}`;

  try {
    const parsed = new URL(raw);
    const path = `${parsed.pathname.replace(/^\/api\/v1/, '')}${parsed.search}`;

    return `/api/proxy${path}`;
  } catch {
    return raw;
  }
}
