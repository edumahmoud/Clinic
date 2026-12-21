"use client";

import {
  Activity,
  ArrowUpLeft,
  CalendarDays,
  Check,
  Clock3,
  CreditCard,
  FileHeart,
  HeartPulse,
  MapPin,
  Phone,
  Stethoscope,
  User2,
  Wallet,
} from "lucide-react";
import { Avatar, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { appointments, doctors, medicalRecords, payments, services } from "@/lib/data";
import { end12, money, time12 } from "@/lib/format";

export default function PatientPortal() {
  const { profile } = useSession();

  if (!profile) return null;

  const patientId = "pt-nour";
  const myAppointments = appointments.filter((item) => item.patientId === patientId);
  const next = myAppointments.find((item) => item.status === "confirmed" || item.status === "in_progress") ?? myAppointments[0];
  const nextDoctor = doctors.find((item) => item.id === next?.doctorId);
  const nextService = services.find((item) => item.id === next?.serviceId);
  const myRecord = medicalRecords.find((item) => item.patientId === patientId);
  const myPayments = [
    { id: "pp-1", label: "استشارة قلب", date: "14 ديسمبر", amountMinor: 35000, receipt: "RCP-0998" },
    { id: "pp-2", label: "تحاليل شاملة", date: "2 ديسمبر", amountMinor: 55000, receipt: "RCP-0971" },
    { id: "pp-3", label: "كشف جلدية", date: "18 نوفمبر", amountMinor: 30000, receipt: "RCP-0942" },
  ];
  const pastVisits = [
    { doctor: "د. سارة عبد الرحمن", service: "استشارة قلب", date: "14 ديسمبر", diagnosis: "متابعة ضغط — مستقر" },
    { doctor: "د. مريم خالد", service: "كشف جلدية", date: "18 نوفمبر", diagnosis: "جفاف جلدي — تحسن" },
    { doctor: "د. أحمد فوزي", service: "تنظيف أسنان", date: "3 أكتوبر", diagnosis: "تنظيف روتيني" },
  ];

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="بوابة المريض"
        title={`أهلًا، ${profile.name}`}
        subtitle="مواعيدك وسجلك ومدفوعاتك — كل ما يخصك في مكان واحد."
        actions={
          <a href="#book" className="btn btn-primary">
            <CalendarDays size={16} /> حجز موعد
          </a>
        }
      />

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="sidebar-bg relative overflow-hidden rounded-[26px] p-6 text-white xl:col-span-7">
          <div className="dot-pattern absolute inset-0 opacity-30" />
          <div className="absolute -left-16 -top-16 size-64 rounded-full border border-white/10" />
          <div className="relative">
            <div className="flex items-center gap-2 text-[11.5px] font-semibold text-[#9fd9cc]">
              <Clock3 size={13} /> موعدك القادم
            </div>
            <h2 className="mt-2 text-[23px] font-bold leading-snug">{nextService?.name}</h2>
            <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div>
                <p className="text-[10.5px] text-[#9dbcb5]">الطبيب</p>
                <p className="mt-0.5 text-[13.5px] font-bold">{nextDoctor?.name}</p>
              </div>
              <div>
                <p className="text-[10.5px] text-[#9dbcb5]">اليوم</p>
                <p className="mt-0.5 text-[13.5px] font-bold">{time12(next?.time ?? "11:40")}</p>
              </div>
              <div>
                <p className="text-[10.5px] text-[#9dbcb5]">المدة</p>
                <p className="mt-0.5 text-[13.5px] font-bold">{next?.duration} دقيقة</p>
              </div>
              <div>
                <p className="text-[10.5px] text-[#9dbcb5]">الفرع</p>
                <p className="mt-0.5 flex items-center gap-1 text-[13.5px] font-bold">
                  <MapPin size={12} /> الدقي
                </p>
              </div>
            </div>
            <div className="mt-5 flex flex-wrap gap-2">
              <button className="btn bg-white text-[#0b5b52] shadow-sm hover:bg-[#eef7f3]">
                <Check size={15} /> تأكيد الحضور
              </button>
              <button className="btn border border-white/15 bg-white/10 text-white hover:bg-white/15">
                <Phone size={15} /> الاتصال بالعيادة
              </button>
              <span className="ms-auto self-center font-mono text-[11px] text-[#9dbcb5]">{next?.ref}</span>
            </div>
          </div>
        </section>

        <div className="grid grid-cols-2 gap-3 xl:col-span-5">
          {[
            { label: "مواعيد قادمة", value: "2", icon: CalendarDays, color: "#0e5e57" },
            { label: "زيارات سابقة", value: "6", icon: Activity, color: "#3a7fc1" },
            { label: "مستحق اليوم", value: "350 ج.م", icon: Wallet, color: "#c98a24" },
            { label: "سجلات طبية", value: "1", icon: FileHeart, color: "#dd6a56" },
          ].map((item) => {
            const Icon = item.icon;
            return (
              <div key={item.label} className="panel flex flex-col justify-between p-4">
                <span className="grid size-9 place-items-center rounded-xl" style={{ background: `${item.color}14`, color: item.color }}>
                  <Icon size={17} />
                </span>
                <div className="mt-3">
                  <p className="text-[20px] font-bold leading-none text-[#0b2321]">{item.value}</p>
                  <p className="mt-1 text-[10.5px] font-semibold text-[#77837d]">{item.label}</p>
                </div>
              </div>
            );
          })}
        </div>
      </div>

      <div className="mt-5 grid gap-4 xl:grid-cols-12">
        <section id="appointments" className="panel p-5 xl:col-span-7">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">مواعيدي</h2>
            <span className="chip chip-mint">{myAppointments.length} مواعيد اليوم</span>
          </div>
          <div className="space-y-2">
            {myAppointments.map((item) => {
              const doctor = doctors.find((entry) => entry.id === item.doctorId);
              const service = services.find((entry) => entry.id === item.serviceId);
              return (
                <div key={item.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-[#eef2ee] p-3">
                  <Avatar name={doctor?.name ?? ""} color={doctor?.color} size={38} />
                  <div className="min-w-0 flex-1">
                    <p className="text-[12.5px] font-bold text-[#26332e]">{service?.name}</p>
                    <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                      {doctor?.name} · {time12(item.time)}–{end12(item.time, item.duration)}
                    </p>
                  </div>
                  <StatusBadge status={item.status} />
                  <span className="text-[11.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                </div>
              );
            })}
          </div>

          <div id="book" className="mt-5 rounded-2xl border border-dashed border-[#c9d8d0] bg-[#fbfcfa] p-4">
            <div className="flex items-center gap-2">
              <Stethoscope size={16} className="text-[#0e5e57]" />
              <p className="text-[13.5px] font-bold text-[#0b2321]">احجز زيارة جديدة</p>
            </div>
            <p className="mt-1 text-[11px] text-[#8b9690]">اختر التخصص ثم الطبيب والوقت المناسب.</p>
            <div className="mt-3 flex flex-wrap gap-2">
              {["القلب", "الأسنان", "الجلدية", "الأطفال"].map((item) => (
                <button key={item} className="btn btn-ghost btn-sm">
                  {item}
                </button>
              ))}
            </div>
          </div>
        </section>

        <section id="records" className="panel p-5 xl:col-span-5">
          <div className="flex items-center gap-2">
            <FileHeart size={17} className="text-[#dd6a56]" />
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">سجلّي الطبي</h2>
          </div>
          <p className="mt-1 text-[10.5px] leading-4 text-[#8b9690]">
            سجلك يظهر لك وحدك. كل وصول من طبيبك يُسجّل في سجل الوصول.
          </p>
          {myRecord ? (
            <div className="mt-4 rounded-xl border border-[#eef2ee] p-3.5">
              <div className="flex items-center justify-between">
                <p className="text-[12.5px] font-bold text-[#26332e]">{myRecord.diagnosis}</p>
                <ToneBadge tone="green">{myRecord.sensitivity}</ToneBadge>
              </div>
              <p className="mt-1.5 text-[11px] leading-5 text-[#66736d]">{myRecord.notes}</p>
              <p className="mt-2 text-[10.5px] leading-4 text-[#0e5e57]">
                <span className="font-bold">الخطة: </span>
                {myRecord.plan}
              </p>
            </div>
          ) : null}

          <div className="mt-4">
            <p className="mb-2 text-[12px] font-bold text-[#0b2321]">زيارات سابقة</p>
            <div className="space-y-2">
              {pastVisits.map((visit, index) => (
                <div key={index} className="rounded-xl border border-[#eef2ee] p-2.5">
                  <div className="flex items-center justify-between">
                    <p className="text-[11px] font-semibold text-[#26332e]">{visit.doctor}</p>
                    <span className="text-[9.5px] text-[#9aa59f]">{visit.date}</span>
                  </div>
                  <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                    {visit.service} · {visit.diagnosis}
                  </p>
                </div>
              ))}
            </div>
          </div>
        </section>

        <section id="payments" className="panel p-5 xl:col-span-7">
          <div className="mb-4 flex items-center gap-2">
            <Wallet size={17} className="text-[#0e5e57]" />
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">مدفوعاتي</h2>
          </div>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>الخدمة</th>
                  <th>التاريخ</th>
                  <th>المبلغ</th>
                  <th>الإيصال</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {myPayments.map((row) => (
                  <tr key={row.id}>
                    <td className="text-[12px] font-semibold text-[#26332e]">{row.label}</td>
                    <td className="text-[11px] text-[#8b9690]">{row.date}</td>
                    <td className="text-[12px] font-bold text-[#0b2321]">{money(row.amountMinor)}</td>
                    <td className="font-mono text-[10.5px] text-[#0e5e57]">{row.receipt}</td>
                    <td>
                      <button className="btn btn-ghost btn-sm">إيصال</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="mt-3 flex items-center justify-between rounded-xl bg-[#fbf1dd] px-3 py-2.5">
            <span className="flex items-center gap-2 text-[11.5px] font-semibold text-[#8d6414]">
              <CreditCard size={14} /> مستحق موعد اليوم
            </span>
            <span className="text-[13px] font-bold text-[#8d6414]">350 ج.م</span>
          </div>
        </section>

        <section className="panel p-5 xl:col-span-5">
          <div className="flex items-center gap-2">
            <User2 size={17} className="text-[#0e5e57]" />
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">ملفي</h2>
          </div>
          <div className="mt-4 flex items-center gap-3">
            <Avatar name={profile.name} color={profile.color} size={52} initials={profile.initials} />
            <div>
              <p className="text-[15px] font-bold text-[#0b2321]">{profile.name}</p>
              <p className="mt-0.5 text-[10.5px] text-[#8b9690]" dir="ltr">{profile.phone}</p>
              <p className="mt-0.5 text-[10.5px] text-[#8b9690]">32 سنة</p>
            </div>
          </div>
          <div className="mt-4 grid grid-cols-2 gap-2">
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10px] text-[#8b9690]">فصيلة الدم</p>
              <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">O+</p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-2.5">
              <p className="text-[10px] text-[#8b9690]">الحساسية</p>
              <p className="mt-0.5 text-[12px] font-bold text-[#b8791a]">بنسلين</p>
            </div>
          </div>
          <div className="mt-4 rounded-xl border border-[#eef2ee] p-3 text-[10.5px] leading-4 text-[#77837d]">
            <span className="font-bold text-[#26332e]">الخصوصية:</span> لا يرى سجلك إلا طبيبك في نطاق
            العلاج، ولا يظهر للاستقبال أو الإدارة.
          </div>
        </section>
      </div>
    </div>
  );
}
