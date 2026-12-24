"use client";

import { ClipboardList, Search } from "lucide-react";
import { useState } from "react";
import { EmptyState, PageHeader, ToneBadge } from "@/components/ui";
import { usePlatformAudit } from "@/lib/centre";
import { actionLabel } from "@/lib/labels";

const ROLE_LABEL: Record<string, string> = {
  provider_supervisor: "مدير مركز",
  doctor: "طبيب",
  staff: "موظف",
  platform: "المنصة",
  system: "النظام",
};

const when = (iso: string): string =>
  new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone: "Africa/Cairo",
    day: "numeric",
    month: "short",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));

/**
 * The trail across every centre.
 *
 * `GET platform/audit-log` reads the same table each centre's own trail reads, across
 * tenants, behind the platform grant. The screen shows what the API answered: the action,
 * the centre it happened in, who did it, and when.
 */
export default function PlatformAudit() {
  const { entries, total, state } = usePlatformAudit();
  const [query, setQuery] = useState("");

  const needle = query.trim();
  const shown =
    needle === ""
      ? entries
      : entries.filter((entry) =>
          `${entry.providerName ?? ""} ${actionLabel(entry.action)}`.includes(needle),
        );

  return (
    <div className="page-enter">
      <PageHeader eyebrow="إدارة المنصة" title="سجل التدقيق" subtitle="ما تغيّر في كل مركز على المنصة، ومن غيّره." />

      <div className="panel p-4 sm:p-5">
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[var(--ink)]">
            <ClipboardList size={16} className="text-[var(--muted)]" />
            الأحدث
            <span className="text-[12px] font-semibold text-[var(--muted)]">
              {state === "loading" ? "جارٍ التحميل…" : `${shown.length} من ${total}`}
            </span>
          </h2>
          <label className="ms-auto flex items-center gap-2 rounded-xl border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1.5">
            <Search size={14} className="text-[var(--muted)]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="مركز أو إجراء…"
              className="w-[180px] bg-transparent text-[12px] outline-none"
            />
          </label>
        </div>

        {state === "error" ? (
          <p className="py-6 text-center text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل السجل</p>
        ) : shown.length === 0 && state === "ready" ? (
          <EmptyState icon={<ClipboardList size={20} />} title="لا سطور بعد" body="لم يسجّل الخادم أي تغيير على المراكز حتى الآن." />
        ) : (
          <ul className="space-y-1.5">
            {shown.map((entry) => (
              <li key={entry.id} className="flex flex-wrap items-center gap-2 rounded-xl border border-[var(--line)] px-3 py-2">
                <ToneBadge tone="gray">{actionLabel(entry.action)}</ToneBadge>
                <span className="min-w-0 flex-1 basis-full break-words text-[12px] font-semibold text-[var(--ink-soft)] sm:basis-0 sm:truncate">
                  {entry.providerName ?? entry.providerId}
                </span>
                <span className="text-[12px] text-[var(--muted)]">{ROLE_LABEL[entry.actorRole] ?? entry.actorRole}</span>
                <span className="text-[12px] text-[var(--muted)]">{when(entry.occurredAt)}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
