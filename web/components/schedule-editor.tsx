"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import type { ActionState } from "@/lib/actions/catalogue";
import { publishSchedule, type RuleInput } from "@/lib/actions/schedule";
import type { PublishedSchedule } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

type Row = {
  weekday: number;
  open: boolean;
  start: string;
  end: string;
  breakStart: string;
  breakEnd: string;
};

function rowsFrom(schedule: PublishedSchedule | null): Row[] {
  const rows: Row[] = [];

  for (let weekday = 0; weekday < 7; weekday += 1) {
    const rule = schedule?.rules.find((item) => item.weekday === weekday) ?? null;

    rows.push({
      weekday,
      open: rule !== null,
      start: rule?.local_start ?? "09:00",
      end: rule?.local_end ?? "17:00",
      breakStart: rule?.break_start ?? "",
      breakEnd: rule?.break_end ?? "",
    });
  }

  return rows;
}

/** The week that is about to be lost, said in the days a person reads. */
function closingDays(published: PublishedSchedule | null, rows: Row[], t: ReturnType<typeof translator>): string[] {
  if (published === null) {
    return [];
  }

  return published.rules
    .filter((rule) => {
      const row = rows.find((item) => item.weekday === rule.weekday);

      return row === undefined || !row.open;
    })
    .map((rule) => t(`schedule.weekdays.${rule.weekday}` as MessageKey));
}

