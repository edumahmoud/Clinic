/**
 * A request that hangs is a screen that lies.
 *
 * The console's writes go out as plain `fetch` calls from client components. A browser
 * gives such a request no deadline: a connection the server never answers leaves the
 * promise pending for ever, and the button that was waiting on it stays disabled with
 * nothing said. So every request the console makes gets a deadline here, once, and a
 * request that runs out of time fails like any other failure - the screen shows its
 * error and the person can try again.
 *
 * Installed by the app layout, before any screen mounts. A call that already carries its
 * own signal keeps it: whoever passed a signal decided when that request ends.
 */
export const REQUEST_TIMEOUT_MS = 20_000;

let installed = false;

const deadline = (ms: number): AbortSignal => {
  if (typeof AbortSignal !== "undefined" && typeof AbortSignal.timeout === "function") {
    return AbortSignal.timeout(ms);
  }

  const controller = new AbortController();
  setTimeout(() => controller.abort(new DOMException("timeout", "TimeoutError")), ms);

  return controller.signal;
};

export function installRequestTimeout(ms: number = REQUEST_TIMEOUT_MS): void {
  if (installed || typeof window === "undefined") return;

  installed = true;

  const original = window.fetch.bind(window);

  window.fetch = (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    if (init?.signal !== undefined && init.signal !== null) return original(input, init);

    return original(input, { ...(init ?? {}), signal: deadline(ms) });
  };
}
