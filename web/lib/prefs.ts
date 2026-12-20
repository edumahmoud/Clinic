import { cookies } from "next/headers";

import { ACCENT_COOKIE, LOCALE_COOKIE, THEME_COOKIE, isAccent, type Prefs } from "./cookies";
import { DEFAULT_LOCALE, isLocale } from "./i18n";

export * from "./cookies";

export async function readPrefs(): Promise<Prefs> {
  const jar = await cookies();
  const locale = jar.get(LOCALE_COOKIE)?.value;
  const theme = jar.get(THEME_COOKIE)?.value;
  const accent = jar.get(ACCENT_COOKIE)?.value;

  return {
    locale: isLocale(locale) ? locale : DEFAULT_LOCALE,
    theme: theme === "dark" ? "dark" : "light",
    accent: isAccent(accent) ? accent : "brand",
  };
}
