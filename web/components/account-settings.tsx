"use client";

import clsx from "clsx";
import { Check, Moon, Palette, Sun } from "lucide-react";
import { useRouter } from "next/navigation";
import { useTransition } from "react";

import { ACCENT_COOKIE, LOCALE_COOKIE, THEME_COOKIE, type Accent, type Prefs, type Theme } from "@/lib/cookies";
import { LOCALE_LABELS, LOCALES, translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Card } from "./ui";

const ACCENTS: Accent[] = ["brand", "teal", "lime", "peach", "ink"];

const ACCENT_SWATCH: Record<Accent, string> = {
  brand: "#c9452f",
  teal: "#0e7c70",
  lime: "#5c7a16",
  peach: "#b4651b",
  ink: "#26333c",
};

function setCookie(name: string, value: string) {
  document.cookie = `${name}=${value}; path=/; max-age=31536000; samesite=lax`;
}

/** The account's own preferences: the language every screen speaks, and how it looks.
 *
 * The language is a cookie so the server renders the right direction on the first
 * byte instead of flashing the wrong one. */
export function AccountSettings({ prefs }: { prefs: Prefs }) {
  const t = translator(prefs.locale);
  const router = useRouter();
  const [pending, startTransition] = useTransition();

  function choose(name: string, value: string) {
    setCookie(name, value);

    startTransition(() => {
      router.refresh();
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      <Card className="p-5">
        <h2 className="text-base font-semibold">{t("account.language")}</h2>
        <p className="mt-1 text-sm text-ink-soft">{t("account.languageHint")}</p>

        <div className="mt-3 grid gap-2 sm:grid-cols-3">
          {LOCALES.map((code) => {
            const active = prefs.locale === code;

            return (
              <button
                key={code}
                type="button"
                onClick={() => choose(LOCALE_COOKIE, code)}
                aria-pressed={active}
                lang={code}
                dir={code === "en" ? "ltr" : "rtl"}
                className={clsx(
                  "flex items-center justify-between gap-2 rounded-field border px-3 py-2.5 text-sm",
                  active ? "border-brand bg-brand-tint font-semibold text-brand" : "border-line hover:bg-line-soft",
                )}
              >
                <span>{LOCALE_LABELS[code]}</span>
                {active ? <Check size={16} aria-hidden="true" /> : null}
              </button>
            );
          })}
        </div>
      </Card>

      <Card className="p-5">
        <h2 className="flex items-center gap-2 text-base font-semibold">
          <Palette size={18} aria-hidden="true" /> {t("account.appearance")}
        </h2>

        <p className="mb-2 mt-3 text-xs font-semibold text-ink-muted">{t("account.theme")}</p>
        <div className="flex gap-2">
          {(["light", "dark"] as Theme[]).map((theme) => (
            <button
              key={theme}
              type="button"
              onClick={() => choose(THEME_COOKIE, theme)}
              aria-pressed={prefs.theme === theme}
              className={clsx(
                "flex flex-1 items-center justify-center gap-1.5 rounded-field border px-2 py-2 text-sm",
                prefs.theme === theme ? "border-brand bg-brand-tint text-brand" : "border-line",
              )}
            >
              {theme === "light" ? <Sun size={15} aria-hidden="true" /> : <Moon size={15} aria-hidden="true" />}
              {theme === "light" ? t("shell.themeLight") : t("shell.themeDark")}
            </button>
          ))}
        </div>

        <p className="mb-2 mt-4 text-xs font-semibold text-ink-muted">{t("account.accent")}</p>
        <div className="flex flex-wrap gap-2">
          {ACCENTS.map((accent) => (
            <button
              key={accent}
              type="button"
              onClick={() => choose(ACCENT_COOKIE, accent)}
              aria-pressed={prefs.accent === accent}
              aria-label={t(`accent.${accent}` as MessageKey)}
              title={t(`accent.${accent}` as MessageKey)}
              style={{ backgroundColor: ACCENT_SWATCH[accent] }}
              className={clsx(
                "size-8 rounded-field border-2",
                prefs.accent === accent ? "border-ink" : "border-transparent",
              )}
            />
          ))}
        </div>
      </Card>
    </div>
  );
}
