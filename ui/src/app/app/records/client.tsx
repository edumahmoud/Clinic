"use client";

import {
  FileHeart,
  LockKeyhole,
  Plus,
  Search,
  ShieldCheck,
  Stethoscope,
  User2,
} from "lucide-react";
import { useState } from "react";
import { Avatar, Modal, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, medicalRecords, patients } from "@/lib/data";
import { canWriteClinical } from "@/lib/permissions";

export default function RecordsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [query, setQuery] = useState("");
  const [selectedId, setSelectedId] = useState(medicalRecords[0]?.id ?? "");
  const [createOpen, setCreateOpen] = useState(false);
  const [diagnosis, setDiagnosis] = useState("");
  const [notes, setNotes] = useState("");

  if (!profile) return null;

  const canWrite = canWriteClinical(profile);
  const records = medicalRecords.filter((record) => {
    const patient = patients.find((entry) => entry.id === record.patientId);
    return `${patient?.name ?? ""} ${record.diagnosis}`.includes(query.trim());
  });
  const selected = medicalRecords.find((record) => record.id === selectedId) ?? records[0];

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="السجلات الطبية"
        title="الملف السريري"
        subtitle="سجل واحد لكل زيارة — لا يُعدّل، بل يُصحّح بإصدار جديد، مع سجل وصول كامل."
        actions={
          <button type="button" onClick={() => setCreateOpen(true)} className="btn btn-primary" disabled={!canWrite}>
            <Plus size={16} /> سجل جديد
          </button>
        }
      />

      <div className="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-[#dfeae4] bg-[#fbfdfb] px-4 py-3">
        <ShieldCheck size={18} className="text-[#0e5e57]" />
        <p className="text-[11.5px] leading-5 text-[#66736d]">
          <span className="font-bold text-[#0b2321]">وصول سريري:</span> يظهر هذا القسم لصاحب صلاحية clinical فقط.
          كل قراءة تُسجّل في سجل الوصول، ولا يُعرض أي محتوى في صفحات الاستقبال أو المالية.
        </p>
        {!canWrite ? <ToneBadge tone="amber">قراءة فقط</ToneBadge> : null}
      </div>

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel p-4 xl:col-span-7">
          <div className="relative mb-3">
            <Search size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="ابحث باسم المريض أو التشخيص…"
              className="input search-input h-10 text-[12px]"
            />
          </div>

          <div className="space-y-2">
            {records.map((record) => {
              const patient = patients.find((entry) => entry.id === record.patientId);
              const visit = appointments.find((entry) => entry.id === record.appointmentId);
              const active = record.id === selected?.id;
              return (
                <button
                  key={record.id}
                  type="button"
                  onClick={() => setSelectedId(record.id)}
                  className={`w-full rounded-xl border p-3 text-start transition ${
                    active ? "border-[#0e5e57] bg-[#f0f8f4]" : "border-[#eef2ee] hover:bg-[#fafcf9]"
                  }`}
                >
                  <div className="flex items-start gap-2.5">
                    <Avatar name={patient?.name ?? ""} color="#0e8a74" size={36} />
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-2">
                        <p className="truncate text-[12.5px] font-bold text-[#0b2321]">{patient?.name}</p>
                        <ToneBadge tone={record.sensitivity === "حساس" ? "amber" : "gray"}>{record.sensitivity}</ToneBadge>
                      </div>
                      <p className="mt-0.5 truncate text-[11px] text-[#77837d]">{record.diagnosis}</p>
                      <div className="mt-1 flex items-center gap-2 text-[10px] text-[#9aa59f]">
                        <span className="font-mono">{visit?.ref}</span>
                        <span>·</span>
                        <span>{record.createdAt}</span>
                        <span>·</span>
                        <span>إصدار {record.version}</span>
                      </div>
                    </div>
                    <FileHeart size={16} className={active ? "text-[#0e5e57]" : "text-[#c9d8d0]"} />
                  </div>
                </button>
              );
            })}
            {records.length === 0 ? <p className="py-8 text-center text-[12px] text-[#8b9690]">لا سجلات مطابقة.</p> : null}
          </div>
        </section>

        <section className="panel p-5 xl:col-span-5">
          {selected ? (
            <>
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="section-label">السجل المفتوح</p>
                  <p className="mt-1 font-mono text-[12px] font-bold text-[#0e5e57]">{selected.id.toUpperCase()}</p>
                </div>
                <ToneBadge tone={selected.sensitivity === "حساس" ? "amber" : "green"}>{selected.sensitivity}</ToneBadge>
              </div>

              <div className="mt-4 flex items-center gap-3">
                <Avatar
                  name={patients.find((entry) => entry.id === selected.patientId)?.name ?? ""}
                  color="#0e8a74"
                  size={44}
                />
                <div>
                  <p className="text-[15px] font-bold text-[#0b2321]">
                    {patients.find((entry) => entry.id === selected.patientId)?.name}
                  </p>
                  <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                    {appointments.find((entry) => entry.id === selected.appointmentId)?.ref} · {selected.createdAt}
                  </p>
                </div>
              </div>

              <div className="mt-4 rounded-2xl border border-[#eef2ee] p-3.5">
                <p className="text-[10.5px] font-bold text-[#8b9690]">التشخيص</p>
                <p className="mt-1 text-[13px] font-bold leading-6 text-[#0b2321]">{selected.diagnosis}</p>
                <p className="mt-2 text-[10.5px] font-bold text-[#8b9690]">الملاحظات</p>
                <p className="mt-1 text-[11.5px] leading-5 text-[#4c5b55]">{selected.notes}</p>
                <p className="mt-2 text-[10.5px] font-bold text-[#8b9690]">الخطة</p>
                <p className="mt-1 text-[11.5px] leading-5 text-[#0e5e57]">{selected.plan}</p>
              </div>

              <div className="mt-4">
                <p className="mb-2.5 text-[12px] font-bold text-[#0b2321]">سلسلة الإصدارات</p>
                <div className="space-y-2">
                  {[...Array(selected.version)].map((_, index) => (
                    <div key={index} className="flex items-center gap-2.5">
                      <span className="grid size-6 place-items-center rounded-full bg-[#eef6f2] text-[10px] font-bold text-[#0e5e57]">
                        {index + 1}
                      </span>
                      <span className="text-[11px] text-[#66736d]">
                        {index === 0 ? "الإصدار الأصلي — إنشاء السجل" : "تصحيح بإصدار جديد — بدون تعديل الأصل"}
                      </span>
                    </div>
                  ))}
                </div>
              </div>

              <div className="mt-4 grid grid-cols-2 gap-2">
                <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                  <p className="text-[10.5px] text-[#8b9690]">الطبيب</p>
                  <p className="mt-0.5 text-[11.5px] font-bold text-[#26332e]">د. سارة عبد الرحمن</p>
                </div>
                <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                  <p className="text-[10.5px] text-[#8b9690]">آخر وصول</p>
                  <p className="mt-0.5 text-[11.5px] font-bold text-[#26332e]">اليوم 10:50</p>
                </div>
              </div>

              {canWrite ? (
                <div className="mt-4 flex gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setCreateOpen(true);
                      setDiagnosis("تصحيح: " + selected.diagnosis);
                    }}
                    className="btn btn-primary flex-1"
                  >
                    إصدار تصحيحي
                  </button>
                  <button type="button" onClick={() => toast("تم تجهيز التصدير", "PDF — السجل الكامل.", "info")} className="btn btn-ghost">
                    تصدير
                  </button>
                </div>
              ) : (
                <p className="mt-4 rounded-xl bg-[#f0f5f1] px-3 py-2 text-center text-[11px] font-semibold text-[#66736d]">
                  قراءة فقط — لا صلاحية لإنشاء إصدار جديد.
                </p>
              )}
            </>
          ) : null}
        </section>
      </div>

      <Modal
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        title="سجل طبي جديد"
        subtitle="يُكتب إصدار جديد؛ لا يُعدّل السجل الأصلي أبدًا."
        footer={
          <>
            <button type="button" onClick={() => setCreateOpen(false)} className="btn btn-ghost">
              إلغاء
            </button>
            <button
              type="button"
              onClick={() => {
                if (!diagnosis.trim()) {
                  toast("التشخيص مطلوب", "أدخل التشخيص قبل الحفظ.", "warning");
                  return;
                }
                toast("تم حفظ السجل", "إصدار جديد — سيُظهر في سلسلة الإصدارات.");
                setCreateOpen(false);
                setDiagnosis("");
                setNotes("");
              }}
              className="btn btn-primary"
            >
              حفظ الإصدار
            </button>
          </>
        }
      >
        <div className="space-y-4">
          <div>
            <label className="label">التشخيص</label>
            <input value={diagnosis} onChange={(event) => setDiagnosis(event.target.value)} className="input" placeholder="مثال: ارتفاع ضغط الدم" />
          </div>
          <div>
            <label className="label">الملاحظات السريرية</label>
            <textarea value={notes} onChange={(event) => setNotes(event.target.value)} rows={4} className="input resize-none" placeholder="الفحص، القياسات، والقرار…" />
          </div>
          <div className="flex items-start gap-2 rounded-xl border border-[#e6ebe6] bg-[#fafbf9] p-3 text-[11px] leading-5 text-[#77837d]">
            <LockKeyhole size={14} className="mt-0.5 shrink-0 text-[#c98a24]" />
            السجل يُربط بالزيارة المفتوحة، ولا يمكن لغير الطبيب المعالج تعديله. الحذف غير متاح — التصحيح فقط.
          </div>
        </div>
      </Modal>
    </div>
  );
}
