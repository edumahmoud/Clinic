"use client";

import {
  Building2,
  Check,
  Globe2,
  ImagePlus,
  MapPin,
  Palette,
  Phone,
  Save,
  Settings,
  ShieldCheck,
  Smartphone,
  Trash2,
} from "lucide-react";
import { useState } from "react";
import { Avatar, PageHeader, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { branches, provider } from "@/lib/data";

export default function SettingsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [tab, setTab] = useState("clinic");
  const [name, setName] = useState(provider.name);
  const [license, setLicense] = useState(provider.license);
  const [phone, setPhone] = useState("+20 2 3334 5678");
  const [email, setEmail] = useState("care@nileclinic.eg");

  if (!profile) return null;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إعدادات المركز"
        title="بيانات المركز والفروع"
        subtitle="هوية المركز، فروعه، تذكيراته، ومظهر الواجهة — كل تغيير يُسجّل في التدقيق."
        actions={
          <button
            type="button"
            onClick={() => toast("تم حفظ الإعدادات", "التغييرات طُبقت على المركز.", "success")}
            className="btn btn-primary"
          >
            <Save size={16} /> حفظ التغييرات
          </button>
        }
      />

      <div className="grid gap-4 xl:grid-cols-12">
        <aside className="panel p-2 xl:col-span-3">
          <nav className="space-y-1">
            {[
              { id: "clinic", label: "بيانات المركز", icon: Building2 },
              { id: "branches", label: "الفروع", icon: MapPin },
              { id: "notifications", label: "التذكيرات", icon: Smartphone },
              { id: "appearance", label: "المظهر واللغة", icon: Palette },
            ].map((item) => {
              const Icon = item.icon;
              const active = tab === item.id;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => setTab(item.id)}
                  className={`flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 text-[12.5px] font-semibold transition ${
                    active ? "bg-[#0e5e57] text-white" : "text-[#5c6a64] hover:bg-[#f0f5f1]"
                  }`}
                >
                  <Icon size={16} /> {item.label}
                </button>
              );
            })}
          </nav>
          <div className="mt-4 rounded-2xl bg-[#f0f6f2] p-3">
            <div className="flex items-center gap-2">
              <ShieldCheck size={15} className="text-[#0e5e57]" />
              <p className="text-[11px] font-bold text-[#0e5e57]">حالة الترخيص</p>
            </div>
            <p className="mt-1 text-[10.5px] leading-4 text-[#66736d]">
              ترخيص ساري — {provider.license} · تجديد في مارس 2027
            </p>
          </div>
        </aside>

        <div className="xl:col-span-9">
          {tab === "clinic" ? (
            <section className="panel p-5">
              <div className="flex items-center gap-3">
                <Avatar name={provider.name} color="#0e5e57" size={48} initials="ن" />
                <div>
                  <h2 className="text-[17px] font-bold text-[#0b2321]">{provider.name}</h2>
                  <p className="mt-0.5 text-[11px] text-[#8b9690]">{provider.license} · {provider.country}</p>
                </div>
                <ToneBadge tone="green">مركز نشط</ToneBadge>
              </div>

              <div className="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="label">الاسم المعروض</label>
                  <input value={name} onChange={(event) => setName(event.target.value)} className="input" />
                </div>
                <div>
                  <label className="label">رقم الترخيص</label>
                  <input value={license} onChange={(event) => setLicense(event.target.value)} className="input" />
                </div>
                <div>
                  <label className="label">الهاتف</label>
                  <input value={phone} onChange={(event) => setPhone(event.target.value)} className="input text-right" dir="ltr" />
                </div>
                <div>
                  <label className="label">البريد</label>
                  <input value={email} onChange={(event) => setEmail(event.target.value)} className="input" />
                </div>
              </div>

              <div className="mt-5">
                <p className="label">شعار المركز</p>
                <div className="flex items-center gap-3 rounded-2xl border border-dashed border-[#c9d8d0] p-4">
                  <span className="grid size-14 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
                    <ImagePlus size={22} />
                  </span>
                  <div className="flex-1">
                    <p className="text-[12.5px] font-bold text-[#26332e]">logo-nile.png</p>
                    <p className="mt-0.5 text-[10.5px] text-[#8b9690]">PNG أو SVG · حد أقصى 2MB · يُعرض بلا خلفية</p>
                  </div>
                  <button type="button" onClick={() => toast("اختيار شعار", "سيُرفع الملف الجديد.", "info")} className="btn btn-soft btn-sm">
                    تغيير
                  </button>
                </div>
              </div>

              <div className="mt-5 grid gap-2 sm:grid-cols-2">
                <div className="flex items-center gap-2.5 rounded-xl border border-[#eef2ee] p-3">
                  <Globe2 size={16} className="text-[#0e5e57]" />
                  <div>
                    <p className="text-[11.5px] font-bold text-[#26332e]">اللغة الافتراضية</p>
                    <p className="text-[10.5px] text-[#8b9690]">العربية · إضافة الإنجليزية لاحقًا</p>
                  </div>
                </div>
                <div className="flex items-center gap-2.5 rounded-xl border border-[#eef2ee] p-3">
                  <Phone size={16} className="text-[#0e5e57]" />
                  <div>
                    <p className="text-[11.5px] font-bold text-[#26332e]">الدعم</p>
                    <p className="text-[10.5px] text-[#8b9690]" dir="ltr">{phone}</p>
                  </div>
                </div>
              </div>
            </section>
          ) : null}

          {tab === "branches" ? (
            <section className="panel p-5">
              <div className="mb-4 flex items-center justify-between">
                <h2 className="text-[17px] font-bold text-[#0b2321]">فروع المركز</h2>
                <button type="button" onClick={() => toast("إضافة فرع", "سيُطلب الاسم والعنوان والمنطقة الزمنية.", "info")} className="btn btn-primary btn-sm">
                  فرع جديد
                </button>
              </div>
              <div className="space-y-2.5">
                {branches.map((branch) => (
                  <div key={branch.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-[#eef2ee] p-3.5">
                    <span className="grid size-10 place-items-center rounded-xl bg-[#eef6f2] text-[#0e5e57]">
                      <MapPin size={17} />
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="text-[13px] font-bold text-[#0b2321]">{branch.name}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{branch.address}</p>
                    </div>
                    <ToneBadge tone="green">نشط</ToneBadge>
                    <span className="text-[10.5px] text-[#8b9690]">{branch.timezone}</span>
                    <button type="button" onClick={() => toast("تعديل الفرع", branch.name, "info")} className="btn btn-ghost btn-sm">
                      تعديل
                    </button>
                  </div>
                ))}
              </div>
            </section>
          ) : null}

          {tab === "notifications" ? (
            <section className="panel p-5">
              <h2 className="text-[17px] font-bold text-[#0b2321]">قواعد التذكير</h2>
              <p className="mt-1 text-[11.5px] text-[#77837d]">متى يُذكّر المريض، وبأي قناة.</p>
              <div className="mt-4 space-y-2.5">
                {[
                  { label: "تأكيد فوري بعد الحجز", value: "بعد الحجز مباشرة", on: true },
                  { label: "تذكير قبل الزيارة", value: "قبل 24 ساعة", on: true },
                  { label: "تذكير ثانٍ", value: "قبل ساعتين", on: false },
                  { label: "إشعار الدفع", value: "بعد التحصيل", on: true },
                ].map((row) => (
                  <div key={row.label} className="flex items-center justify-between rounded-xl border border-[#eef2ee] p-3">
                    <div>
                      <p className="text-[12.5px] font-bold text-[#26332e]">{row.label}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{row.value}</p>
                    </div>
                    <span className={`chip ${row.on ? "chip-mint" : "chip-gray"}`}>{row.on ? "مفعّل" : "متوقف"}</span>
                  </div>
                ))}
              </div>
              <div className="mt-4 rounded-2xl bg-[#f0f6f2] p-4">
                <p className="text-[11.5px] font-bold text-[#0e5e57]">القنوات</p>
                <div className="mt-2 flex flex-wrap gap-1.5">
                  <span className="chip chip-mint">إشعار داخل التطبيق</span>
                  <span className="chip chip-gray">SMS — غير مفعّل</span>
                  <span className="chip chip-gray">بريد — غير مفعّل</span>
                </div>
              </div>
            </section>
          ) : null}

          {tab === "appearance" ? (
            <section className="panel p-5">
              <h2 className="text-[17px] font-bold text-[#0b2321]">المظهر واللغة</h2>
              <p className="mt-1 text-[11.5px] text-[#77837d]">تفضيلات حسابك — لا تغيّر مظهر باقي الفريق.</p>
              <div className="mt-4 grid gap-3 sm:grid-cols-2">
                {[
                  { id: "mint", label: "أخضر طبي", color: "#0e5e57" },
                  { id: "sand", label: "رملي دافئ", color: "#c98a24" },
                  { id: "ocean", label: "أزرق هادئ", color: "#3a7fc1" },
                  { id: "plum", label: "بنفسجي عميق", color: "#6656c9" },
                ].map((theme, index) => (
                  <button
                    key={theme.id}
                    type="button"
                    onClick={() => toast("تغيير المظهر", theme.label)}
                    className={`flex items-center gap-3 rounded-xl border p-3 text-start transition ${
                      index === 0 ? "border-[#0e5e57] bg-[#f0f8f4]" : "border-[#e6ebe6] hover:bg-[#fafcf9]"
                    }`}
                  >
                    <span className="size-8 rounded-lg" style={{ background: theme.color }} />
                    <span className="text-[12.5px] font-bold text-[#26332e]">{theme.label}</span>
                    {index === 0 ? <Check size={15} className="ms-auto text-[#0e5e57]" /> : null}
                  </button>
                ))}
              </div>
              <div className="mt-4 flex items-center justify-between rounded-xl border border-[#eef2ee] p-3">
                <span className="text-[12.5px] font-bold text-[#26332e]">اتجاه الواجهة</span>
                <span className="chip chip-mint">RTL · عربي</span>
              </div>
            </section>
          ) : null}
        </div>
      </div>
    </div>
  );
}
