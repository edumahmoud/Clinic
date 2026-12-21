"use client";

import clsx from "clsx";
import Link from "next/link";
import { useState, useTransition } from "react";

import { loadDoctorDay, markVisit, type DoctorVisit } from "@/lib/actions/doctor";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

const TONE: Record<string, "neutral" | "ok" | "warn" | "danger" | "info"> = {
  confirmed: "info",
  checked_in: "ok",
  in_progress: "ok",
  completed: "neutral",
  no_show: "danger",
  cancelled: "danger",
};

/** The doctor's own day: his visits, and the two decisions that are his alone. */
export function DoctorQueue({
  locale,
  initial,
  today,
}: {
  locale: Locale;
  initial: DoctorVisit[];
  today: string;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [day, setDay] = useState(today);
  const [visits, setVisits] = useState<DoctorVisit[]>(initial);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  function refresh(nextDay: string) {
    start(async () => {
      const result = await loadDoctorDay(nextDay, nextDay);

      if (!result.ok) {
        setError(result.message === "unreachable" ? t("error.unreachable") : t("error.failed"));

        return;
      }

      setError(null);
      setVisits(result.visits);
    });
  }

  function mark(visit: DoctorVisit, action: "check-in" | "no-show") {
    start(async () => {
      const result = await markVisit(visit.id, action);

      if (!result.ok) {
        setError(t("doctor.failed"));

        return;
      }

      setError(null);
      setMessage(t("doctor.updated"));
      refresh(day);
    });
  }

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-wrap items-end gap-2 p-4" aria-busy={pending}>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("desk.day")}
          <input
            type="date"
            value={day}
            onChange={(event) => {
              setDay(event.target.value);
              refresh(event.target.value);
            }}
            className={clsx(inputClass, "w-40")}
          />
        </label>
        <span className="ms-auto self-center text-xs text-ink-muted">{t("doctor.count", { count: visits.length })}</span>
      </Card>

      {visits.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">{t("doctor.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-2">
          {visits.map((visit) => (
            <Card key={visit.id} className="relative flex flex-col gap-2 p-3 transition-colors hover:border-brand/40 hover:bg-brand-tint/30">
              <div className="flex flex-wrap items-center gap-2">
                <span className="w-14 shrink-0 text-base font-bold num">{visit.starts_at.slice(11, 16)}</span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-semibold">{visit.patient_name ?? "—"}</span>
                  <span className="block truncate text-xs text-ink-muted">
                    {visit.service_name_ar ?? visit.service_name_en ?? "—"}
                    {visit.branch_name !== undefined && visit.branch_name !== null ? ` · ${visit.branch_name}` : ""}
                  </span>
                </span>
                {/* The whole row opens the visit: the link stretches over the card, and
                    the actions below stay above it so a tap still hits the button. */}
                <Link
                  href={`/app/doctor/visit/${visit.id}?date=${day}`}
                  className="text-xs font-semibold text-brand after:absolute after:inset-0 after:rounded-field after:content-[''] hover:underline"
                >
                  {t("visit.title")}
                </Link>
                <Badge tone={TONE[visit.status] ?? "neutral"}>
                  {t(`desk.statuses.${visit.status}` as MessageKey) === `desk.statuses.${visit.status}`
                    ? visit.status
                    : t(`desk.statuses.${visit.status}` as MessageKey)}
                </Badge>
              </div>

              {visit.status === "confirmed" ? (
                <div className="relative z-10 flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    disabled={pending}
                    onClick={() => mark(visit, "check-in")}
                    className={buttonClass("primary", "sm")}
                  >
                    {t("doctor.checkIn")}
                  </button>
                  <button
                    type="button"
                    disabled={pending}
                    onClick={() => mark(visit, "no-show")}
                    className={buttonClass("secondary", "sm")}
                  >
                    {t("doctor.noShow")}
                  </button>
                </div>
              ) : null}
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}
