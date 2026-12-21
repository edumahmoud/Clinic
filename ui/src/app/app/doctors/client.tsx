"use client";

import {
  Award,
  CalendarDays,
  Clock3,
  MapPin,
  Plus,
  Star,
  Stethoscope,
  User2,
} from "lucide-react";
import { useState } from "react";
import { Avatar, PageHeader, Progress, Tabs } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, branches, doctors } from "@/lib/data";
import { canManageStaff } from "@/lib/permissions";
import { time12 } from "@/lib/format";
import type { Doctor } from "@/lib/types";

export default function DoctorsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState("all");
  const [selected, setSelected] = useState<Doctor | null>(null);

  if (!profile) return null;
  const isDoctor = profile.roles.includes("doctor");
  const list = isDoctor ? doctors.filter((doctor) => doctor.id === "dr-sara") : doctors;

  const filtered = list.filter((doctor) => {
    if (filter === "all") return true;
    if (filter === "dokki") return doctor.branchId === "br-dokki";
    if (filter === "nasr") return doctor.branchId === "br-nasr";
    if (filter === "maadi") return doctor.branchId === "br-maadi";
    return true;
  });

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الأطباء"
        title={isDoctor ? "لوحة الطبيب" : "فريق الأطباء"}
        subtitle={
          isDoctor
            ? "مواعيدك، سجلاتك، وأوقات عملك — دون باقي أطباء المركز."
            : "ملفات الأطباء، التخصصات، وأوقات العمل في كل فرع."
        }
        actions={
          canManageStaff(profile) ? (
            <button type="button" onClick={() => toast("دعوة طبيب جديد", "سيصل رابط الانضمام بالبريد.", "info")} className="btn btn-primary">
              <Plus size={16} /> طبيب جديد
            </button>
          ) : null
        }
      />

      {!isDoctor ? (
        <div className="mb-4 flex flex-wrap gap-2">
          {[
            { id: "all", label: "كل التخصصات" },
            { id: "dokki", label: "الدقي" },
            { id: "nasr", label: "مدينة نصر" },
            { id: "maadi", label: "المعادي" },
          ].map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setFilter(item.id)}
              className={`rounded-full px-4 py-2 text-[12.5px] font-semibold transition ${
                filter === item.id ? "bg-[#0e5e57] text-white" : "border border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
              }`}
            >
              {item.label}
            </button>
          ))}
        </div>
      ) : null}

      <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
        {filtered.map((doctor) => {
          const today = appointments.filter((item) => item.doctorId === doctor.id);
          const branch = branches.find((item) => item.id === doctor.branchId);
          const completed = today.filter((item) => item.status === "completed").length;
          return (
            <div key={doctor.id} className="panel panel-hover p-4">
              <div className="flex items-start gap-3">
                <Avatar name={doctor.name} color={doctor.color} size={52} />
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-1.5">
                    <p className="truncate text-[15px] font-bold text-[#0b2321]">{doctor.name}</p>
                    <Award size={14} className="text-[#c98a24]" />
                  </div>
                  <p className="mt-0.5 text-[11.5px] text-[#77837d]">
                    {doctor.specialty} · {doctor.years} سنة خبرة
                  </p>
                  <div className="mt-1 flex items-center gap-1 text-[11px] text-[#8b9690]">
                    <Star size={11} className="fill-[#c98a24] text-[#c98a24]" />
                    <span className="font-bold text-[#26332e]">{doctor.rating}</span>
                    <span>({doctor.reviews})</span>
                  </div>
                </div>
                <span className="rounded-full bg-[#eef6f2] px-2.5 py-1 text-[10.5px] font-bold text-[#0e5e57]">
                  {today.length} مواعيد
                </span>
              </div>

              <div className="mt-4 grid grid-cols-2 gap-2">
                <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                  <p className="text-[10.5px] text-[#8b9690]">الفرع</p>
                  <p className="mt-0.5 flex items-center gap-1 text-[11.5px] font-bold text-[#26332e]">
                    <MapPin size={11} /> {branch?.short}
                  </p>
                </div>
                <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                  <p className="text-[10.5px] text-[#8b9690]">أقرب موعد</p>
                  <p className="mt-0.5 text-[11.5px] font-bold text-[#26332e]">{doctor.nextSlot}</p>
                </div>
              </div>

              <div className="mt-3">
                <div className="mb-1 flex items-center justify-between text-[10.5px]">
                  <span className="text-[#8b9690]">إنجاز اليوم</span>
                  <span className="font-bold text-[#26332e]">{today.length ? Math.round((completed / today.length) * 100) : 0}%</span>
                </div>
                <Progress value={today.length ? (completed / today.length) * 100 : 0} tone="green" height={6} />
              </div>

              <button
                type="button"
                onClick={() => setSelected(doctor)}
                className="btn btn-ghost btn-sm mt-3 w-full"
              >
                <User2 size={14} /> عرض الملف
              </button>
            </div>
          );
        })}
      </div>

      {selected ? <DoctorDrawer doctor={selected} onClose={() => setSelected(null)} /> : null}
    </div>
  );
}

