import type { Metadata } from "next";

import { translator, type MessageKey } from "./i18n";
import { readPrefs } from "./prefs";

/** The page title in the reader's own language.
 *
 * A static `metadata` object is frozen in one language, so every screen names itself
 * through this instead. */
export async function pageMetadata(key: MessageKey): Promise<Metadata> {
  const { locale } = await readPrefs();

  return { title: translator(locale)(key) };
}
