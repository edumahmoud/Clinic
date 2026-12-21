"use client";

import {
  BadgeCheck,
  Building2,
  Check,
  ChevronLeft,
  ClipboardCheck,
  FileCheck2,
  Mail,
  MapPin,
  ShieldQuestion,
  Stethoscope,
  X,
} from "lucide-react";
import { useState } from "react";
import { Avatar, Modal, PageHeader, Progress, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { platformProviders } from "@/lib/data";
import type { PlatformProvider } from "@/lib/types";

export default function ActivationsPage() {
  const { toast } = useToast();
  const [selected, setSelected] = useState<PlatformProvider | null>(null);
  const [decision, setDecision] = useState<"approve" | "reject" | null>(null);
  const [reason, setReason] = useState("");

  const queue = platformProviders.filter((item) => item.status === "pending");

  const done = (item: PlatformProvider, action: "approve" | "reject") => {
    toast(action === "approve" ? "تمت الموافقة" : "تم رفض الطلب", `${item.name} — الإجراء مسجل في التدقيق.`);
    setDecision(null);
    setSelected(null);
    setReason("");
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="طلبات الانضمام"
        title="قائمة المراجعة"
        subtitle="مزوّدون جدد بانتظار التحقق من المستندات قبل فتح الحجوزات."
        actions={
          <button type="button" onClick={() => toast("تم تجهيز التقرير", "CSV — قائمة الانتظار.", "info")} className="btn btn-ghost">
            تصدير
          </button>
        }
      />

      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#fbf1dd] text-[#c98a24]">
            <ClipboardCheck size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">{queue.length}</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">طلبات معلّقة</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
            <FileCheck2 size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">4</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مستندات مكتملة</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
            <ShieldQuestion size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">36 ساعة</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">متوسط زمن المراجعة</p>
          </div>
        </div>
      </div>

      <div className="grid gap-4 xl:grid-cols-2">
        {queue.map((item) => (
          <section key={item.id} className="panel panel-hover p-5">
            <div className="flex items-start gap-3">
              <Avatar name={item.name} color="#c98a24" size={48} />
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <p className="truncate text-[15px] font-bold text-[#0b2321]">{item.name}</p>
                  <ToneBadge tone="amber">قيد المراجعة</ToneBadge>
                </div>
                <p className="mt-0.5 text-[11px] text-[#8b9690]">
                  {item.type} · {item.city} · {item.submitted}
                </p>
                <p className="mt-2 line-clamp-2 text-[11.5px] leading-5 text-[#66736d]">{item.note}</p>
              </div>
            </div>

            <div className="mt-4 grid grid-cols-2 gap-2">
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الفروع</p>
                <p className="mt-0.5 flex items-center gap-1 text-[12px] font-bold text-[#26332e]">
                  <Building2 size={12} /> {item.branches}
                </p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الأطباء</p>
                <p className="mt-0.5 flex items-center gap-1 text-[12px] font-bold text-[#26332e]">
                  <Stethoscope size={12} /> {item.doctors}
                </p>
              </div>
            </div>

            <div className="mt-3">
              <div className="mb-1.5 flex items-center justify-between text-[10.5px]">
                <span className="text-[#8b9690]">اكتمال المستندات</span>
                <span className="font-bold text-[#26332e]">80%</span>
              </div>
              <Progress value={80} tone="amber" height={6} />
            </div>

            <div className="mt-4 flex gap-2">
              <button type="button" onClick={() => { setSelected(item); setDecision("approve"); }} className="btn btn-primary flex-1">
                <Check size={15} /> موافقة
              </button>
              <button type="button" onClick={() => { setSelected(item); setDecision("reject"); }} className="btn btn-ghost flex-1">
                <X size={15} /> رفض
              </button>
            </div>
          </section>
        ))}
      </div>

      {queue.length === 0 ? (
        <div className="panel flex flex-col items-center py-12 text-center">
          <BadgeCheck size={30} className="text-[#0e8a74]" />
          <p className="mt-3 text-[14px] font-bold text-[#0b2321]">لا طلبات معلّقة</p>
          <p className="mt-1 text-[11.5px] text-[#8b9690]">كل الطلبات تمت مراجعتها.</p>
        </div>
      ) : null}

      <div className="mt-4 rounded-2xl border border-[#e6ebe6] bg-white p-4 text-[11.5px] leading-5 text-[#66736d]">
        <span className="font-bold text-[#0b2321]">قاعدة المراجعة:</span> لا يُفعّل مزوّد قبل التحقق من
        الترخيص التجاري والبطاقة الضريبية وسجلات الأطباء. التفعيل لا يمنح صلاحية سريرية لأحد.
      </div>

      <Modal
        open={decision !== null}
        onClose={() => setDecision(null)}
        title={decision === "approve" ? "الموافقة على الانضمام" : "رفض طلب الانضمام"}
        subtitle={selected?.name}
        footer={
          <>
            <button type="button" onClick={() => setDecision(null)} className="btn btn-ghost">
              إلغاء
            </button>
            <button
              type="button"
              onClick={() => selected && done(selected, decision ?? "approve")}
              className={`btn ${decision === "approve" ? "btn-primary" : "btn-danger"}`}
            >
              {decision === "approve" ? "تأكيد التفعيل" : "تأكيد الرفض"}
            </button>
          </>
        }
      >
        {decision === "approve" ? (
          <p className="text-[12.5px] leading-6 text-[#66736d]">
            سيُفعّل المزوّد ويصبح مرئيًا في السوق. سيصبح أول عضو مشرفًا على مركزه تلقائيًا، ويمكنه بعد ذلك
            إضافة فريقه.
          </p>
        ) : (
          <>
            <p className="text-[12.5px] leading-6 text-[#66736d]">
              سيُبلّغ المزوّد بالرفض، ويبقى طلبه قابلًا لإعادة التقديم بعد استكمال المستندات.
            </p>
            <label className="label mt-4">سبب الرفض</label>
            <textarea value={reason} onChange={(event) => setReason(event.target.value)} className="input resize-none" rows={3} placeholder="اكتب السبب…" />
          </>
        )}
      </Modal>
    </div>
  );
}
