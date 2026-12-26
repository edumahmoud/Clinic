/**
 * What a section already asked for, kept for a moment.
 *
 * Every screen in the console reads its own lists when it mounts, and mounting happens
 * again every time a person moves from one section to another. Without this, going back
 * to a section he was reading ten seconds ago re-asks the API for the same rows and shows
 * him an empty table until they arrive - which is what "it feels heavy when I move
 * between sections" looks like from the inside.
 *
 * One minute, in memory, per signed-in tab. A write clears the lot: a list that is one
 * action out of date is worse than a list that is a second slow, and the console is small
 * enough that dropping everything is cheaper than deciding what to drop.
 */
const TTL_MS = 60_000;

interface Entry {
  at: number;
  value: unknown;
}

const entries = new Map<string, Entry>();
const inFlight = new Map<string, Promise<unknown>>();

export const readThrough = async <T,>(
  path: string,
  load: () => Promise<T>,
  options?: { fresh?: boolean },
): Promise<T> => {
  const fresh = options?.fresh === true;

  if (!fresh) {
    const hit = entries.get(path);

    if (hit !== undefined && Date.now() - hit.at < TTL_MS) return hit.value as T;

    // Two screens asking the same question at the same moment share one request: a
    // sidebar that opens a section twice must not fetch its list twice.
    const pending = inFlight.get(path);

    if (pending !== undefined) return (await pending) as T;
  }

  const request = load();
  inFlight.set(path, request);

  try {
    const value = await request;
    entries.set(path, { at: Date.now(), value });

    return value;
  } finally {
    inFlight.delete(path);
  }
};

export const forgetReads = (): void => {
  entries.clear();
};
