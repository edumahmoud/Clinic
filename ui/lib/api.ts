import { cookies } from 'next/headers';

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
export const api = async <T>(path: string, init?: RequestInit): Promise<T> => {
  const cookie = (await cookies()).toString();
  // Server-side the UI talks to Laravel directly, with the caller's cookie; the browser
  // goes through the same-origin rewrite instead.
  const base = process.env.API_BASE_URL ?? 'http://127.0.0.1:8000';

  const response = await fetch(`${base}/api/v1${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      ...(cookie === '' ? {} : { cookie }),
      ...(init?.headers ?? {}),
    },
    cache: 'no-store',
  });

  if (!response.ok) {
    throw new ApiError(response.status, await response.text());
  }

  return (await response.json()) as T;
};
