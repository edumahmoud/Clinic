"use client";

import { useState, useTransition } from "react";

import { markAllRead, markRead, type InboxItem } from "@/lib/actions/notifications";
import { translator, type Locale, type MessageKey, type Translate } from "@/lib/i18n";

import { Alert, Card, buttonClass } from "./ui";

function when(value: string | null, locale: Locale): string {
  if (value === null || value === "") {
    return "";
  }

  const date = new Date(value.replace(" ", "T"));

  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "ar-EG", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(date);
}

/** The line a person reads: the platform's own words for the event, never its code. */
function headline(item: InboxItem, t: Translate): string {
  const key = `inbox.types.${item.event_type}` as MessageKey;
  const said = t(key);

  if (said !== key) {
    return said;
  }

  const titled = item.payload?.["title"];

  return typeof titled === "string" && titled !== "" ? titled : t("inbox.genericTitle");
}

/** What the event carries: the reference, the branch and the doctor, as the live screen says them. */
function detail(item: InboxItem, t: Translate): string {
  const body = item.payload?.["body"];

  if (typeof body === "string" && body !== "") {
    return body;
  }

  const parts = ["booking_reference", "branch_name", "doctor_name"]
    .map((name) => item.payload?.[name])
    .filter((value): value is string => typeof value === "string" && value !== "");

  return parts.length > 0 ? parts.join(" · ") : t("inbox.genericBody");
}

/** The signed-in person's own inbox: what the platform told them, and whether it is read. */
export function InboxList({ locale, initial }: { locale: Locale; initial: InboxItem[] }) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [items, setItems] = useState<InboxItem[]>(initial);
  const [error, setError] = useState<string | null>(null);

  const unread = items.filter((item) => item.read_at === null).length;

  function read(item: InboxItem) {
    if (item.read_at !== null) {
      return;
    }

    start(async () => {
      const result = await markRead(item.id);

      if (!result.ok) {
        setError(t("error.failed"));

        return;
      }

      setError(null);
      setItems((current) =>
        current.map((row) => (row.id === item.id ? { ...row, read_at: new Date().toISOString() } : row)),
      );
    });
  }

  function readAll() {
    start(async () => {
      const result = await markAllRead();

      if (!result.ok) {
        setError(t("error.failed"));

        return;
      }

      setError(null);
      setItems((current) => current.map((row) => ({ ...row, read_at: row.read_at ?? new Date().toISOString() })));
    });
  }

  return (
    <div className="flex flex-col gap-3" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <div className="flex items-center gap-2">
        <span className="text-xs text-ink-muted">{t("inbox.unread", { count: unread })}</span>
        <button
          type="button"
          onClick={readAll}
          disabled={pending || unread === 0}
          className={buttonClass("secondary", "sm")}
        >
          {t("inbox.readAll")}
        </button>
      </div>

      {items.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">{t("inbox.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-2">
          {items.map((item) => (
            <Card
              key={item.id}
              className={item.read_at === null ? "flex flex-col gap-1 border-brand/40 p-3" : "flex flex-col gap-1 p-3"}
            >
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-semibold">{headline(item, t)}</span>
                <span className="ms-auto text-xs text-ink-muted">{when(item.created_at, locale)}</span>
              </div>
              <span className="text-sm text-ink-soft">{detail(item, t)}</span>
              {item.read_at === null ? (
                <button
                  type="button"
                  onClick={() => read(item)}
                  disabled={pending}
                  className="self-start text-xs font-semibold text-brand hover:underline"
                >
                  {t("inbox.markRead")}
                </button>
              ) : null}
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}
