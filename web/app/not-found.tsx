import Link from "next/link";

import { translator } from "@/lib/i18n";
import { readPrefs } from "@/lib/prefs";

import { buttonClass } from "@/components/ui";

export default async function NotFound() {
  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <main className="grid min-h-dvh place-items-center bg-canvas p-6">
      <div className="w-full max-w-md rounded-card border border-line bg-surface p-8 text-center shadow-card">
        <p className="text-5xl font-bold text-brand">404</p>
        <h1 className="mt-3 text-lg font-semibold">{t("error.notFoundTitle")}</h1>
        <p className="mt-1 text-sm text-ink-soft">{t("error.notFoundHint")}</p>
        <Link href="/app" className={buttonClass("primary") + " mt-5"}>
          {t("error.backToWork")}
        </Link>
      </div>
    </main>
  );
}
