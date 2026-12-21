"use client";

import {
  Activity,
  Database,
  Download,
  Filter,
  Search,
  ShieldCheck,
  SlidersHorizontal,
} from "lucide-react";
import { useState } from "react";
import { PageHeader, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { audit } from "@/lib/data";

const PLATFORM_AUDIT = [
  ...audit,
  {
    id: "pa-1",
    actor: "النظام",
    action: "تفعيل مزوّد",
    target: "عيادات أكسجين — الإسكندرية",
    time: "18 ديسمبر 11:20",
    ip: "—",
  },
  {
    id: "pa-2",
    actor: "خالد المنصور",
    action: "تعليق مزوّد",
    target: "مركز الشفاء الطبي — المنصورة",
    time: "17 ديسمبر 15:40",
    ip: "196.221.8.14",
  },
  {
    id: "pa-3",
    actor: "خالد المنصور",
    action: "تعديل حد المعدل",
    target: "AUTH_THROTTLE_PER_MINUTE — 10",
    time: "16 ديسمبر 09:05",
    ip: "196.221.8.14",
  },
  {
    id: "pa-4",
    actor: "النظام",
    action: "فحص صحي",
    target: "قاعدة البيانات — MySQL 8.4",
    time: "16 ديسمبر 03:00",
    ip: "—",
  },
];

export default function PlatformAuditPage() {
  const { toast } = useToast();
  const [tab, setTab] = useState("all");
  const [query, setQuery] = useState("");

  const filtered = PLATFORM_AUDIT.filter((item) => {
    if (tab === "providers" && !item.target.includes("مركز") && !item.target.includes("عيادة")) return false;
    if (tab === "security" && !["تعليق مزوّد", "تعديل حد المعدل", "فحص صحي"].includes(item.action)) return false;
    return `${item.actor} ${item.action} ${item.target}`.includes(query.trim());
  });

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="سجل التدقيق"
        title="من فعل ماذا ومتى"
        subtitle="سجل إلحاقي لكل إجراء على المنصة — لا يُعدّل ولا يُحذف."
        actions={
          <>
            <button type="button" onClick={() => toast("تصدير سجل التدقيق", "CSV — كل الإجراءات.", "info")} className="btn btn-ghost">
              <Download size={16} /> تصدير
            </button>
            <button type="button" onClick={() => toast("تصفية متقدمة", "سيُفتح حوار الفلاتر.", "info")} className="btn btn-ghost">
              <SlidersHorizontal size={16} /> فلاتر
            </button>
          </>
        }
      />

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel overflow-hidden xl:col-span-8">
          <div className="flex flex-wrap items-center justify-between gap-3 p-4">
            <Tabs
              tabs={[
                { id: "all", label: "الكل", count: PLATFORM_AUDIT.length },
                { id: "providers", label: "المزوّدون", count: 4 },
                { id: "security", label: "الأمان", count: 3 },
              ]}
              value={tab}
              onChange={setTab}
            />
            <div className="relative">
              <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
              <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="بحث…" className="input search-input h-9 w-[180px] text-[11.5px]" />
            </div>
          </div>

          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>الوقت</th>
                  <th>المستخدم</th>
                  <th>الإجراء</th>
                  <th>الهدف</th>
                  <th>IP</th>
                </tr>
              </thead>
              <tbody>
                {filtered.map((item) => (
                  <tr key={item.id}>
                    <td className="text-[11px] text-[#8b9690]">{item.time}</td>
                    <td className="text-[12px] font-bold text-[#26332e]">{item.actor}</td>
                    <td className="text-[11.5px] text-[#4c5b55]">{item.action}</td>
                    <td className="text-[11.5px] text-[#66736d]">{item.target}</td>
                    <td className="font-mono text-[10.5px] text-[#8b9690]">{item.ip}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {filtered.length === 0 ? <p className="py-8 text-center text-[12px] text-[#8b9690]">لا نتائج.</p> : null}
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">حالة السجل</h2>
            <div className="mt-4 space-y-2.5">
              {[
                { label: "إجمالي الإجراءات", value: PLATFORM_AUDIT.length, color: "#0e5e57" },
                { label: "إجراءات إدارية", value: 6, color: "#3a7fc1" },
                { label: "تغييرات حالة", value: 4, color: "#c98a24" },
                { label: "أخطاء أمنية", value: 0, color: "#dd6a56" },
              ].map((row) => (
                <div key={row.label} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                  <span className="flex items-center gap-2 text-[11.5px] font-semibold text-[#4c5b55]">
                    <span className="size-2 rounded-full" style={{ background: row.color }} />
                    {row.label}
                  </span>
                  <span className="text-[12px] font-bold text-[#0b2321]">{row.value}</span>
                </div>
              ))}
            </div>
          </section>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <Database size={16} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">مصدر السجل</h2>
            </div>
            <p className="mt-2 text-[11.5px] leading-5 text-[#77837d]">
              يُكتب السجل في <span className="font-mono text-[10.5px]">provider_audit_log</span> داخل قاعدة
              المنصة، مع hash لكل صف.
            </p>
            <div className="mt-3 rounded-xl bg-[#f0f5f1] p-3 text-[10.5px] leading-4 text-[#66736d]">
              <ShieldCheck size={14} className="mb-1 text-[#0e5e57]" />
              السجل للقراءة فقط. أي محاولة تعديل تُرفض على مستوى قاعدة البيانات.
            </div>
          </section>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <Activity size={16} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">الاحتفاظ</h2>
            </div>
            <div className="mt-3 space-y-2.5 text-[11.5px] text-[#66736d]">
              <div className="flex justify-between">
                <span>فترة الاحتفاظ</span>
                <span className="font-bold text-[#26332e]">7 سنوات</span>
              </div>
              <div className="flex justify-between">
                <span>آخر تصدير</span>
                <span className="font-bold text-[#26332e]">20 ديسمبر</span>
              </div>
              <div className="flex justify-between">
                <span>الوضع</span>
                <ToneBadge tone="green">مفعّل</ToneBadge>
              </div>
            </div>
          </section>
        </div>
      </div>
    </div>
  );
}
