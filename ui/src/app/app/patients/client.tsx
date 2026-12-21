"use client";

import {
  CalendarDays,
  ChevronLeft,
  FileHeart,
  LockKeyhole,
  Mail,
  MapPin,
  Phone,
  Plus,
  Search,
  ShieldCheck,
  User2,
  Users,
} from "lucide-react";
import { useMemo, useState } from "react";
import { Avatar, PageHeader, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, branches, medicalRecords, patients, payments } from "@/lib/data";
import { canCapability } from "@/lib/permissions";
import { money, time12 } from "@/lib/format";
import type { Patient } from "@/lib/types";

export default function PatientsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [query, setQuery] = useState("");
  const [tab, setTab] = useState("all");
  const [selected, setSelected] = useState<Patient | null>(null);

  const filtered = useMemo(
    () =>
      patients.filter((patient) => {
        if (tab === "today" && !appointments.some((item) => item.patientId === patient.id)) return false;
        if (tab === "balance" && patient.balanceMinor <= 0) return false;
        return `${patient.name} ${patient.phone} ${patient.note ?? ""}`.includes(query.trim());
      }),
    [query, tab]
  );

  if (!profile) return null;

  const clinical = canCapability(profile, "clinical");
  const withBalance = patients.reduce((sum, patient) => sum + patient.balanceMinor, 0);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المرضى"
        title="سجل المرضى"
        subtitle="بيانات الاتصال والزيارات — والسجل الطبي يظهر فقط لمن يملك صلاحية clinical."
        actions={
          <>
            <button type="button" onClick={() => toast("تصدير قائمة المرضى", "CSV — بيانات الاتصال فقط.", "info")} className="btn btn-ghost">
              تصدير
            </button>
            <button type="button" onClick={() => toast("فتح ملف مريض جديد", "سيُطلب رقم الهاتف والاسم.", "info")} className="btn btn-primary">
              <Plus size={16} /> مريض جديد
            </button>
          </>
        }
      />

      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
            <Users size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">{patients.length}</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مريض مسجل</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
            <CalendarDays size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">
              {new Set(appointments.map((item) => item.patientId)).size}
            </p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مرضى اليوم</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#fbf1dd] text-[#c98a24]">
            <ShieldCheck size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">{money(withBalance)}</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مستحقات على المرضى</p>
          </div>
        </div>
      </div>

      <div className="panel p-4 sm:p-5">
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <Tabs
            tabs={[
              { id: "all", label: "الكل", count: patients.length },
              { id: "today", label: "زاروا اليوم", count: new Set(appointments.map((item) => item.patientId)).size },
              { id: "balance", label: "عليهم مستحق", count: patients.filter((patient) => patient.balanceMinor > 0).length },
            ]}
            value={tab}
            onChange={setTab}
          />
          <div className="relative">
            <Search size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="اسم أو رقم هاتف…"
              className="input search-input h-9 w-[220px] text-[12px]"
            />
          </div>
        </div>

        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
          {filtered.map((patient) => {
            const visits = appointments.filter((item) => item.patientId === patient.id);
            const records = medicalRecords.filter((item) => item.patientId === patient.id);
            return (
              <button
                key={patient.id}
                type="button"
                onClick={() => setSelected(patient)}
                className="panel-hover rounded-2xl border border-[#e6ebe6] bg-white p-3.5 text-start"
              >
                <div className="flex items-start gap-3">
                  <Avatar name={patient.name} color="#0e8a74" size={42} />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                      <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{patient.name}</p>
                      {patient.balanceMinor > 0 ? <ToneBadge tone="amber">مستحق</ToneBadge> : null}
                    </div>
                    <p className="mt-0.5 text-[11px] text-[#8b9690]">
                      {patient.age} سنة · {patient.gender} · {patient.visits} زيارة
                    </p>
                    <div className="mt-2 flex items-center gap-2 text-[10.5px] text-[#77837d]">
                      <Phone size={10} /> <span dir="ltr">{patient.phone}</span>
                    </div>
                  </div>
                </div>
                <div className="mt-3 flex items-center justify-between border-t border-[#eef2ee] pt-2.5 text-[10.5px]">
                  <span className="text-[#8b9690]">آخر زيارة: {patient.lastVisit}</span>
                  {records.length > 0 && clinical ? (
                    <span className="flex items-center gap-1 font-semibold text-[#0e5e57]">
                      <FileHeart size={11} /> {records.length} سجل
                    </span>
                  ) : (
                    <span className="text-[#b6c0ba]">{visits.length} زيارة</span>
                  )}
                </div>
              </button>
            );
          })}
        </div>
        {filtered.length === 0 ? <p className="py-10 text-center text-[13px] text-[#8b9690]">لا نتائج.</p> : null}
      </div>

      {selected ? (
        <PatientDrawer patient={selected} onClose={() => setSelected(null)} clinical={clinical} />
      ) : null}
    </div>
  );
}

