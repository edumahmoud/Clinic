"use client";

import { BellRing, Trash2 } from "lucide-react";
import { useState, useTransition } from "react";

import { saveReminderHours } from "@/lib/actions/provider";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

/** The hours the centre gets before a visit. `null` in the column means the default pair. */
const DEFAULT_HOURS = [24, 2];

export function ReminderSettings({ provider, locale, hours }: { provider: string; locale: Locale; hours: number[] }) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [saved, setSaved] = useState<number[] | null>(null);
  const [entry, setEntry] = useState("");
  const [error, setError] = useState<string | null>(null);

  const current = saved ?? hours;
  const shown = current.length === 0 ? DEFAULT_HOURS : current;
  const isDefault = current.length === 0;

  function write(next: number[]) {
    start(async () => {
      const result = await saveReminderHours(provider, next);

      if (!result.ok) {
        setError(t(`error.${result.message ?? "failed"}` as MessageKey) === `error.${result.message ?? "failed"}` ? t("error.failed") : t(`error.${result.message ?? "failed"}` as MessageKey));

        return;
      }

      setError(null);
      setSaved(result.hours ?? next);
    });
  }

  function add() {
    const value = Number.parseInt(entry.replace(/[^\d]/g, ""), 10);

    if (!Number.isFinite(value) || value < 1 || value > 720) {
      setError(t("reminders.invalid"));

      return;
    }

    if (shown.includes(value)) {
      setError(t("reminders.duplicate"));

      return;
    }

    setEntry("");
    write([...shown, value].sort((left, right) => right - left));
  }

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <Card className="p-5">
        <h2 className="flex items-center gap-2 text-base font-semibold">
          <BellRing size={18} aria-hidden="true" /> {t("reminders.list")}
        </h2>

        <p className="mt-1 text-sm text-ink-soft">
          {isDefault ? t("reminders.defaultSentence") : t("reminders.sentence")}
        </p>

        <ul className="mt-3 flex flex-col gap-1.5">
          {shown.map((hour) => (
            <li key={hour} className="flex items-center justify-between gap-3 rounded-field border border-line px-3 py-2">
              <span className="text-sm">
                {t("reminders.hoursBefore", { hours: String(hour) })}
                {isDefault ? <span className="ms-2 text-xs text-ink-muted">{t("reminders.defaultTag")}</span> : null}
              </span>
              <button
                type="button"
                onClick={() => write(shown.filter((value) => value !== hour))}
                disabled={pending}
                aria-label={t("reminders.remove")}
                className="grid size-8 place-items-center rounded-field text-danger hover:bg-danger-tint disabled:opacity-50"
              >
                <Trash2 size={15} aria-hidden="true" />
              </button>
            </li>
          ))}
        </ul>

        <div className="mt-4 flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("reminders.addLabel")}
            <input
              value={entry}
              onChange={(event) => setEntry(event.target.value.replace(/[^\d]/g, ""))}
              onKeyDown={(event) => {
                if (event.key === "Enter") {
                  event.preventDefault();
                  add();
                }
              }}
              inputMode="numeric"
              dir="ltr"
              placeholder="24"
              className={inputClass + " w-28 text-sm"}
            />
          </label>
          <button type="button" className={buttonClass("primary")} onClick={add} disabled={pending}>
            {pending ? t("loading") : t("reminders.add")}
          </button>
        </div>

        <p className="mt-3 text-xs text-ink-muted">{t("reminders.latinHint")}</p>
      </Card>
    </div>
  );
}
