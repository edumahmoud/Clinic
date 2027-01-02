"use client";

import { useState } from "react";
import { useInbox, useNotificationPreferences, type Preference } from "@/lib/centre";
import { notificationText } from "@/lib/labels";
import { counted, NOTICE_COUNT } from "@/lib/count";

/**
 * The five categories a person can switch on or off. They are not the event keys: a
 * preference covers a family of events, and a family this build does not know is said
 * as itself rather than as a key.
 */
const CATEGORY_LABEL: Record<string, string> = {
  new_booking: "حجز جديد",
  visit_checked_in: "وصول مريض",
  visit_completed: "انتهاء زيارة",
  payment_collected: "تحصيل",
  appointment_reminder: "تذكير بموعد",
};

const CHANNEL_LABEL: Record<string, string> = {
  in_app: "داخل التطبيق",
  push: "إشعار فوري",
};

/** The leading column is narrow: the clock alone for today, the date alone for anything older. */
const whenShort = (iso: string): string => {
  const at = new Date(iso.replace(" ", "T"));
  const day = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: "Africa/Cairo", day: "numeric", month: "short" });
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo" }).format(new Date());

  if (new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo" }).format(at) === today) {
    return new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: "Africa/Cairo", hour: "numeric", minute: "2-digit" }).format(at);
  }

  return day.format(at);
};

const when = (iso: string): string =>
  new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone: "Africa/Cairo",
    day: "numeric",
    month: "short",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));

