"use client";

import { Bell, BellOff, CheckCheck } from "lucide-react";
import { useState } from "react";
import { EmptyState, PageHeader, ToneBadge } from "@/components/ui";
import { useInbox, useNotificationPreferences, type Preference } from "@/lib/centre";

const EVENT_LABEL: Record<string, string> = {
  new_booking: "حجز جديد",
  visit_checked_in: "وصول مريض",
  visit_completed: "انتهاء زيارة",
  payment_collected: "تحصيل",
  appointment_reminder: "تذكير بموعد",
};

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

const when = (iso: string): string =>
  new Intl.DateTimeFormat("ar-EG", {
    timeZone: "Africa/Cairo",
    day: "numeric",
    month: "short",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));

/** What the person was told, and what they want to be told. */
export default function NotificationsPage() {
  const { items, unread, state, markRead, markAll } = useInbox();
  const { preferences, state: prefState, save } = useNotificationPreferences();
  const [busy, setBusy] = useState(false);

  const toggle = async (row: Preference) => {
    setBusy(true);
    try {
      await save(
        preferences.map((item) =>
          item.category === row.category && item.channel === row.channel ? { ...item, enabled: !item.enabled } : item,
        ),
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الإشعارات"
        title="ما وصلك"
        subtitle="كل ما أرسله النظام لحسابك، وما تريد أن يصلك منه."
        actions={
          unread > 0 ? (
            <button
              type="button"
              onClick={() => void markAll()}
              className="inline-flex items-center gap-1.5 rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)]"
            >
              <CheckCheck size={15} />
              تعليم الكل كمقروء
            </button>
          ) : null
        }
      />

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-7">
          <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">
            الوارد
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${unread} غير مقروء من ${items.length}`}
            </span>
          </h2>

          {items.length === 0 && state === "ready" ? (
            <EmptyState icon={<Bell size={20} />} title="لا إشعارات" body="لم يرسل النظام شيئًا لهذا الحساب بعد." />
          ) : (
            <ul className="space-y-1.5">
              {items.map((item) => (
                <li
                  key={item.id}
                  className={
                    item.readAt === null
                      ? "rounded-xl border border-[#d7e8e0] bg-[#f4faf7] px-3 py-2.5"
                      : "rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5"
                  }
                >
                  <div className="flex items-center gap-2">
                    <ToneBadge tone={item.readAt === null ? "green" : "gray"} dot={item.readAt === null}>
                      {EVENT_LABEL[item.eventType] ?? item.eventType}
                    </ToneBadge>
                    <span className="ms-auto text-[11px] text-[#8b9690]">{when(item.createdAt)}</span>
                  </div>
                  <p className="mt-1.5 text-[12.5px] leading-5 text-[#4c5b55]">
                    {describe(item.eventType, item.payload)}
                  </p>
                  {item.readAt === null ? (
                    <button
                      type="button"
                      onClick={() => void markRead(item.id)}
                      className="mt-1.5 text-[11px] font-semibold text-[var(--brand)] hover:underline"
                    >
                      تعليم كمقروء
                    </button>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="panel p-4 sm:p-5 xl:col-span-5">
          <h2 className="mb-1 text-[16.5px] font-bold text-[#0b2321]">تفضيلات التنبيه</h2>
          <p className="mb-3 text-[11.5px] leading-5 text-[#8b9690]">
            لكل حدث قناتان: داخل التطبيق، وإشعار فوري على الجهاز.
          </p>

          {prefState === "error" ? (
            <p className="text-[12px] font-semibold text-[#a3432c]">تعذّر تحميل التفضيلات</p>
          ) : (
            <div className="space-y-2">
              {Array.from(new Set(preferences.map((row) => row.category))).map((category) => (
                <div key={category} className="rounded-xl border border-[#e6ebe6] px-3 py-2.5">
                  <p className="mb-1.5 text-[12.5px] font-semibold text-[#26332e]">
                    {CATEGORY_LABEL[category] ?? category}
                  </p>
                  <div className="flex flex-wrap gap-1.5">
                    {preferences
                      .filter((row) => row.category === category)
                      .map((row) => (
                        <button
                          key={`${row.category}-${row.channel}`}
                          type="button"
                          disabled={busy}
                          onClick={() => void toggle(row)}
                          className={
                            row.enabled
                              ? "inline-flex items-center gap-1 rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[11px] font-semibold text-white disabled:opacity-60"
                              : "inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#8b9690] disabled:opacity-60"
                          }
                        >
                          {row.enabled ? <Bell size={11} /> : <BellOff size={11} />}
                          {CHANNEL_LABEL[row.channel] ?? row.channel}
                        </button>
                      ))}
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      </div>
    </div>
  );
}

/** The payload the API sent, said as a sentence without inventing anything it lacks. */
function describe(eventType: string, payload: Record<string, unknown> | null): string {
  if (payload === null) return "بلا تفاصيل إضافية.";

  const parts: string[] = [];

  for (const key of ["patient_name", "doctor_name", "service_name", "branch_name", "time", "date"]) {
    const value = payload[key];

    if (typeof value === "string" && value !== "") parts.push(value);
    else if (typeof value === "number") parts.push(String(value));
  }

  if (parts.length === 0) return "بلا تفاصيل إضافية.";

  return parts.join(" · ");
}