export function ScheduleEditor({
  provider,
  offering,
  published,
  readOnly,
  locale,
}: {
  provider: string;
  offering: string;
  published: PublishedSchedule | null;
  readOnly: boolean;
  locale: Locale;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [rows, setRows] = useState<Row[]>(() => rowsFrom(published));
  const [confirming, setConfirming] = useState(false);
  const [state, setState] = useState<ActionState | null>(null);

  const closing = closingDays(published, rows, t);
  const timezone = published?.timezone ?? "Africa/Cairo";

  function update(weekday: number, patch: Partial<Row>) {
    setRows((current) => current.map((row) => (row.weekday === weekday ? { ...row, ...patch } : row)));
  }

  function publish() {
    const rules: RuleInput[] = rows
      .filter((row) => row.open)
      .map((row) => ({
        weekday: row.weekday,
        local_start: row.start,
        local_end: row.end,
        break_start: row.breakStart === "" ? null : row.breakStart,
        break_end: row.breakEnd === "" ? null : row.breakEnd,
      }));

    start(async () => {
      const result = await publishSchedule(provider, offering, timezone, rules);

      setState(result);

      if (result.ok) {
        setConfirming(false);
        router.refresh();
      }
    });
  }

  const error =
    state !== null && !state.ok
      ? state.message === "rule_window_invalid"
        ? t("schedule.errorWindow")
        : t(`error.${state.message ?? "failed"}` as MessageKey) === `error.${state.message ?? "failed"}`
          ? t("error.failed")
          : t(`error.${state.message ?? "failed"}` as MessageKey)
      : null;

  if (readOnly) {
    return (
      <div className="flex flex-col gap-4">
        <Alert tone="info">{t("schedule.readOnly")}</Alert>

        <Card className="overflow-hidden">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-line text-xs text-ink-muted">
                <th className="p-3 text-start font-semibold">{t("schedule.weekday")}</th>
                <th className="p-3 text-start font-semibold">{t("schedule.from")}</th>
                <th className="p-3 text-start font-semibold">{t("schedule.to")}</th>
                <th className="p-3 text-start font-semibold">{t("schedule.break")}</th>
                <th className="p-3 text-start font-semibold">{t("services.status")}</th>
              </tr>
            </thead>
            <tbody>
              {rowsFrom(published).map((row) => (
                <tr key={row.weekday} className="border-b border-line-soft last:border-0">
                  <td className="p-3 font-semibold">{t(`schedule.weekdays.${row.weekday}` as MessageKey)}</td>
                  <td className="p-3 num">{row.open ? row.start : "—"}</td>
                  <td className="p-3 num">{row.open ? row.end : "—"}</td>
                  <td className="p-3 num">
                    {row.breakStart === "" ? "—" : `${row.breakStart} – ${row.breakEnd}`}
                  </td>
                  <td className="p-3">
                    <Badge tone={row.open ? "ok" : "neutral"}>
                      {row.open ? t("schedule.published") : t("schedule.closed")}
                    </Badge>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {published === null ? (
        <Alert tone="info">{t("schedule.notPublished")}</Alert>
      ) : (
        <div className="flex flex-wrap items-center gap-2 rounded-field border border-line bg-surface px-3.5 py-2.5 text-sm">
          <Badge tone="ok">{t("schedule.published")}</Badge>
          <span className="text-ink-soft">
            {t("schedule.publishedVersion", { version: published.schedule_version })}
          </span>
          <span className="text-xs text-ink-muted ltr-island">{timezone}</span>
        </div>
      )}

      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <Card className="overflow-hidden">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b border-line text-xs text-ink-muted">
              <th className="p-3 text-start font-semibold">{t("schedule.weekday")}</th>
              <th className="p-3 text-start font-semibold">{t("schedule.openDay")}</th>
              <th className="p-3 text-start font-semibold">{t("schedule.from")}</th>
              <th className="p-3 text-start font-semibold">{t("schedule.to")}</th>
              <th className="p-3 text-start font-semibold">{t("schedule.breakFrom")}</th>
              <th className="p-3 text-start font-semibold">{t("schedule.breakTo")}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.weekday} className="border-b border-line-soft last:border-0">
                <td className="p-3 font-semibold">{t(`schedule.weekdays.${row.weekday}` as MessageKey)}</td>
                <td className="p-3">
                  <input
                    type="checkbox"
                    checked={row.open}
                    onChange={(event) => update(row.weekday, { open: event.target.checked })}
                    className="size-4 accent-[var(--cf-brand)]"
                    aria-label={t("schedule.openDay")}
                  />
                </td>
                <td className="p-3">
                  <input
                    type="text"
                    dir="ltr"
                    inputMode="numeric"
                    maxLength={5}
                    placeholder="HH:MM"
                    value={row.open ? row.start : ""}
                    disabled={!row.open}
                    onChange={(event) => update(row.weekday, { start: event.target.value })}
                    className={inputClass}
                  />
                </td>
                <td className="p-3">
                  <input
                    type="text"
                    dir="ltr"
                    inputMode="numeric"
                    maxLength={5}
                    placeholder="HH:MM"
                    value={row.open ? row.end : ""}
                    disabled={!row.open}
                    onChange={(event) => update(row.weekday, { end: event.target.value })}
                    className={inputClass}
                  />
                </td>
                <td className="p-3">
                  <input
                    type="text"
                    dir="ltr"
                    inputMode="numeric"
                    maxLength={5}
                    placeholder="HH:MM"
                    value={row.open ? row.breakStart : ""}
                    disabled={!row.open}
                    onChange={(event) => update(row.weekday, { breakStart: event.target.value })}
                    className={inputClass}
                  />
                </td>
                <td className="p-3">
                  <input
                    type="text"
                    dir="ltr"
                    inputMode="numeric"
                    maxLength={5}
                    placeholder="HH:MM"
                    value={row.open ? row.breakEnd : ""}
                    disabled={!row.open}
                    onChange={(event) => update(row.weekday, { breakEnd: event.target.value })}
                    className={inputClass}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {confirming ? (
        <Card className="p-5">
          <p className="text-sm font-semibold">{t("schedule.confirmTitle")}</p>

          {closing.length > 0 ? (
            <p className="mt-2 text-sm text-danger">
              {t("schedule.closingDays", { days: closing.join("، ") })}
            </p>
          ) : (
            <p className="mt-2 text-sm text-ink-soft">{t("schedule.noClosingDays")}</p>
          )}

          <p className="mt-1 text-xs text-ink-muted">{t("schedule.replaceHint")}</p>

          <div className="mt-4 flex gap-2">
            <button type="button" className={buttonClass("primary")} onClick={publish} disabled={pending}>
              {t("schedule.publish")}
            </button>
            <button type="button" className={buttonClass("secondary")} onClick={() => setConfirming(false)}>
              {t("common.cancel")}
            </button>
          </div>
        </Card>
      ) : (
        <div className="flex justify-end">
          <button type="button" className={buttonClass("primary")} onClick={() => setConfirming(true)}>
            {t("schedule.publish")}
          </button>
        </div>
      )}
    </div>
  );
}
