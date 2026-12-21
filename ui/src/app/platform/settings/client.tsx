"use client";

import {
  Activity,
  Clock3,
  Globe2,
  LockKeyhole,
  Save,
  Server,
  ShieldCheck,
  SlidersHorizontal,
  ToggleRight,
} from "lucide-react";
import { useState } from "react";
import { PageHeader, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";

const GATES = [
  { id: "G-01", name: "Merchant of record", desc: "هوية المتجر المسؤول عن التحصيل والعقود والاسترداد.", on: false },
  { id: "G-02", name: "سياسة العمولة", desc: "أساس الحساب والمُصدر ومعالجة الإلغاء.", on: false },
  { id: "G-03", name: "مشاركة السجل السريري", desc: "نص الموافقة، الإثبات، والاحتفاظ.", on: false },
  { id: "G-04", name: "المتابعون والقاصرون", desc: "التحقق من الولي ونطاق الصلاحية والسن.", on: false },
  { id: "G-05", name: "الحوكمة السريرية", desc: "اعتماد الحقائق المكتوبة وقواعد التصحيح.", on: true },
  { id: "G-06", name: "انتقال الموعد والدفع", desc: "التحصيل قبل بدء الزيارة — مفتوح كـ kill switch.", on: true },
  { id: "G-07", name: "أهداف السعة", desc: "أحمال الذروة والاستجابة — غير مُقيَّمة بعد.", on: false },
];

export default function PlatformSettings() {
  const { toast } = useToast();
  const [gates, setGates] = useState(GATES);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إعدادات المنصة"
        title="حدود التشغيل"
        subtitle="مفاتيح الإطلاق، حدود المعدل، واللغات — كل تغيير يُسجّل ويحتاج قرار مالك مسجلًا."
        actions={
          <button type="button" onClick={() => toast("تم حفظ الإعدادات", "ستُطبق على البيئة الحالية.")} className="btn btn-primary">
            <Save size={16} /> حفظ
          </button>
        }
      />

      <div className="mb-4 rounded-2xl border border-[#fbf1dd] bg-[#fffdf8] p-4 text-[11.5px] leading-5 text-[#8d6414]">
        <span className="font-bold">قاعدة:</span> المفتاح المغلق يرفض الطلب بـ 503، والمفتوح يسمح للقواعد
        الخاصة بالميزة بالعمل. لا يُفتح مفتاح قبل تسجيل القرار الذي ينتظره.
      </div>

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-8">
          <div className="mb-4 flex items-center gap-2">
            <SlidersHorizontal size={17} className="text-[#0e5e57]" />
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">مفاتيح الإطلاق</h2>
          </div>
          <div className="space-y-2.5">
            {gates.map((gate) => (
              <div key={gate.id} className="flex items-start gap-3 rounded-xl border border-[#eef2ee] p-3.5">
                <span className={`mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg font-mono text-[10px] font-bold ${gate.on ? "bg-[#eaf6f3] text-[#0e8a74]" : "bg-[#f4f1ea] text-[#a99c85]"}`}>
                  {gate.id.replace("G-", "")}
                </span>
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-2">
                    <p className="text-[12.5px] font-bold text-[#26332e]">{gate.name}</p>
                    <span className="font-mono text-[9.5px] text-[#9aa59f]">{gate.id}</span>
                  </div>
                  <p className="mt-0.5 text-[10.5px] leading-4 text-[#8b9690]">{gate.desc}</p>
                </div>
                <button
                  type="button"
                  onClick={() => {
                    setGates((current) =>
                      current.map((item) => (item.id === gate.id ? { ...item, on: !item.on } : item))
                    );
                    toast(gate.on ? "تم إغلاق المفتاح" : "تم فتح المفتاح", `${gate.id} — ${gate.name}.`, gate.on ? "warning" : "success");
                  }}
                  className="shrink-0"
                >
                  <ToggleRight size={26} className={gate.on ? "text-[#0e8a74]" : "text-[#c9d8d0]"} />
                </button>
              </div>
            ))}
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <Clock3 size={16} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">حدود المعدل</h2>
            </div>
            <div className="mt-4 space-y-3">
              {[
                { label: "الدخول لكل عنوان", value: "10 / دقيقة" },
                { label: "تسجيل المريض", value: "5 / 15 دقيقة" },
                { label: "رموز المرضى", value: "20 / ساعة" },
                { label: "الحجز لكل مستخدم", value: "20 / دقيقة" },
              ].map((row) => (
                <div key={row.label} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2.5">
                  <span className="text-[11.5px] font-semibold text-[#4c5b55]">{row.label}</span>
                  <span className="font-mono text-[10.5px] font-bold text-[#0e5e57]">{row.value}</span>
                </div>
              ))}
            </div>
            <p className="mt-3 text-[10px] leading-4 text-[#9aa59f]">
              تُرفع مؤقتًا للعرض ثم تُعاد قبل الاستخدام الحقيقي.
            </p>
          </section>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <Globe2 size={16} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">اللغات والمناطق</h2>
            </div>
            <div className="mt-3 space-y-2">
              {[
                { code: "ar", label: "العربية", active: true },
                { code: "en", label: "English", active: true },
                { code: "fr", label: "Français", active: false },
              ].map((row) => (
                <div key={row.code} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                  <span className="text-[11.5px] font-semibold text-[#4c5b55]">{row.label}</span>
                  <ToneBadge tone={row.active ? "green" : "gray"}>{row.active ? "مفعّلة" : "متوقفة"}</ToneBadge>
                </div>
              ))}
            </div>
            <div className="mt-3 flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
              <span className="text-[11.5px] font-semibold text-[#4c5b55]">المنطقة الزمنية</span>
              <span className="text-[10.5px] font-bold text-[#26332e]">Africa/Cairo</span>
            </div>
          </section>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <Server size={16} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">صحة النظام</h2>
            </div>
            <div className="mt-3 space-y-2">
              {[
                { label: "قاعدة البيانات", value: "MySQL 8.4" },
                { label: "محرك التخزين", value: "InnoDB" },
                { label: "المحرّك", value: "Laravel 13" },
                { label: "الوضع", value: "إنتاج" },
              ].map((row) => (
                <div key={row.label} className="flex items-center justify-between text-[11px]">
                  <span className="text-[#8b9690]">{row.label}</span>
                  <span className="font-bold text-[#26332e]">{row.value}</span>
                </div>
              ))}
            </div>
            <div className="mt-3 flex items-center gap-2 rounded-xl bg-[#f0f6f2] p-2.5">
              <Activity size={13} className="text-[#0e8a74]" />
              <span className="text-[10.5px] font-semibold text-[#0e5e57]">/health — 200 OK</span>
            </div>
          </section>

          <section className="rounded-2xl bg-[#0b2321] p-4 text-white">
            <LockKeyhole size={16} className="text-[#8ee6d1]" />
            <p className="mt-2 text-[12.5px] font-bold">قيود صارمة</p>
            <p className="mt-1 text-[10.5px] leading-4 text-[#b7d2ca]">
              لا أوامر تدمير على الإنتاج · لا تعديل على السجل · لا فتح سجل سريري عبر إدارة المنصة.
            </p>
          </section>
        </div>
      </div>
    </div>
  );
}
