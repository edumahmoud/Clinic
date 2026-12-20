"use client";

import { useState, useTransition } from "react";

import { countAudience, sendBroadcast } from "@/lib/actions/broadcast";
import { AUDIENCES, type Audience } from "@/lib/broadcast";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

/** A message the centre writes to an audience it chooses.
 *
 * The count is asked for before anything is sent, and the send happens only after the
 * sender has read the audience and the count back on screen and confirmed them. */
export function BroadcastComposer({
  provider,
  locale,
  branches,
  doctors,
}: {
  provider: string;
  locale: Locale;
  branches: Array<{ id: string; name: string }>;
  doctors: Array<{ id: string; name: string | null }>;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [audience, setAudience] = useState<Audience>("patients");
  const [branch, setBranch] = useState("");
  const [doctor, setDoctor] = useState("");
  const [count, setCount] = useState<number | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [sent, setSent] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  function preview() {
    start(async () => {
      const result = await countAudience(provider, audience, { branch, doctor });

      if (!result.ok) {
        setError(t("broadcast.failed"));

        return;
      }

      setError(null);
      setCount(result.count);
      setConfirming(true);
    });
  }

  function send() {
    if (count === null || count === 0) return;

    start(async () => {
      const result = await sendBroadcast(provider, { title, body, audience, filters: { branch, doctor }, count });

      if (!result.ok) {
        setError(t(result.message === "audience_changed" ? "broadcast.audienceChanged" : "broadcast.failed"));
        if (result.message === "audience_changed") setConfirming(false);

        return;
      }

      setError(null);
      setConfirming(false);
      setCount(null);
      setSent(result.recipients ?? 0);
      setTitle("");
      setBody("");
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {sent !== null ? <Alert tone="info">{t("broadcast.sent", { count: sent })}</Alert> : null}

      <fieldset disabled={pending || confirming} className="min-w-0">
      <Card className="flex flex-col gap-3 p-4">
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("broadcast.title")}
          <input value={title} onChange={(event) => setTitle(event.target.value)} className={inputClass} />
        </label>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("broadcast.body")}
          <textarea value={body} onChange={(event) => setBody(event.target.value)} rows={5} className={inputClass} />
        </label>

        <div className="flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("broadcast.audience")}
            <select
              value={audience}
              onChange={(event) => {
                setAudience(event.target.value as Audience);
                setConfirming(false);
                setCount(null);
              }}
              className={inputClass}
            >
              {AUDIENCES.map((option) => (
                <option key={option} value={option}>
                  {t(`broadcast.audiences.${option}` as MessageKey)}
                </option>
              ))}
            </select>
          </label>

          {branches.length > 1 ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("broadcast.branch")}
              <select
                value={branch}
                onChange={(event) => {
                  setBranch(event.target.value);
                  setConfirming(false);
                  setCount(null);
                }}
                className={inputClass}
              >
                <option value="">{t("desk.all")}</option>
                {branches.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

          {audience === "appointments" || audience === "patients" ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("broadcast.doctor")}
              <select
                value={doctor}
                onChange={(event) => {
                  setDoctor(event.target.value);
                  setConfirming(false);
                  setCount(null);
                }}
                className={inputClass}
              >
                <option value="">{t("desk.all")}</option>
                {doctors.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name ?? "—"}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

        </div>

        <div className="flex justify-end border-t border-line-soft pt-3">
          <button
            type="button"
            onClick={preview}
            disabled={pending || title.trim() === "" || body.trim() === ""}
            className={buttonClass("secondary", "sm")}
          >
            {t("broadcast.preview")}
          </button>
        </div>
      </Card>
      </fieldset>

      {confirming && count !== null ? (
        <Card className="flex flex-col gap-2 border-warn p-4">
          <h2 className="text-base font-semibold">{t("broadcast.confirmTitle")}</h2>
          <p className="text-sm text-ink-soft">
            {t("broadcast.confirmBody", { audience: t(`broadcast.audiences.${audience}` as MessageKey), count })}
          </p>
          <p className="rounded-field bg-line-soft px-2.5 py-2 text-sm">
            <strong className="block">{title}</strong>
            <span className="mt-1 block whitespace-pre-line text-ink-soft">{body}</span>
          </p>
          <div className="flex flex-wrap gap-1.5">
            <button type="button" onClick={send} disabled={pending || count === 0} className={buttonClass("primary", "sm")}>
              {t("broadcast.send", { count })}
            </button>
            <button
              type="button"
              onClick={() => setConfirming(false)}
              disabled={pending}
              className={buttonClass("ghost", "sm")}
            >
              {t("common.cancel")}
            </button>
          </div>
        </Card>
      ) : null}
    </div>
  );
}
