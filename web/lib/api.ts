/** The one door to the Laravel API.
 *
 * The browser never calls the API: every request below runs on this app's server, so
 * the API needs no CORS entry and the bearer token never leaves an httpOnly cookie.
 */

export const API_BASE = (process.env.API_BASE_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "");

export type ApiFailure = {
  ok: false;
  status: number;
  errors?: Record<string, string[]>;
  reason?: string;
  message?: string;
};

export type ApiSuccess<T> = { ok: true; status: number; data: T };

export type ApiResult<T> = ApiSuccess<T> | ApiFailure;

export type ApiRequest = {
  method?: "GET" | "POST" | "PATCH" | "PUT" | "DELETE";
  body?: unknown;
  token?: string | null;
  query?: Record<string, string | number | boolean | undefined>;
  form?: FormData;
  /** Extra request headers, such as the booking idempotency key. */
  headers?: Record<string, string>;
};

function withQuery(path: string, query?: ApiRequest["query"]): string {
  if (query === undefined) {
    return path;
  }

  const search = new URLSearchParams();

  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined) {
      search.set(key, String(value));
    }
  }

  const encoded = search.toString();

  return encoded === "" ? path : `${path}?${encoded}`;
}

export async function apiFetch<T>(path: string, request: ApiRequest = {}): Promise<ApiResult<T>> {
  const headers: Record<string, string> = { Accept: "application/json", ...(request.headers ?? {}) };
  const init: RequestInit = { method: request.method ?? "GET", cache: "no-store", headers };

  if (request.form !== undefined) {
    // A browser sets the multipart boundary itself; naming the type here would break it.
    init.body = request.form;
  } else if (request.body !== undefined) {
    headers["Content-Type"] = "application/json";
    init.body = JSON.stringify(request.body);
  }

  if (request.token) {
    headers.Authorization = `Bearer ${request.token}`;
  }

  let response: Response;

  try {
    response = await fetch(`${API_BASE}${withQuery(path, request.query)}`, init);
  } catch {
    return { ok: false, status: 0, message: "unreachable" };
  }

  const text = await response.text();
  let payload: unknown = null;

  if (text !== "") {
    try {
      payload = JSON.parse(text);
    } catch {
      payload = null;
    }
  }

  if (response.ok) {
    return { ok: true, status: response.status, data: payload as T };
  }

  const body = (payload ?? {}) as { errors?: Record<string, string[]>; reason?: string; message?: string };

  return {
    ok: false,
    status: response.status,
    errors: body.errors,
    reason: body.reason,
    message: body.message,
  };
}

/** The first message the API attached to a field, if it attached one. */
export function fieldError(failure: ApiFailure, field: string): string | undefined {
  return failure.errors?.[field]?.[0];
}
