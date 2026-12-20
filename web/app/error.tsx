"use client";

import { translator, type Locale } from "@/lib/i18n";

import { buttonClass } from "@/components/ui";

export default function Failed({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  const locale = (document.documentElement.lang === "en" ? "en" : "ar") as Locale;
  const t = translator(locale);

  return (
    <main className="grid min-h-dvh place-items-center bg-canvas p-6">
      <div role="alert" className="w-full max-w-md rounded-card border border-line bg-surface p-8 text-center shadow-card">
        <h1 className="text-lg font-semibold">{t("error.pageTitle")}</h1>
        <p className="mt-1 text-sm text-ink-soft">{t("error.pageHint")}</p>
        {error.digest === undefined ? null : <p className="mt-2 text-xs text-ink-muted ltr-island">{error.digest}</p>}
        <button type="button" onClick={reset} className={buttonClass("primary") + " mt-5"}>
          {t("error.tryAgain")}
        </button>
      </div>
    </main>
  );
}
