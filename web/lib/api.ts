import { cookies } from 'next/headers';

export const SESSION_COOKIE = 'cf_session';

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly body: unknown,
  ) {
    super(`API responded ${status}`);
  }
}

function baseUrl(): string {
  const url = process.env.API_BASE_URL;

  if (url === undefined || url === '') {
    throw new Error('API_BASE_URL is not configured.');
  }

  return url.replace(/\/$/, '');
}

/**
 * Server-side call to the Laravel API, carrying the bearer token from the
 * httpOnly cookie. The browser never sees the token: every read goes through a
 * server component or a route handler.
 */
export async function apiFetch<T>(
  path: string,
  init: RequestInit = {},
  tokenOverride?: string,
): Promise<T> {
  const cookieStore = await cookies();
  const token = tokenOverride ?? cookieStore.get(SESSION_COOKIE)?.value;

  const response = await fetch(`${baseUrl()}${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token === undefined ? {} : { Authorization: `Bearer ${token}` }),
      ...(init.headers ?? {}),
    },
    cache: 'no-store',
  });

  const text = await response.text();
  const body: unknown = text === '' ? null : JSON.parse(text);

  if (!response.ok) {
    throw new ApiError(response.status, body);
  }

  return body as T;
}

export async function hasSession(): Promise<boolean> {
  const cookieStore = await cookies();

  return cookieStore.get(SESSION_COOKIE) !== undefined;
}
