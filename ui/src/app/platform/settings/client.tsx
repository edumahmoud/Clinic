"use client";

import { Info, SlidersHorizontal } from "lucide-react";
import { PageHeader, ToneBadge } from "@/components/ui";

const GATES = [
  { id: "G-01", name: "Merchant of record", desc: "هوية المتجر المسؤول عن التحصيل والعقود والاسترداد." },
  { id: "G-02", name: "سياسة العمولة", desc: "أساس الحساب والمُصدر ومعالجة الإلغاء." },
  { id: "G-03", name: "مشاركة السجل السريري", desc: "نص الموافقة، الإثبات، والاحتفاظ." },
  { id: "G-04", name: "المتابعون والقاصرون", desc: "التحقق من الولي ونطاق الصلاحية والسن." },
  { id: "G-05", name: "الحوكمة السريرية", desc: "اعتماد الحقائق المكتوبة وقواعد التصحيح." },
  { id: "G-06", name: "انتقال الموعد والدفع", desc: "التحصيل قبل بدء الزيارة — kill switch." },
  { id: "G-07", name: "أهداف السعة", desc: "أحمال الذروة والاستجابة." },
];

/**
 * The platform's own settings.
 *
 * The gates are switches on the server, read from configuration and enforced by middleware;
 * nothing in the API reads or writes their state, so this screen lists them as what they
 * are - decisions that live in the deployment - and offers no toggle it cannot save.
 */
export default function PlatformSettings() {
  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إدارة المنصة"
        title="إعدادات المنصة"
        subtitle="البوابات التي تفتح أو تغلق أجزاء من النظام، ومكان ضبطها."
      />

      <div className="panel p-5">
        <div className="flex items-start gap-3 rounded-2xl border border-[#f2e3c8] bg-[#fdf8ee] px-4 py-3">
          <span className="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-white text-[#c98a24]">
            <Info size={16} />
          </span>
          <div>
            <p className="text-[13px] font-bold text-[#8a6a1f]">لا يوجد مسار لإعدادات المنصة في الـAPI</p>
            <p className="mt-1 text-[12px] leading-6 text-[#8a6a1f]">
              حالة كل بوابة تُقرأ من إعدادات الخادم وتُفرض في الوسائط، ولا تُقرأ ولا تُكتب من الواجهة. لذلك هذه الشاشة
              تعرض البوابات كقائمة تعريفية فقط، بلا مفاتيح لا تحفظ شيئًا.
            </p>
          </div>
        </div>

        <div className="mt-5">
          <p className="mb-2 flex items-center gap-1.5 text-[12.5px] font-bold text-[#0b2321]">
            <SlidersHorizontal size={15} />
            البوابات
          </p>
          <ul className="space-y-1.5">
            {GATES.map((gate) => (
              <li key={gate.id} className="flex items-start gap-2 rounded-xl border border-[#e6ebe6] px-3 py-2">
                <ToneBadge tone="gray">{gate.id}</ToneBadge>
                <div className="min-w-0">
                  <p className="text-[12.5px] font-semibold text-[#26332e]">{gate.name}</p>
                  <p className="text-[11px] leading-5 text-[#8b9690]">{gate.desc}</p>
                </div>
              </li>
            ))}
          </ul>
        </div>

        <div className="mt-5">
          <p className="mb-2 text-[12.5px] font-bold text-[#0b2321]">المطلوب من الـAPI</p>
          <pre dir="ltr" className="overflow-x-auto rounded-xl bg-[#f7faf8] p-3 text-[11.5px] leading-6 text-[#26332e]">
{`GET  /api/v1/platform/settings      gate: platform.admin
  -> 200 { gates: [{ id: "G-01", label, state: "open"|"closed",
                    updated_at, updated_by }] }

PATCH /api/v1/platform/settings
  body: { gates: [{ id, state }] }
  -> 200 the same shape, and an audit row per change`}
          </pre>
        </div>
      </div>
    </div>
  );
}