function PatientDrawer({ patient, onClose, clinical }: { patient: Patient; onClose: () => void; clinical: boolean }) {
  const visits = appointments
    .filter((item) => item.patientId === patient.id)
    .sort((a, b) => a.time.localeCompare(b.time));
  const records = medicalRecords.filter((item) => item.patientId === patient.id);
  const patientPayments = payments.filter((item) => item.patientId === patient.id);
  const totalPaid = patientPayments.reduce((sum, item) => sum + item.amountMinor, 0);

  return (
    <div className="fixed inset-0 z-[60]">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/40 backdrop-blur-[2px]" onClick={onClose} />
      <aside className="absolute inset-y-0 left-0 w-full max-w-[460px] overflow-y-auto bg-white shadow-[0_0_60px_-20px_rgba(11,35,33,.4)]">
        <div className="flex items-center justify-between border-b border-[#eef2ee] p-5">
          <p className="section-label">ملف المريض</p>
          <button type="button" onClick={onClose} className="text-[12px] font-semibold text-[#8b9690] hover:text-[#0b2321]">
            إغلاق
          </button>
        </div>
        <div className="p-5">
          <div className="flex items-center gap-3">
            <Avatar name={patient.name} color="#0e8a74" size={52} />
            <div>
              <p className="text-[18px] font-bold text-[#0b2321]">{patient.name}</p>
              <p className="mt-0.5 text-[11.5px] text-[#77837d]">
                {patient.age} سنة · {patient.gender}
              </p>
            </div>
            {patient.balanceMinor > 0 ? (
              <span className="ms-auto rounded-full bg-[#fbf1dd] px-2.5 py-1 text-[10.5px] font-bold text-[#8d6414]">
                مستحق {money(patient.balanceMinor)}
              </span>
            ) : null}
          </div>

          <div className="mt-4 grid grid-cols-2 gap-2">
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">الهاتف</p>
              <p className="mt-0.5 flex items-center gap-1 text-[11.5px] font-semibold text-[#26332e]">
                <Phone size={11} /> <span dir="ltr">{patient.phone}</span>
              </p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">الفرع</p>
              <p className="mt-0.5 flex items-center gap-1 text-[11.5px] font-semibold text-[#26332e]">
                <MapPin size={11} /> {branches[0]?.short}
              </p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">إجمالي المدفوع</p>
              <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">{money(totalPaid)}</p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">عدد الزيارات</p>
              <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">{patient.visits}</p>
            </div>
          </div>

          {patient.note ? (
            <div className="mt-3 rounded-xl border border-[#fbf1dd] bg-[#fffdf8] p-3 text-[11.5px] leading-5 text-[#8d6414]">
              <span className="font-bold">ملاحظة: </span>
              {patient.note}
            </div>
          ) : null}

          <div className="mt-5">
            <p className="mb-2.5 text-[13px] font-bold text-[#0b2321]">زيارات اليوم</p>
            <div className="space-y-2">
              {visits.map((visit) => (
                <div key={visit.id} className="rounded-xl border border-[#eef2ee] p-2.5">
                  <div className="flex items-center justify-between">
                    <p className="text-[11.5px] font-semibold text-[#26332e]">
                      {time12(visit.time)} · {visit.ref}
                    </p>
                    <ToneBadge tone={visit.status === "completed" ? "green" : visit.status === "in_progress" ? "coral" : "sky"}>
                      {visit.status === "completed" ? "مكتمل" : visit.status === "in_progress" ? "في العيادة" : "مؤكد"}
                    </ToneBadge>
                  </div>
                </div>
              ))}
            </div>
          </div>

          <div className="mt-5">
            <p className="mb-2.5 text-[13px] font-bold text-[#0b2321]">السجل الطبي</p>
            {clinical ? (
              <div className="space-y-2">
                {records.map((record) => (
                  <div key={record.id} className="rounded-xl border border-[#eef2ee] p-3">
                    <p className="text-[12px] font-bold text-[#26332e]">{record.diagnosis}</p>
                    <p className="mt-1 text-[10.5px] text-[#8b9690]">{record.createdAt} · إصدار {record.version}</p>
                  </div>
                ))}
                {records.length === 0 ? <p className="text-[11.5px] text-[#8b9690]">لا سجلات طبية بعد.</p> : null}
              </div>
            ) : (
              <div className="flex items-center gap-2.5 rounded-xl border border-[#e6ebe6] bg-[#fafbf9] p-3 text-[11.5px] text-[#77837d]">
                <LockKeyhole size={15} className="text-[#c98a24]" />
                السجل الطبي مقفل — يتطلب صلاحية clinical. موظف الاستقبال يرى بيانات الحضور فقط.
              </div>
            )}
          </div>
        </div>
      </aside>
    </div>
  );
}
