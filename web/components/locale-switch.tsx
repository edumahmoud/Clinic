"use client";

import { useRouter } from "next/navigation";
import { useTransition } from "react";

import { LOCALE_LABELS, LOCALES, type Locale } from "@/lib/i18n";
import { LOCALE_COOKIE } from "@/lib/cookies";

/** The language the screens speak. The choice is a cookie so the server renders the
 * right direction on the first byte, not after a flash of the wrong one. */
export function LocaleSwitch({ locale }: { locale: Locale }) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();

  function choose(next: Locale) {
    document.cookie = `${LOCALE_COOKIE}=${next}; path=/; max-age=31536000; samesite=lax`;

    startTransition(() => {
      router.refresh();
    });
  }

  return (
    <div
      className="flex overflow-hidden rounded-field border border-line text-sm"
      role="group"
      aria-label="Language"
      aria-busy={pending}
    >
      {LOCALES.map((code) => (
        <button
          key={code}
          type="button"
          onClick={() => choose(code)}
          aria-pressed={locale === code}
          className={
            locale === code
              ? "bg-brand-tint px-2.5 py-1.5 font-semibold text-brand"
              : "px-2.5 py-1.5 text-ink-muted hover:bg-line-soft"
          }
        >
          {LOCALE_LABELS[code]}
        </button>
      ))}
    </div>
  );
}
