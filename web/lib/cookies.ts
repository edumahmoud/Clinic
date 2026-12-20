/** Cookie names and the small unions they hold.
 *
 * Kept apart from `prefs.ts` because this module is imported by client components and
 * the middleware, neither of which may pull in `next/headers`. */

export const TOKEN_COOKIE = "cf_token";
export const LOCALE_COOKIE = "cf_locale";
export const THEME_COOKIE = "cf_theme";
export const ACCENT_COOKIE = "cf_accent";

export const COOKIE_MAX_AGE = 60 * 60 * 24 * 365;

export const ACCENTS = ["brand", "teal", "lime", "peach", "ink"] as const;

export type Accent = (typeof ACCENTS)[number];
export type Theme = "light" | "dark";

export type Prefs = {
  locale: "ar" | "ar-EG" | "en";
  theme: Theme;
  accent: Accent;
};

export function isAccent(value: string | undefined | null): value is Accent {
  return value !== undefined && value !== null && (ACCENTS as readonly string[]).includes(value);
}