/** What the person was told, and what they want to be told. */
export default function NotificationsPage() {
  const { items, unread, state, markRead, markAll, remove, clear } = useInbox();
  const { preferences, state: prefState, save } = useNotificationPreferences();
  const [busy, setBusy] = useState<string | null>(null);
  // Clearing the whole list is asked once, on the screen itself: a browser dialog is not
  // this console's voice (tests/no-native-dialogs.test.mjs).
  const [clearing, setClearing] = useState(false);

  const toggle = async (row: Preference) => {
    setBusy("toggle");
    try {
      await save(
        preferences.map((item) =>
          item.category === row.category && item.channel === row.channel ? { ...item, enabled: !item.enabled } : item,
        ),
      );
    } finally {
      setBusy(null);
    }
  };

  const categories = Array.from(new Set(preferences.map((row) => row.category)));

  return (
    <div className="page-enter">
      {/* Two bands on one plane: what arrived, then what you want to arrive. The head
          says how much of the inbox is unread - a fact, not a description of the screen -
          and carries the one action, which only exists while there is something to mark. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">الإشعارات</h1>
          <span className="text-[12px] text-[var(--muted)]">
            {state === "loading"
              ? "جارٍ التحميل…"
              : unread === 0
                ? "لا شيء غير مقروء"
                : `${unread} غير مقروء من ${counted(items.length, NOTICE_COUNT)}`}
          </span>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {unread > 0 ? (
            <button
              type="button"
              onClick={() => void markAll()}
              className="btn btn-primary btn-sm"
            >
              تعليم الكل كمقروء
            </button>
          ) : null}
          {/* Clearing the list is the person's own copy, not the centre's record: the
              event that sent it stays in the outbox, so a campaign still knows what it
              sent and to whom. */}
          {items.length > 0 && !clearing ? (
            <button type="button" onClick={() => setClearing(true)} className="btn btn-ghost btn-sm">
              حذف الكل
            </button>
          ) : null}
          {clearing ? (
            <span className="flex items-center gap-2 text-[12px] text-[var(--muted)]">
              تحذف كل الإشعارات من قائمتك؟
              <button
                type="button"
                onClick={() => {
                  setClearing(false);
                  void clear();
                }}
                className="font-semibold text-[var(--coral)] hover:underline"
              >
                تأكيد الحذف
              </button>
              <button type="button" onClick={() => setClearing(false)} className="font-semibold hover:underline">
                إلغاء
              </button>
            </span>
          ) : null}
        </div>
      </header>

      <section className="border-b border-[var(--line)]">
        {items.length === 0 && state === "ready" ? (
          <p className="py-3 text-[12px] text-[var(--muted)]">لم يرسل النظام شيئًا لهذا الحساب بعد.</p>
        ) : (
          <ul>
            {items.map((item) => {
              const words = notificationText(item.eventType, item.payload);
              const unreadItem = item.readAt === null;

              return (
                <li
                  key={item.id}
                  className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 border-b border-[var(--line-soft)] py-2.5 last:border-b-0"
                >
                  {/* An unread row is a dot in ink, not a colour: coral belongs to the
                      action above, and a row that shouts louder than the screen's one
                      action is a second primary. The time leads in its own fixed column
                      so the list can be read down; on a phone it sits beside the title
                      instead, where a column would eat the line. */}
                  <span
                    className={`size-[5px] shrink-0 translate-y-[-2px] rounded-full ${
                      unreadItem ? "bg-[var(--ink)]" : "bg-transparent"
                    }`}
                    aria-hidden
                  />
                  <span className="hidden w-[76px] shrink-0 text-[12px] tabular-nums text-[var(--muted)] sm:block">
                    {whenShort(item.createdAt)}
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-baseline gap-x-2">
                      <p
                        className={`text-[14px] ${
                          unreadItem ? "font-semibold text-[var(--ink)]" : "text-[var(--ink-soft)]"
                        }`}
                      >
                        {words.title}
                      </p>
                      <span className="shrink-0 text-[12px] tabular-nums text-[var(--muted)] sm:hidden">
                        {when(item.createdAt)}
                      </span>
                    </div>
                    <p className="mt-0.5 text-[12px] leading-5 text-[var(--muted)]">{words.body}</p>
                  </div>
                  <span className="flex shrink-0 items-baseline gap-2">
                    {unreadItem ? (
                      <button
                        type="button"
                        onClick={() => void markRead(item.id)}
                        className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--ink)] hover:underline"
                      >
                        تعليم كمقروء
                      </button>
                    ) : null}
                    {/* One row at a time, and no confirmation: the list is the person's
                        own, and a notification they do not want is a click, not a form. */}
                    <button
                      type="button"
                      onClick={() => void remove(item.id)}
                      aria-label="حذف الإشعار"
                      className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--coral)] hover:underline"
                    >
                      حذف
                    </button>
                  </span>
                </li>
              );
            })}
          </ul>
        )}
      </section>

      {/* The preferences are a table with two columns of squares, not a row of pills:
          the question is per category and per channel, and a column of answers is what
          a person can read down. */}
      <section className="pt-3">
        <h2 className="mb-1 text-[14px] font-semibold text-[var(--ink)]">تفضيلات التنبيه</h2>
        <p className="mb-2 text-[12px] text-[var(--muted)]">
          لكل حدث قناتان: داخل التطبيق، وإشعار فوري على الجهاز.
        </p>

        {prefState === "error" ? (
          <p className="border-t border-[var(--line-soft)] py-2 text-[12px] font-semibold text-[var(--alert)]">
            تعذّر تحميل التفضيلات.
          </p>
        ) : (
          <div className="max-w-[400px] border-t border-[var(--line-soft)]">
            {/* A table has a measure: stretched across the shell's width the label sat at
                one edge and its boxes at the other. The header and every row share one
                grid, so the channel columns line up by construction. */}
            <div className="hidden gap-2 border-b border-[var(--line-soft)] py-1.5 sm:grid sm:grid-cols-[170px_104px_104px]">
              <span className="text-[12px] text-[var(--muted)]">الحدث</span>
              {["in_app", "push"].map((channel) => (
                <span key={channel} className="text-[12px] text-[var(--muted)]">
                  {CHANNEL_LABEL[channel]}
                </span>
              ))}
            </div>
            {categories.map((category) => (
              <div
                key={category}
                className="flex min-h-[44px] flex-wrap items-center gap-x-2 gap-y-1 border-b border-[var(--line-soft)] py-2 sm:grid sm:grid-cols-[170px_104px_104px]"
              >
                <p className="min-w-0 flex-1 text-[14px] text-[var(--ink)] sm:flex-none sm:truncate">
                  {CATEGORY_LABEL[category] ?? "إشعارات أخرى"}
                </p>
                {["in_app", "push"].map((channel) => {
                  const row = preferences.find(
                    (item) => item.category === category && item.channel === channel,
                  );

                  if (row === undefined) {
                    return (
                      <span key={channel} className="w-[120px] shrink-0 text-[12px] text-[var(--muted)] sm:w-auto">
                        —
                      </span>
                    );
                  }

                  return (
                    <label
                      key={channel}
                      className="flex w-[120px] shrink-0 cursor-pointer items-center gap-1.5 text-[12px] text-[var(--ink-soft)] sm:w-auto"
                    >
                      <input
                        type="checkbox"
                        checked={row.enabled}
                        disabled={busy === "toggle"}
                        onChange={() => void toggle(row)}
                        className="peer sr-only"
                      />
                      <span
                        aria-hidden
                        className={`flex size-4 shrink-0 items-center justify-center border ${
                          row.enabled
                            ? "border-[var(--ink)] bg-[var(--ink)] text-white"
                            : "border-[var(--line-strong)] bg-[var(--surface)]"
                        } ${busy === "toggle" ? "opacity-60" : ""}`}
                      >
                        {row.enabled ? (
                          <svg viewBox="0 0 10 8" className="h-2 w-2.5 fill-none stroke-current stroke-[1.8]">
                            <path d="M1 4.2 3.6 6.8 9 1.2" />
                          </svg>
                        ) : null}
                      </span>
                      <span className="sm:hidden">{CHANNEL_LABEL[channel]}</span>
                      <span className="sr-only">
                        {`${CATEGORY_LABEL[category] ?? "إشعارات أخرى"} · ${CHANNEL_LABEL[channel] ?? "قناة أخرى"}`}
                      </span>
                    </label>
                  );
                })}
              </div>
            ))}
          </div>
        )}
      </section>
    </div>
  );
}
