import { isAccent, type Prefs } from "./cookies";
import { DEFAULT_LOCALE, isLocale } from "./i18n";
import { readSession } from "./session";

export * from "./cookies";

/** Signed-out screens use defaults. A browser never supplies another account's preferences. */
export async function readPrefs(): Promise<Prefs> {
  const session = await readSession();
  const saved = session.kind === "ready" ? session.user.preferences : undefined;

  return {
    locale: isLocale(saved?.locale) ? saved.locale : DEFAULT_LOCALE,
    theme: saved?.theme === "dark" ? "dark" : "light",
    accent: isAccent(saved?.accent) ? saved.accent : "brand",
  };
}