function DoctorDrawer({ doctor, onClose }: { doctor: Doctor; onClose: () => void }) {
  const today = appointments.filter((item) => item.doctorId === doctor.id);
  const branch = branches.find((item) => item.id === doctor.branchId);
  return (
    <div className="fixed inset-0 z-[60]">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/40 backdrop-blur-[2px]" onClick={onClose} />
      <aside className="absolute inset-y-0 left-0 w-full max-w-[460px] overflow-y-auto bg-white shadow-[0_0_60px_-20px_rgba(11,35,33,.4)]">
        <div className="flex items-center justify-between border-b border-[#eef2ee] p-5">
          <p className="section-label">ملف الطبيب</p>
          <button type="button" onClick={onClose} className="text-[12px] font-semibold text-[#8b9690] hover:text-[#0b2321]">
            إغلاق
          </button>
        </div>
        <div className="p-5">
          <div className="flex items-center gap-3">
            <Avatar name={doctor.name} color={doctor.color} size={56} />
            <div>
              <p className="text-[18px] font-bold text-[#0b2321]">{doctor.name}</p>
              <p className="mt-0.5 text-[12px] text-[#77837d]">
                {doctor.specialty} · {branch?.short}
              </p>
              <div className="mt-1 flex items-center gap-1 text-[11.5px] text-[#8b9690]">
                <Star size={11} className="fill-[#c98a24] text-[#c98a24]" />
                {doctor.rating} ({doctor.reviews} تقييم)
              </div>
            </div>
          </div>

          <div className="mt-4 grid grid-cols-3 gap-2">
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">سنوات</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#26332e]">{doctor.years}</p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">مواعيد اليوم</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#26332e]">{doctor.todayCount}</p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10.5px] text-[#8b9690]">التقييم</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#26332e]">{doctor.rating}</p>
            </div>
          </div>

          <div className="mt-5">
            <p className="mb-2 text-[13px] font-bold text-[#0b2321]">مواعيد اليوم</p>
            <div className="space-y-1.5">
              {today.map((item) => (
                <div key={item.id} className="flex items-center gap-2.5 rounded-xl border border-[#eef2ee] p-2.5">
                  <span className="w-[52px] text-[11.5px] font-bold text-[#0e5e57]">{time12(item.time)}</span>
                  <span className="flex-1 text-[11.5px] font-semibold text-[#26332e]">{item.ref}</span>
                  <span className="text-[10.5px] text-[#8b9690]">{item.duration} د</span>
                </div>
              ))}
              {today.length === 0 ? <p className="text-[11.5px] text-[#8b9690]">لا مواعيد اليوم.</p> : null}
            </div>
          </div>

          <div className="mt-5 rounded-2xl border border-[#eef2ee] p-3">
            <p className="mb-2 flex items-center gap-1.5 text-[12.5px] font-bold text-[#0b2321]">
              <Clock3 size={13} /> مواعيد العمل
            </p>
            <div className="space-y-1.5 text-[11px] text-[#77837d]">
              <div className="flex justify-between">
                <span>السبت — الأربعاء</span>
                <span className="font-semibold text-[#26332e]">9:00 ص — 5:00 م</span>
              </div>
              <div className="flex justify-between">
                <span>الخميس</span>
                <span className="font-semibold text-[#26332e]">10:00 ص — 2:00 م</span>
              </div>
              <div className="flex justify-between">
                <span>الجمعة</span>
                <span className="font-semibold text-[#c98a24]">إجازة</span>
              </div>
            </div>
          </div>

          <div className="mt-4 flex gap-2">
            <button type="button" className="btn btn-primary flex-1">
              <CalendarDays size={15} /> جدول الطبيب
            </button>
            <button type="button" onClick={onClose} className="btn btn-ghost">
              إغلاق
            </button>
          </div>
        </div>
      </aside>
    </div>
  );
}
