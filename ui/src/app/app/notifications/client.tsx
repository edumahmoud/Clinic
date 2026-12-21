"use client";

import {
  Bell,
  CalendarDays,
  Check,
  CheckCheck,
  CircleDollarSign,
  FileHeart,
  Megaphone,
  Send,
  ShieldCheck,
  Users,
} from "lucide-react";
import { useState } from "react";
import { Avatar, Modal, PageHeader, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { notifications, team } from "@/lib/data";
import type { NotificationItem } from "@/lib/types";

const ICONS: Record<NotificationItem["kind"], React.ComponentType<{ size?: number; className?: string }>> = {
  appointment: CalendarDays,
  payment: CircleDollarSign,
  staff: Users,
  report: FileHeart,
  system: ShieldCheck,
};

const TONES: Record<NotificationItem["kind"], string> = {
  appointment: "#3a7fc1",
  payment: "#0e8a74",
  staff: "#6656c9",
  report: "#c98a24",
  system: "#66736d",
};

export default function NotificationsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [tab, setTab] = useState("all");
  const [compose, setCompose] = useState(false);
  const [readIds, setReadIds] = useState<string[]>([]);
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [audience, setAudience] = useState("all");

  if (!profile) return null;

  const canBroadcast = profile.roles.includes("provider_supervisor") || profile.capabilities.includes("staff");
  const unread = notifications.filter((item) => !item.read && !readIds.includes(item.id)).length;

  const visible = notifications.filter((item) => {
    if (tab === "unread") return !item.read && !readIds.includes(item.id);
    return true;
  });

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الإشعارات"
        title="صندوق المركز"
        subtitle="كل ما يصل إلى هذا الحساب: مواعيد، مدفوعات، تقارير، وتغييرات الفريق."
        actions={
          canBroadcast ? (
            <button type="button" onClick={() => setCompose(true)} className="btn btn-primary">
              <Megaphone size={16} /> رسالة جماعية
            </button>
          ) : null
        }
      />

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-8">
          <Tabs
            tabs={[
              { id: "all", label: "الكل", count: notifications.length },
              { id: "unread", label: "غير مقروءة", count: unread },
            ]}
            value={tab}
            onChange={setTab}
          />

          <div className="mt-4 space-y-2">
            {visible.map((item) => {
              const Icon = ICONS[item.kind];
              const isRead = item.read || readIds.includes(item.id);
              return (
                <div
                  key={item.id}
                  className={`flex items-start gap-3 rounded-xl border p-3.5 transition ${
                    isRead ? "border-[#eef2ee] bg-[#fbfcfa]" : "border-[#dfeae4] bg-white shadow-sm"
                  }`}
                >
                  <span className="grid size-9 shrink-0 place-items-center rounded-xl" style={{ background: `${TONES[item.kind]}14`, color: TONES[item.kind] }}>
                    <Icon size={16} />
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-2">
                      <p className={`text-[12.5px] ${isRead ? "font-semibold text-[#4c5b55]" : "font-bold text-[#0b2321]"}`}>{item.title}</p>
                      {!isRead ? <span className="size-1.5 rounded-full bg-[#0e8a74]" /> : null}
                    </div>
                    <p className="mt-0.5 text-[11.5px] leading-5 text-[#77837d]">{item.body}</p>
                    <p className="mt-1 text-[10px] text-[#9aa59f]">{item.time}</p>
                  </div>
                  {!isRead ? (
                    <button
                      type="button"
                      onClick={() => setReadIds((current) => [...current, item.id])}
                      className="btn btn-ghost btn-sm shrink-0"
                    >
                      <CheckCheck size={13} /> قراءة
                    </button>
                  ) : null}
                </div>
              );
            })}
            {visible.length === 0 ? (
              <p className="py-10 text-center text-[12.5px] text-[#8b9690]">لا إشعارات في هذا العرض.</p>
            ) : null}
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">ملخص اليوم</h2>
            <div className="mt-4 space-y-3">
              {[
                { label: "مواعيد", count: notifications.filter((item) => item.kind === "appointment").length, color: "#3a7fc1" },
                { label: "مدفوعات", count: notifications.filter((item) => item.kind === "payment").length, color: "#0e8a74" },
                { label: "فريق", count: notifications.filter((item) => item.kind === "staff").length, color: "#6656c9" },
                { label: "تقارير", count: notifications.filter((item) => item.kind === "report").length, color: "#c98a24" },
              ].map((row) => (
                <div key={row.label} className="flex items-center justify-between">
                  <span className="flex items-center gap-2 text-[12px] font-semibold text-[#4c5b55]">
                    <span className="size-2 rounded-full" style={{ background: row.color }} />
                    {row.label}
                  </span>
                  <span className="text-[12px] font-bold text-[#0b2321]">{row.count}</span>
                </div>
              ))}
            </div>
          </section>

          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">قنوات التذكير</h2>
            <p className="mt-1 text-[11px] leading-5 text-[#8b9690]">
              التذكير عبر البريد/الإشعار داخل التطبيق. القنوات الخارجية تُدار من إعدادات المركز.
            </p>
            <div className="mt-3 space-y-2">
              {[
                { label: "تأكيد الموعد", on: true },
                { label: "تذكير قبل الزيارة", on: true },
                { label: "إشعار الدفع", on: true },
                { label: "تذكير الجرعات", on: false },
              ].map((row) => (
                <div key={row.label} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                  <span className="text-[11.5px] font-semibold text-[#4c5b55]">{row.label}</span>
                  <span className={`chip ${row.on ? "chip-mint" : "chip-gray"}`}>{row.on ? "مفعّل" : "متوقف"}</span>
                </div>
              ))}
            </div>
          </section>

          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">حالة الصلاحية</h2>
            <div className="mt-3 flex items-start gap-2.5 rounded-xl bg-[#f0f5f1] p-3">
              <Bell size={16} className="mt-0.5 text-[#0e5e57]" />
              <p className="text-[11px] leading-5 text-[#66736d]">
                {canBroadcast
                  ? "يملك دورك صلاحية إرسال رسالة جماعية لأعضاء المركز."
                  : "إرسال الرسائل الجماعية يتطلب دور المشرف أو صلاحية staff."}
              </p>
            </div>
          </section>
        </div>
      </div>

      <Modal
        open={compose}
        onClose={() => setCompose(false)}
        title="رسالة جماعية"
        subtitle="تصل إلى أعضاء المركز داخل صندوق الإشعارات."
        footer={
          <>
            <button type="button" onClick={() => setCompose(false)} className="btn btn-ghost">
              إلغاء
            </button>
            <button
              type="button"
              onClick={() => {
                if (!title.trim()) {
                  toast("العنوان مطلوب", "اكتب عنوان الرسالة.", "warning");
                  return;
                }
                toast("تم إرسال الرسالة", "ستظهر في صندوق أعضاء المركز.");
                setCompose(false);
                setTitle("");
                setBody("");
              }}
              className="btn btn-primary"
            >
              <Send size={15} /> إرسال
            </button>
          </>
        }
      >
        <div className="space-y-4">
          <div>
            <label className="label">المستلمون</label>
            <select value={audience} onChange={(event) => setAudience(event.target.value)} className="select">
              <option value="all">كل أعضاء المركز ({team.length})</option>
              <option value="doctors">الأطباء فقط</option>
              <option value="desk">موظفو الاستقبال</option>
              <option value="finance">المحاسب والمدير</option>
            </select>
          </div>
          <div>
            <label className="label">العنوان</label>
            <input value={title} onChange={(event) => setTitle(event.target.value)} className="input" placeholder="مثال: تعديل مواعيد الغد" />
          </div>
          <div>
            <label className="label">النص</label>
            <textarea value={body} onChange={(event) => setBody(event.target.value)} rows={4} className="input resize-none" placeholder="اكتب الرسالة…" />
          </div>
        </div>
      </Modal>
    </div>
  );
}
