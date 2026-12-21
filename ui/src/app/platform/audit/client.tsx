"use client";

import { ClipboardList, Search } from "lucide-react";
import { useState } from "react";
import { EmptyState, PageHeader, ToneBadge } from "@/components/ui";
import { usePlatformAudit } from "@/lib/centre";

const ACTION_LABEL: Record<string, string> = {
  "member.updated": "تعديل عضو",
  "member.created": "عضو جديد",
  "member.suspended": "إيقاف عضو",
  "member.activated": "تفعيل عضو",
  "offering.created": "سعر جديد",
  "offering.updated": "تعديل سعر",
  "provider.updated": "تعديل بيانات مركز",
  "provider.status": "تغيير حالة مركز",
  "service.created": "خدمة جديدة",
  "service.updated": "تعديل خدمة",
  "branch.created": "فرع جديد",
  "branch.updated": "تعديل فرع",
  "appointment.checked_in": "تسجيل حضور",
  "appointment.started": "بدء زيارة",
  "appointment.completed": "إنهاء زيارة",
  "appointment.no_show": "عدم حضور",
  "medical_record.created": "ملاحظة طبية",
  "payment.collected": "تحصيل",
  "refund.issued": "استرجاع",
};

const ROLE_LABEL: Record<string, string> = {
  provider_supervisor: "مدير مركز",
  doctor: "طبيب",
  staff: "موظف",
  platform: "المنصة",
  system: "النظام",
};

const when = (iso: string): string =>
  new Intl.DateTimeFormat("ar-EG", {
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
          `${entry.providerName ?? ""} ${ACTION_LABEL[entry.action] ?? entry.action} ${entry.action}`.includes(needle),
        );

  return (
    <div className="page-enter">
      <PageHeader eyebrow="إدارة المنصة" title="سجل التدقيق" subtitle="ما تغيّر في كل مركز على المنصة، ومن غيّره." />

      <div className="panel p-4 sm:p-5">
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
            <ClipboardList size={16} className="text-[#9aa59f]" />
            الأحدث
            <span className="text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${shown.length} من ${total}`}
            </span>
          </h2>
          <label className="ms-auto flex items-center gap-2 rounded-xl border border-[#e6ebe6] bg-white px-2.5 py-1.5">
            <Search size={14} className="text-[#8b9690]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="مركز أو إجراء…"
              className="w-[180px] bg-transparent text-[12.5px] outline-none"
            />
          </label>
        </div>

        {state === "error" ? (
          <p className="py-6 text-center text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل السجل</p>
        ) : shown.length === 0 && state === "ready" ? (
          <EmptyState icon={<ClipboardList size={20} />} title="لا سطور بعد" body="لم يسجّل الخادم أي تغيير على المراكز حتى الآن." />
        ) : (
          <ul className="space-y-1.5">
            {shown.map((entry) => (
              <li key={entry.id} className="flex flex-wrap items-center gap-2 rounded-xl border border-[#e6ebe6] px-3 py-2">
                <ToneBadge tone="gray">{ACTION_LABEL[entry.action] ?? entry.action}</ToneBadge>
                <span className="min-w-0 flex-1 basis-full break-words text-[12.5px] font-semibold text-[#26332e] sm:basis-0 sm:truncate">
                  {entry.providerName ?? entry.providerId}
                </span>
                <span className="text-[11px] text-[#8b9690]">{ROLE_LABEL[entry.actorRole] ?? entry.actorRole}</span>
                <span className="text-[11px] text-[#8b9690]">{when(entry.occurredAt)}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
