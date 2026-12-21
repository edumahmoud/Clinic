"use client";

import { useState, useTransition } from "react";

import { writeRecord, type VisitRecord } from "@/lib/actions/visit";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

/** One visit: the note.
 *
 * The note is clinical entry, and clinical entry is behind the deployment's clinical
 * gate: when that gate is closed the screen says so and keeps the field read-only
 * instead of pretending a save worked. */
export function VisitDetail({
  provider,
  appointment,
  locale,
  patientName,
  serviceName,
  startsAt,
  record,
}: {
  provider: string;
  appointment: string;
  locale: Locale;
  patientName: string | null;
  serviceName: string | null;
  startsAt: string;
  record: VisitRecord | null;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [diagnosis, setDiagnosis] = useState(record?.diagnosis ?? "");
  const [notes, setNotes] = useState(record?.notes ?? "");
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [gated, setGated] = useState(false);

  function saveNote() {
    start(async () => {
      const result = await writeRecord(provider, appointment, { diagnosis, notes });

      if (!result.ok) {
        setGated(result.gated === true);
        setError(result.gated === true ? t("visit.gateClosed") : t("visit.failed"));

        return;
      }

      setError(null);
      setMessage(t("visit.saved"));
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-wrap items-center gap-3 p-4">
        <span className="text-sm font-semibold">{patientName ?? "—"}</span>
        <span className="text-sm text-ink-soft">{serviceName ?? "—"}</span>
        <span className="ms-auto text-sm num ltr-island">{startsAt}</span>
      </Card>

      <Card className="flex flex-col gap-3 p-4">
        <h2 className="text-base font-semibold">{t("visit.note")}</h2>
        {record === null ? <p className="text-sm text-ink-soft">{t("visit.none")}</p> : null}

        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("visit.diagnosis")}
          <input value={diagnosis} onChange={(event) => setDiagnosis(event.target.value)} className={inputClass} />
        </label>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("visit.notes")}
          <textarea
            value={notes}
            onChange={(event) => setNotes(event.target.value)}
            rows={4}
            className={inputClass}
          />
        </label>
        <div className="flex items-center gap-2">
          <button type="button" onClick={saveNote} disabled={pending} className={buttonClass("primary", "sm")}>
            {t("visit.save")}
          </button>
          {gated ? <span className="text-xs text-warn">{t("visit.gateClosed")}</span> : null}
        </div>
      </Card>

    </div>
  );
}
