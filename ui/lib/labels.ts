import type { Translate } from '@/lib/i18n';

/**
 * A word from the catalogue, or the server's own value when the catalogue has none.
 *
 * Provider types, statuses and slot reasons are free strings on the server side, so a
 * screen that translated only what it recognised would print a key at the reader
 * instead of the word the API actually sent.
 */
export const orRaw = (t: Translate, key: string, raw: string | null | undefined): string => {
  if (raw === null || raw === undefined || raw === '') return '—';

  const label = t(key);

  return label === key ? raw : label;
};
