"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { loadDiary, recordApology, type DiaryOffering, type DiaryRule } from "@/lib/actions/diary";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

function week(offering: DiaryOffering): Array<{ weekday: number; rules: DiaryRule[] }> {
  const days = [];

  for (let weekday = 0; weekday < 7; weekday += 1) {
    days.push({ weekday, rules: offering.schedule.rules.filter((rule) => rule.weekday === weekday) });
  }

  return days;
}

/** The doctor's diary: the week the clinic published, and his apology. */
export function DoctorDiary({
  locale,
  initial,
  today,
}: {
  locale: Locale;
  initial: DiaryOffering[];
  today: string;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [offerings, setOfferings] = useState<DiaryOffering[]>(initial);
  const [target, setTarget] = useState<string | null>(null);
  const [from, setFrom] = useState(today);
  const [to, setTo] = useState(today);
  const [reason, setReason] = useState("");
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  function reload() {
    start(async () => {
      const result = await loadDiary();

      if (result.ok) {
        setOfferings(result.offerings);
      }
    });
  }

  function submit(offering: string) {
    start(async () => {
      const result = await recordApology(offering, { from, to, reason });

      if (!result.ok) {
        setError(t("diary.failed"));

        return;
      }

      setError(null);
      setTarget(null);
      setReason("");
      setMessage(t("diary.done", { cancelled: result.cancelled ?? 0, refunds: result.refunds ?? 0 }));
      reload();
      router.refresh();
    });
  }

  if (offerings.length === 0) {
    return <Card className="p-6 text-center text-sm text-ink-soft">{t("diary.empty")}</Card>;
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      {offerings.map((offering) => (
        <Card key={offering.id} className="transition-colors hover:border-brand/30 flex flex-col gap-3 p-4">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-base font-semibold">{offering.service_ar ?? offering.service_en ?? "—"}</h2>
            {offering.branch_name !== null ? <Badge tone="neutral">{offering.branch_name}</Badge> : null}
            <span className="ms-auto text-xs text-ink-muted">
              {offering.schedule.version === null
                ? t("diary.notPublished")
                : t("diary.version", { version: offering.schedule.version })}
            </span>
          </div>

          <div className="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-4">
            {week(offering).map((day) => (
              <div
                key={day.weekday}
                className={
                  day.rules.length === 0
                    ? "rounded-field border border-line-soft bg-line-soft px-2.5 py-2 text-xs text-ink-muted"
                    : "rounded-field border border-line px-2.5 py-2 text-xs"
                }
              >
                <span className="block font-semibold">{t(`schedule.weekdays.${day.weekday}` as MessageKey)}</span>
                {day.rules.length === 0 ? (
                  <span className="block">{t("diary.closed")}</span>
                ) : (
                  day.rules.map((rule, index) => (
                    <span key={`${rule.local_start}-${index}`} className="block num ltr-island text-ink-soft">
                      {rule.local_start.slice(0, 5)}–{rule.local_end.slice(0, 5)}
                      {rule.break_start !== null && rule.break_end !== null
                        ? ` · ${t("diary.break")} ${rule.break_start.slice(0, 5)}–${rule.break_end.slice(0, 5)}`
                        : ""}
                    </span>
                  ))
                )}
              </div>
            ))}
          </div>

          <div className="flex flex-col gap-1.5">
            <p className="text-xs font-semibold text-ink-muted">{t("diary.leaves")}</p>
            {offering.leaves.length === 0 ? (
              <p className="text-xs text-ink-soft">{t("diary.noLeaves")}</p>
            ) : (
              <ul className="flex flex-col gap-1 text-xs text-ink-soft">
                {offering.leaves.map((leave, index) => (
                  <li key={leave.id ?? index} className="num ltr-island">
                    {leave.starts_at ?? "—"} → {leave.ends_at ?? "—"}
                    {leave.reason !== undefined && leave.reason !== null ? ` · ${leave.reason}` : ""}
                  </li>
                ))}
              </ul>
            )}
          </div>

          {target === offering.id ? (
            <div className="flex flex-col gap-2 rounded-field border border-line p-3">
              <p className="text-sm font-semibold">{t("diary.confirmTitle")}</p>
              <div className="flex flex-wrap items-end gap-2">
                <label className="flex flex-col gap-1 text-xs text-ink-muted">
                  {t("diary.from")}
                  <input type="date" value={from} onChange={(event) => setFrom(event.target.value)} className={inputClass} />
                </label>
                <label className="flex flex-col gap-1 text-xs text-ink-muted">
                  {t("diary.to")}
                  <input type="date" value={to} onChange={(event) => setTo(event.target.value)} className={inputClass} />
                </label>
                <label className="flex min-w-40 flex-1 flex-col gap-1 text-xs text-ink-muted">
                  {t("diary.reason")}
                  <input
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className={inputClass}
                    placeholder={t("diary.reasonPlaceholder")}
                  />
                </label>
              </div>
              <div className="flex gap-1.5">
                <button type="button" disabled={pending} onClick={() => submit(offering.id)} className={buttonClass("primary", "sm")}>
                  {t("diary.confirm")}
                </button>
                <button type="button" disabled={pending} onClick={() => setTarget(null)} className={buttonClass("ghost", "sm")}>
                  {t("common.cancel")}
                </button>
              </div>
            </div>
          ) : (
            <div className="flex flex-wrap items-center gap-2">
              <button type="button" onClick={() => setTarget(offering.id)} className={buttonClass("secondary", "sm")}>
                {t("diary.apologyTitle")}
              </button>
              <span className="text-xs text-ink-muted">{t("diary.readOnly")}</span>
            </div>
          )}
        </Card>
      ))}
    </div>
  );
}
