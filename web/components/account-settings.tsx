"use client";

import clsx from "clsx";
import { Check, Moon, Palette, Sun } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { savePreferences } from "@/lib/actions/preferences";
import { ACCENTS, type Accent, type Prefs, type Theme } from "@/lib/cookies";
import { LOCALE_LABELS, LOCALES, translator, type MessageKey } from "@/lib/i18n";

import { Alert, Card } from "./ui";

const ACCENT_SWATCH: Record<Accent, string> = {
  brand: "#c9452f",
  teal: "#0e7c70",
  lime: "#5c7a16",
  peach: "#b4651b",
  ink: "#26333c",
};

/** Preferences are shared across sessions of this account, not across accounts on this device. */
export function AccountSettings({ prefs }: { prefs: Prefs }) {
  const t = translator(prefs.locale);
  const router = useRouter();
  const [pending, startTransition] = useTransition();
  const [error, setError] = useState(false);

  function choose(changes: Partial<Prefs>) {
    startTransition(async () => {
      setError(false);
      try {
        if (await savePreferences(changes)) {
          router.refresh();
        } else {
          setError(true);
        }
      } catch {
        setError(true);
      }
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error ? <Alert tone="danger">{t("error.failed")}</Alert> : null}
      <Card className="p-5">
        <h2 className="text-base font-semibold">{t("account.language")}</h2>
        <p className="mt-1 text-sm text-ink-soft">{t("account.languageHint")}</p>

        <div className="mt-3 grid gap-2 sm:grid-cols-2">
          {LOCALES.map((code) => {
            const active = prefs.locale === code;

            return (
              <button
                key={code}
                type="button"
                onClick={() => choose({ locale: code })}
                disabled={pending}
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
              onClick={() => choose({ theme })}
              disabled={pending}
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
              onClick={() => choose({ accent })}
              disabled={pending}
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
