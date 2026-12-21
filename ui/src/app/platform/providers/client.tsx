"use client";

import {
  Building2,
  ChevronLeft,
  MapPin,
  MoreHorizontal,
  Search,
  ShieldOff,
  ShieldCheck,
  Stethoscope,
  Users,
} from "lucide-react";
import { useMemo, useState } from "react";
import { Avatar, Modal, PageHeader, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { platformProviders } from "@/lib/data";
import type { PlatformProvider } from "@/lib/types";

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  pending: "قيد المراجعة",
  suspended: "معلّق",
  closed: "مغلق",
};

const STATUS_TONE: Record<string, "green" | "amber" | "coral" | "gray"> = {
  active: "green",
  pending: "amber",
  suspended: "coral",
  closed: "gray",
};

export default function PlatformProviders() {
  const { toast } = useToast();
  const [filter, setFilter] = useState("all");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<PlatformProvider | null>(null);
  const [action, setAction] = useState<"activate" | "suspend" | null>(null);

  const filtered = useMemo(
    () =>
      platformProviders.filter((item) => {
        if (filter !== "all" && item.status !== filter) return false;
        return `${item.name} ${item.city} ${item.type}`.includes(query.trim());
      }),
    [filter, query]
  );

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المزوّدون"
        title="شبكة المزوّدين"
        subtitle="كل المراكز والعيادات على المنصة، وحالة انضمامها وترخيصها."
        actions={
          <button type="button" onClick={() => toast("تم تصدير السجل", "CSV — المزوّدون وحالاتهم.", "info")} className="btn btn-ghost">
            تصدير
          </button>
        }
      />

      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap gap-2">
          {[
            { id: "all", label: "الكل" },
            { id: "active", label: "نشط" },
            { id: "pending", label: "قيد المراجعة" },
            { id: "suspended", label: "معلّق" },
          ].map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setFilter(item.id)}
              className={`rounded-full px-4 py-2 text-[12px] font-semibold transition ${
                filter === item.id ? "bg-[#0e5e57] text-white" : "border border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
              }`}
            >
              {item.label}
              <span className="ms-1.5 text-[10px] opacity-70">
                {item.id === "all" ? platformProviders.length : platformProviders.filter((entry) => entry.status === item.id).length}
              </span>
            </button>
          ))}
        </div>
        <div className="relative">
          <Search size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="بحث…" className="input search-input h-9 w-[200px] text-[12px]" />
        </div>
      </div>

      <div className="panel overflow-hidden">
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>المزوّد</th>
                <th>النوع</th>
                <th>الفروع</th>
                <th>الأطباء</th>
                <th>المدينة</th>
                <th>الحالة</th>
                <th>آخر تحديث</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {filtered.map((item) => (
                <tr key={item.id} className="cursor-pointer" onClick={() => setSelected(item)}>
                  <td>
                    <div className="flex items-center gap-2.5">
                      <Avatar name={item.name} color={item.status === "active" ? "#0e5e57" : item.status === "pending" ? "#c98a24" : "#8b9690"} size={34} />
                      <div>
                        <p className="text-[12.5px] font-bold text-[#26332e]">{item.name}</p>
                        <p className="mt-0.5 text-[10px] text-[#8b9690]">{item.contact}</p>
                      </div>
                    </div>
                  </td>
                  <td className="text-[11.5px] text-[#66736d]">{item.type}</td>
                  <td className="text-[12.5px] font-semibold">{item.branches}</td>
                  <td className="text-[12.5px] font-semibold">{item.doctors}</td>
                  <td className="flex items-center gap-1 text-[11.5px] text-[#66736d]">
                    <MapPin size={11} /> {item.city}
                  </td>
                  <td>
                    <ToneBadge tone={STATUS_TONE[item.status]}>{STATUS_LABEL[item.status]}</ToneBadge>
                  </td>
                  <td className="text-[11px] text-[#8b9690]">{item.submitted}</td>
                  <td>
                    <button
                      type="button"
                      onClick={(event) => {
                        event.stopPropagation();
                        setSelected(item);
                      }}
                      className="btn btn-ghost btn-sm"
                    >
                      عرض
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {filtered.length === 0 ? <p className="py-8 text-center text-[12.5px] text-[#8b9690]">لا مزوّدين مطابقين.</p> : null}
      </div>

      {selected ? (
        <Modal
          open
          onClose={() => setSelected(null)}
          title={selected.name}
          subtitle={`${selected.type} · ${selected.city} · انضم ${selected.submitted}`}
          width="max-w-[620px]"
          footer={
            <>
              <button type="button" onClick={() => setSelected(null)} className="btn btn-ghost">
                إغلاق
              </button>
              {selected.status === "pending" ? (
                <button
                  type="button"
                  onClick={() => {
                    setAction("activate");
                    setSelected(null);
                  }}
                  className="btn btn-primary"
                >
                  <ShieldCheck size={15} /> تفعيل المزوّد
                </button>
              ) : selected.status === "active" ? (
                <button
                  type="button"
                  onClick={() => {
                    setAction("suspend");
                    setSelected(null);
                  }}
                  className="btn btn-danger"
                >
                  <ShieldOff size={15} /> تعليق المزوّد
                </button>
              ) : null}
            </>
          }
        >
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="rounded-xl bg-[#f7f9f6] p-3">
              <p className="text-[10.5px] text-[#8b9690]">الفروع</p>
              <p className="mt-0.5 flex items-center gap-1 text-[13px] font-bold text-[#26332e]">
                <Building2 size={13} /> {selected.branches}
              </p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-3">
              <p className="text-[10.5px] text-[#8b9690]">الأطباء</p>
              <p className="mt-0.5 flex items-center gap-1 text-[13px] font-bold text-[#26332e]">
                <Stethoscope size={13} /> {selected.doctors}
              </p>
            </div>
            <div className="rounded-xl bg-[#f7f9f6] p-3">
              <p className="text-[10.5px] text-[#8b9690]">الحالة</p>
              <p className="mt-0.5">
                <ToneBadge tone={STATUS_TONE[selected.status]}>{STATUS_LABEL[selected.status]}</ToneBadge>
              </p>
            </div>
          </div>
          <div className="mt-4 rounded-xl border border-[#eef2ee] p-3.5 text-[11.5px] leading-5 text-[#66736d]">
            <span className="font-bold text-[#26332e]">ملاحظة: </span>
            {selected.note}
          </div>
          <div className="mt-4">
            <p className="mb-2 text-[12px] font-bold text-[#0b2321]">المستندات</p>
            <div className="space-y-1.5">
              {["الترخيص التجاري", "البطاقة الضريبية", "سجلات الأطباء"].map((doc) => (
                <div key={doc} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2 text-[11px]">
                  <span className="font-semibold text-[#4c5b55]">{doc}</span>
                  <span className={`chip ${selected.status === "pending" ? "chip-amber" : "chip-mint"}`}>
                    {selected.status === "pending" ? "بانتظار التحقق" : "مُتحقق"}
                  </span>
                </div>
              ))}
            </div>
          </div>
        </Modal>
      ) : null}

      <Modal
        open={action !== null}
        onClose={() => setAction(null)}
        title={action === "activate" ? "تفعيل مزوّد" : "تعليق مزوّد"}
        subtitle="سيُسجّل الإجراء في سجل تدقيق المنصة مع الوقت والسبب."
        footer={
          <>
            <button type="button" onClick={() => setAction(null)} className="btn btn-ghost">
              إلغاء
            </button>
            <button
              type="button"
              onClick={() => {
                toast(action === "activate" ? "تم تفعيل المزوّد" : "تم تعليق المزوّد", "الإجراء مسجل في التدقيق.");
                setAction(null);
              }}
              className={`btn ${action === "activate" ? "btn-primary" : "btn-danger"}`}
            >
              تأكيد
            </button>
          </>
        }
      >
        <p className="text-[12.5px] leading-6 text-[#66736d]">
          {action === "activate"
            ? "سيصبح المزوّد مرئيًا في السوق وقادرًا على استقبال الحجوزات. لا يصل إلى أي سجل طبي عبر المنصة."
            : "سيُوقف الحجوزات العامة فورًا. بيانات المركز تبقى محفوظة ويمكن إعادة تفعيله لاحقًا."}
        </p>
        <label className="label mt-4">سبب الإجراء</label>
        <textarea className="input resize-none" rows={3} placeholder="اكتب السبب…" />
      </Modal>
    </div>
  );
}
