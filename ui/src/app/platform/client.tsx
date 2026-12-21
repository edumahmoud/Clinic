"use client";

import {
  Activity,
  BadgeCheck,
  Building2,
  ChevronLeft,
  ClipboardCheck,
  Clock3,
  Hospital,
  ShieldCheck,
  TrendingUp,
  Users,
} from "lucide-react";
import Link from "next/link";
import { Avatar, PageHeader, Progress, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { audit, platformProviders } from "@/lib/data";
import { MiniSpark } from "@/components/charts";

const STATUS_TONE: Record<string, "green" | "amber" | "coral" | "gray"> = {
  active: "green",
  pending: "amber",
  suspended: "coral",
  closed: "gray",
};

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  pending: "قيد المراجعة",
  suspended: "معلّق",
  closed: "مغلق",
};

export default function PlatformOverview() {
  const { profile } = useSession();
  if (!profile) return null;

  const active = platformProviders.filter((item) => item.status === "active").length;
  const pending = platformProviders.filter((item) => item.status === "pending").length;
  const suspended = platformProviders.filter((item) => item.status === "suspended").length;
  const branches = platformProviders.reduce((sum, item) => sum + item.branches, 0);
  const doctors = platformProviders.reduce((sum, item) => sum + item.doctors, 0);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إدارة المنصة"
        title={`مساء الخير، ${profile.name.split(" ")[0]}`}
        subtitle="صحة المنصة، طلبات الانضمام، وحالة المزوّدين — بلا وصول إلى المحتوى السريري."
        actions={
          <Link href="/platform/activations" className="btn btn-primary">
            <ClipboardCheck size={16} /> مراجعة الطلبات ({pending})
          </Link>
        }
      />

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">مزوّدون نشطون</p>
              <p className="mt-2 text-[30px] font-bold leading-none text-[#0b2321]">{active}</p>
              <p className="mt-2 text-[11px] text-[#0e8a74]">من {platformProviders.length} مسجل</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#eaf6f3] text-[#0e8a74]">
              <Hospital size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">طلبات بانتظار المراجعة</p>
              <p className="mt-2 text-[30px] font-bold leading-none text-[#b8791a]">{pending}</p>
              <p className="mt-2 text-[11px] text-[#8b9690]">أقدمها منذ 3 أيام</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#fbf1dd] text-[#c98a24]">
              <Clock3 size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">فروع وأطباء</p>
              <p className="mt-2 text-[30px] font-bold leading-none text-[#0b2321]">{doctors} / {branches}</p>
              <p className="mt-2 text-[11px] text-[#8b9690]">فرع / طبيب على الشبكة</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#f2effb] text-[#6656c9]">
              <Users size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">معلّقون</p>
              <p className="mt-2 text-[30px] font-bold leading-none text-[#dd6a56]">{suspended}</p>
              <p className="mt-2 text-[11px] text-[#8b9690]">يحتاجون تجديد ترخيص</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#fcece8] text-[#dd6a56]">
              <ShieldCheck size={18} />
            </span>
          </div>
        </div>
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-8">
          <div className="mb-4 flex items-center justify-between">
            <div>
              <h2 className="text-[16px] font-bold text-[#0b2321]">نمو الشبكة</h2>
              <p className="mt-0.5 text-[11px] text-[#8b9690]">المزوّدون الفعّالون آخر ٧ أشهر</p>
            </div>
            <ToneBadge tone="green">
              <TrendingUp size={11} /> +18%
            </ToneBadge>
          </div>
          <div dir="rtl" className="flex h-[210px] items-end gap-2 rounded-xl bg-[#fbfcfa] p-4">
            {[3, 3.6, 4.2, 4.8, 4.4, 5.6, 6].map((value, index) => (
              <div key={index} className="flex flex-1 flex-col items-center gap-2">
                <span className="text-[9.5px] font-semibold text-[#8b9690]">{value}k</span>
                <div className="w-full rounded-t-lg bg-[#0e5e57]/85 transition hover:bg-[#0e5e57]" style={{ height: `${value * 22}px` }} />
                <span className="text-[9px] text-[#9aa59f]">{["مايو", "يونيو", "يوليو", "أغسطس", "سبتمبر", "أكتوبر", "نوفمبر"][index]}</span>
              </div>
            ))}
          </div>
        </section>

        <section className="panel p-5 xl:col-span-4">
          <h2 className="text-[16px] font-bold text-[#0b2321]">حالة المزوّدين</h2>
          <div className="mt-4 space-y-3.5">
            {[
              { status: "active", count: active, pct: (active / platformProviders.length) * 100 },
              { status: "pending", count: pending, pct: (pending / platformProviders.length) * 100 },
              { status: "suspended", count: suspended, pct: (suspended / platformProviders.length) * 100 },
            ].map((row) => (
              <div key={row.status}>
                <div className="mb-1.5 flex items-center justify-between text-[11.5px]">
                  <span className="font-semibold text-[#4c5b55]">{STATUS_LABEL[row.status]}</span>
                  <span className="font-bold text-[#0b2321]">{row.count}</span>
                </div>
                <Progress
                  value={row.pct}
                  tone={row.status === "active" ? "green" : row.status === "pending" ? "amber" : "coral"}
                  height={6}
                />
              </div>
            ))}
          </div>
          <div className="mt-4 flex items-center gap-2 rounded-xl bg-[#f0f5f1] p-3">
            <Activity size={15} className="text-[#0e5e57]" />
            <p className="text-[10.5px] leading-4 text-[#66736d]">
              ٣ مزوّدين جدد هذا الشهر · متوسط زمن التفعيل 36 ساعة
            </p>
          </div>
        </section>
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="panel overflow-hidden xl:col-span-8">
          <div className="flex items-center justify-between p-5 pb-3">
            <h2 className="text-[16px] font-bold text-[#0b2321]">طلبات الانضمام</h2>
            <Link href="/platform/activations" className="flex items-center gap-1 text-[11.5px] font-bold text-[#0e5e57] hover:underline">
              الكل <ChevronLeft size={13} />
            </Link>
          </div>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>المزوّد</th>
                  <th>النوع</th>
                  <th>المدينة</th>
                  <th>تاريخ الطلب</th>
                  <th>الحالة</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {platformProviders.filter((item) => item.status === "pending").map((item) => (
                  <tr key={item.id}>
                    <td>
                      <div className="flex items-center gap-2.5">
                        <Avatar name={item.name} color="#3a7fc1" size={32} />
                        <div>
                          <p className="text-[12.5px] font-bold text-[#26332e]">{item.name}</p>
                          <p className="mt-0.5 text-[10px] text-[#8b9690]">{item.contact}</p>
                        </div>
                      </div>
                    </td>
                    <td className="text-[11.5px] text-[#66736d]">{item.type}</td>
                    <td className="text-[11.5px] text-[#66736d]">{item.city}</td>
                    <td className="text-[11px] text-[#8b9690]">{item.submitted}</td>
                    <td>
                      <ToneBadge tone="amber">قيد المراجعة</ToneBadge>
                    </td>
                    <td>
                      <Link href="/platform/activations" className="btn btn-soft btn-sm">
                        مراجعة
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="panel p-5 xl:col-span-4">
          <h2 className="text-[16px] font-bold text-[#0b2321]">آخر نشاطات المنصة</h2>
          <div className="mt-4 space-y-3">
            {audit.slice(0, 5).map((item) => (
              <div key={item.id} className="flex items-start gap-2.5">
                <span className="mt-1.5 size-2 shrink-0 rounded-full bg-[#c9d8d0]" />
                <div className="min-w-0 flex-1">
                  <p className="text-[11.5px] font-semibold text-[#26332e]">
                    <span className="font-bold">{item.actor}</span> {item.action}
                  </p>
                  <p className="mt-0.5 text-[10px] text-[#8b9690]">
                    {item.target} · {item.time}
                  </p>
                </div>
              </div>
            ))}
          </div>
          <Link href="/platform/audit" className="btn btn-ghost btn-sm mt-4 w-full">
            <BadgeCheck size={14} /> سجل التدقيق الكامل
          </Link>
        </section>
      </div>

      <div className="mt-4 rounded-2xl border border-[#dce6f7] bg-[#f2f6fd] p-4 text-[11.5px] leading-5 text-[#2b5c8a]">
        <span className="font-bold">حدود صلاحية مشرف المنصة:</span> لا يصل إلى السجلات الطبية ولا إلى بيانات
        المرضى عبر أي واجهة إدارية. دورك إدارة المزوّدين وحالاتهم فقط.
      </div>
    </div>
  );
}
