"use client";

import { ClipboardList, Info } from "lucide-react";
import { PageHeader } from "@/components/ui";

/**
 * The platform-wide audit trail.
 *
 * The API writes an audit row for every centre (`provider_audit_log`) and serves it per
 * centre at `providers/{provider}/audit-log`, behind the centre's supervisor. There is no
 * route that reads every centre at once, so this screen says that instead of showing a
 * list it cannot fetch. The suggested shape is written out for whoever adds it.
 */
export default function PlatformAudit() {
  return (
    <div className="page-enter">
      <PageHeader eyebrow="إدارة المنصة" title="سجل التدقيق" subtitle="ما تغيّر على المنصة، ومن غيّره." />

      <div className="panel p-5">
        <div className="flex items-start gap-3 rounded-2xl border border-[#f2e3c8] bg-[#fdf8ee] px-4 py-3">
          <span className="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-white text-[#c98a24]">
            <Info size={16} />
          </span>
          <div>
            <p className="text-[13px] font-bold text-[#8a6a1f]">هذه القائمة غير متاحة في الـAPI بعد</p>
            <p className="mt-1 text-[12px] leading-6 text-[#8a6a1f]">
              الخادم يكتب سجل تدقيق لكل مركز، ويقدّمه على{" "}
              <span dir="ltr">providers/&#123;provider&#125;/audit-log</span> لمدير المركز. لا يوجد مسار يقرأ كل المراكز
              في نداء واحد، فالشاشة لا تعرض بيانات مخترعة.
            </p>
          </div>
        </div>

        <div className="mt-5">
          <p className="mb-2 flex items-center gap-1.5 text-[12.5px] font-bold text-[#0b2321]">
            <ClipboardList size={15} />
            المطلوب من الـAPI
          </p>
          <pre dir="ltr" className="overflow-x-auto rounded-xl bg-[#f7faf8] p-3 text-[11.5px] leading-6 text-[#26332e]">
{`GET /api/v1/platform/audit-log
  ?provider_id=&actor_user_id=&action=&entity_type=&from=&to=&per_page=
  -> 200 {
      data: [{
        id, provider_id,
        actor: { user_id, role },
        action, entity_type, entity_id,
        before, after, ip_address, occurred_at
      }],
      meta: { total, per_page, current_page, last_page }
    }
  gate: platform.admin
  source: provider_audit_log (the same table each centre's trail reads)`}
          </pre>
          <p className="mt-2 text-[11.5px] leading-5 text-[#8b9690]">
            السجل الحالي لكل مركز متاح الآن من شاشة المركز نفسها لمدير المركز.
          </p>
        </div>
      </div>
    </div>
  );
}
