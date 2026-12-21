"use client";

import {
  CalendarDays,
  ChevronLeft,
  ChevronRight,
  Clock3,
  Coffee,
  Download,
  LockKeyhole,
  Plus,
  Stethoscope,
} from "lucide-react";
import { useMemo, useState } from "react";
import { Avatar, PageHeader, Progress } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, branches, doctors } from "@/lib/data";
import { isReadOnlyScreen } from "@/lib/permissions";
import { time12 } from "@/lib/format";

const DAYS = [
  { id: "sat", label: "السبت", date: "19 ديس" },
  { id: "sun", label: "الأحد", date: "20 ديس" },
  { id: "mon", label: "الاثنين", date: "21 ديس", today: true },
  { id: "tue", label: "الثلاثاء", date: "22 ديس" },
  { id: "wed", label: "الأربعاء", date: "23 ديس" },
  { id: "thu", label: "الخميس", date: "24 ديس" },
  { id: "fri", label: "الجمعة", date: "25 ديس" },
];

const HOURS = ["09:00", "10:00", "11:00", "12:00", "13:00", "14:00", "15:00", "16:00", "17:00"];

export default function SchedulePage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [doctorId, setDoctorId] = useState(profile?.roles.includes("doctor") ? "dr-sara" : "dr-sara");
  const [week, setWeek] = useState(0);

  const doctor = doctors.find((item) => item.id === doctorId) ?? doctors[0];
  const readOnly = profile ? isReadOnlyScreen(profile, "schedule") : true;

  const todayBookings = useMemo(() => appointments.filter((item) => item.doctorId === doctor.id), [doctor.id]);

  if (!profile) return null;

  const cellState = (dayId: string, hour: string): "booked" | "open" | "off" => {
    if (dayId === "fri") return "off";
    if (dayId === "thu" && ["15:00", "16:00", "17:00"].includes(hour)) return "off";
    const index = DAYS.findIndex((day) => day.id === dayId);
    const hourIndex = HOURS.indexOf(hour);
    const seed = (index * 7 + hourIndex * 3) % 11;
    if (dayId === "mon") {
      return todayBookings.some((item) => item.time.startsWith(hour.slice(0, 2))) ? "booked" : "open";
    }
    return seed === 2 || seed === 7 ? "booked" : "open";
  };

  const bookedCount = DAYS.reduce(
    (sum, day) => sum + HOURS.filter((hour) => cellState(day.id, hour) === "booked").length,
    0
  );

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الجدول الأسبوعي"
        title="أوقات العمل والحجوزات"
        subtitle="خط أسبوعي لكل طبيب — المتاح، المحجوز، والإجازات — بوقت الفرع المحلي."
        actions={
          <>
            <button type="button" onClick={() => toast("تم تنزيل الجدول", "PDF — أسبوع 21–25 ديسمبر.", "info")} className="btn btn-ghost">
              <Download size={16} /> تنزيل
            </button>
            <button
              type="button"
              onClick={() => toast("فتح محرر الجدول", "تعديل أوقات الطبيب وأيام الإجازة.", "info")}
              className="btn btn-primary"
              disabled={readOnly}
            >
              <Plus size={16} /> تعديل الجدول
            </button>
          </>
        }
      />

      {readOnly ? (
        <div className="mb-4 flex items-center gap-2 rounded-2xl border border-[#e6ebe6] bg-[#fafbf9] px-4 py-3 text-[12.5px] font-semibold text-[#66736d]">
          <LockKeyhole size={15} /> هذا الدور يقرأ الجدول فقط — التعديل يتطلب صلاحية clinical.
        </div>
      ) : null}

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {doctors.map((item) => (
          <button
            key={item.id}
            type="button"
            onClick={() => setDoctorId(item.id)}
            className={`flex items-center gap-2 rounded-full border px-2 py-1.5 text-[12px] font-semibold transition ${
              doctorId === item.id ? "border-[#0e5e57] bg-[#eef7f3] text-[#0b5b52]" : "border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
            }`}
          >
            <Avatar name={item.name} color={item.color} size={22} />
            {item.name.replace("د. ", "د. ")}
          </button>
        ))}
      </div>

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel overflow-hidden xl:col-span-9">
          <div className="flex items-center justify-between border-b border-[#eef2ee] px-4 py-3">
            <div className="flex items-center gap-3">
              <Avatar name={doctor.name} color={doctor.color} size={36} />
              <div>
                <p className="text-[14px] font-bold text-[#0b2321]">{doctor.name}</p>
                <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{doctor.specialty} · {branches.find((branch) => branch.id === doctor.branchId)?.short}</p>
              </div>
            </div>
            <div className="flex items-center gap-1">
              <button type="button" onClick={() => setWeek((value) => value - 1)} className="grid size-8 place-items-center rounded-lg border border-[#e6ebe6] text-[#66736d] hover:bg-[#f0f5f1]">
                <ChevronRight size={15} />
              </button>
              <span className="px-2 text-[11.5px] font-semibold text-[#4c5b55]">19–25 ديسمبر</span>
              <button type="button" onClick={() => setWeek((value) => value + 1)} className="grid size-8 place-items-center rounded-lg border border-[#e6ebe6] text-[#66736d] hover:bg-[#f0f5f1]">
                <ChevronLeft size={15} />
              </button>
            </div>
          </div>

          <div className="overflow-x-auto">
            <div className="min-w-[760px]">
              <div className="grid grid-cols-[52px_repeat(7,1fr)] border-b border-[#eef2ee] bg-[#fafbf9]">
                <div />
                {DAYS.map((day) => (
                  <div key={day.id} className={`px-2 py-2.5 text-center ${day.today ? "bg-[#eef7f3]" : ""}`}>
                    <p className={`text-[11px] font-bold ${day.today ? "text-[#0e5e57]" : "text-[#66736d]"}`}>{day.label}</p>
                    <p className={`mt-0.5 text-[10px] ${day.today ? "font-bold text-[#0e5e57]" : "text-[#9aa59f]"}`}>{day.date}</p>
                  </div>
                ))}
              </div>

              {HOURS.map((hour) => (
                <div key={hour} className="grid grid-cols-[52px_repeat(7,1fr)] border-b border-[#f1f4f1] last:border-0">
                  <div className="flex items-center justify-center border-e border-[#eef2ee] bg-[#fafbf9] px-1 py-2">
                    <span className="text-[10px] font-semibold text-[#8b9690]">{time12(hour)}</span>
                  </div>
                  {DAYS.map((day) => {
                    const state = cellState(day.id, hour);
                    return (
                      <div key={`${day.id}-${hour}`} className={`border-e border-[#f1f4f1] p-1 last:border-0 ${day.today ? "bg-[#fbfdfb]" : ""}`}>
                        <div
                          className={`rounded-lg px-1.5 py-2 text-[9.5px] font-semibold leading-3 ${
                            state === "off"
                              ? "bg-[#f4f1ea] text-[#a99c85]"
                              : state === "booked"
                                ? "bg-[#e7f1ee] text-[#0e5e57] ring-1 ring-[#cfe6de]"
                                : "bg-white text-[#b6c0ba] ring-1 ring-dashed ring-[#e6ebe6]"
                          }`}
                        >
                          {state === "off" ? "إجازة" : state === "booked" ? "محجوز" : "متاح"}
                        </div>
                      </div>
                    );
                  })}
                </div>
              ))}
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-4 border-t border-[#eef2ee] px-4 py-3 text-[10.5px] text-[#77837d]">
            <span className="flex items-center gap-1.5">
              <span className="size-2.5 rounded bg-[#e7f1ee] ring-1 ring-[#cfe6de]" /> محجوز
            </span>
            <span className="flex items-center gap-1.5">
              <span className="size-2.5 rounded bg-white ring-1 ring-dashed ring-[#c9d8d0]" /> متاح
            </span>
            <span className="flex items-center gap-1.5">
              <span className="size-2.5 rounded bg-[#f4f1ea]" /> إجازة
            </span>
            <span className="ms-auto flex items-center gap-1 text-[#0e5e57]">
              <Clock3 size={11} /> كل الأوقات بتوقيت القاهرة
            </span>
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-3">
          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">ملخص الأسبوع</h2>
            <div className="mt-4 space-y-3.5">
              <div>
                <div className="mb-1.5 flex items-center justify-between text-[12px]">
                  <span className="text-[#66736d]">ساعات العمل</span>
                  <span className="font-bold text-[#0b2321]">24 ساعة</span>
                </div>
                <Progress value={72} tone="green" height={6} />
              </div>
              <div>
                <div className="mb-1.5 flex items-center justify-between text-[12px]">
                  <span className="text-[#66736d]">الحجوزات المؤكدة</span>
                  <span className="font-bold text-[#0b2321]">{bookedCount} فترة</span>
                </div>
                <Progress value={58} tone="sky" height={6} />
              </div>
              <div>
                <div className="mb-1.5 flex items-center justify-between text-[12px]">
                  <span className="text-[#66736d]">أيام الإجازة</span>
                  <span className="font-bold text-[#0b2321]">1.5 يوم</span>
                </div>
                <Progress value={24} tone="amber" height={6} />
              </div>
            </div>
          </section>

          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">قواعد الطبيب</h2>
            <div className="mt-3 space-y-2.5 text-[11.5px] text-[#77837d]">
              <div className="flex items-center justify-between">
                <span>مدة الاستشارة</span>
                <span className="font-bold text-[#26332e]">30 دقيقة</span>
              </div>
              <div className="flex items-center justify-between">
                <span>الحد اليومي</span>
                <span className="font-bold text-[#26332e]">12 موعدًا</span>
              </div>
              <div className="flex items-center justify-between">
                <span>استراحة الغداء</span>
                <span className="font-bold text-[#26332e]">2:00–3:00 م</span>
              </div>
              <div className="flex items-center justify-between">
                <span>قبول الحجز الفوري</span>
                <span className="font-bold text-[#0e8a74]">مفعّل</span>
              </div>
            </div>
          </section>

          <section className="rounded-2xl bg-[#0e5e57] p-4 text-white">
            <div className="flex items-center gap-2">
              <Coffee size={16} className="text-[#8ee6d1]" />
              <p className="text-[13px] font-bold">تنبيه الإجازة</p>
            </div>
            <p className="mt-1.5 text-[11px] leading-5 text-[#b7d2ca]">
              الجمعة إجازة كاملة، والخميس حتى 2:00 م فقط. الحجز في هذه الفترات محظور على التطبيق.
            </p>
          </section>
        </div>
      </div>
    </div>
  );
}
