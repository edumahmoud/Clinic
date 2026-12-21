import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { tokenFromCookies } from '@/lib/session';

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly body: string,
  ) {
    super(`api ${status}`);
  }
}

/**
 * One door to the API, on this origin.
 *
 * The rewrite in next.config.ts sends /api/v1 to Laravel, so the browser needs no
 * second host and the session cookie is first-party. A failed call throws: a screen
 * shows the failure and a retry, never an empty state that pretends there is nothing.
 */
/**
 * A captured answer, for a machine that cannot reach the API.
 *
 * Development only, and off unless CLINIC_FIXTURES names a directory: the file is the
 * response body the API really sent, so a screen can be reviewed against real rows
 * without pretending the API answered. Nothing here is used when the variable is unset.
 */
const fixture = async <T>(path: string): Promise<T | undefined> => {
  const directory = process.env.CLINIC_FIXTURES;

  if (directory === undefined || directory === '') return undefined;

  const slugOf = (value: string): string =>
    value.replace(/^\//, '').replace(/[^a-zA-Z0-9]+/g, '_').replace(/_+$/, '');

  // A capture of this exact request first, then one of the same route without its query:
  // a day's visits and a month's are different answers, and both are worth keeping.
  for (const candidate of [slugOf(path), slugOf(path.split('?')[0])]) {
    try {
      const raw = await readFile(join(directory, `${candidate}.json`), 'utf8');
      const parsed = JSON.parse(raw) as { body?: unknown; status?: number };

      if (parsed.status !== undefined && parsed.status >= 400) continue;

      return (parsed.body ?? parsed) as T;
    } catch {
      continue;
    }
  }

  return undefined;
};

export const api = async <T>(path: string, init?: RequestInit): Promise<T> => {
  const captured = init === undefined ? await fixture<T>(path) : undefined;

  if (captured !== undefined) return captured;

  const token = await tokenFromCookies();
  // Server-side the UI talks to Laravel directly, with the caller's credential as a
  // bearer; the browser goes through the same-origin rewrite instead.
  const base = process.env.API_BASE_URL ?? 'http://127.0.0.1:8000';

  const response = await fetch(`${base}/api/v1${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      ...(token === null ? {} : { authorization: `Bearer ${token}` }),
      ...(init?.headers ?? {}),
    },
    cache: 'no-store',
  });

  if (!response.ok) {
    throw new ApiError(response.status, await response.text());
  }

  return (await response.json()) as T;
};
