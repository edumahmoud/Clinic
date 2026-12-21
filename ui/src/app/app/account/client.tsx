"use client";

import {
  Camera,
  Check,
  Globe2,
  KeyRound,
  LogOut,
  Monitor,
  Palette,
  ShieldCheck,
  Smartphone,
  User2,
} from "lucide-react";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { Avatar, PageHeader, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { CAPABILITY_LABEL } from "@/lib/permissions";

export default function AccountPage() {
  const { profile, logout } = useSession();
  const { toast } = useToast();
  const router = useRouter();
  const [name, setName] = useState(profile?.name ?? "");
  const [email, setEmail] = useState(profile?.email ?? "");
  const [phone, setPhone] = useState(profile?.phone ?? "");

  if (!profile) return null;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="حسابي"
        title="الملف الشخصي"
        subtitle="بياناتك الخاصة، كلمة المرور، والتفضيلات — لا تغيّر شيء في المركز."
        actions={
          <button type="button" onClick={() => toast("تم حفظ الملف", "بياناتك الشخصية محدّثة.")} className="btn btn-primary">
            حفظ الملف
          </button>
        }
      />

      <div className="grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-4">
          <div className="flex flex-col items-center text-center">
            <div className="relative">
              <Avatar name={profile.name} color={profile.color} size={86} initials={profile.initials} />
              <button
                type="button"
                onClick={() => toast("تغيير الصورة", "سيُرفع ملف صورة جديد.", "info")}
                className="absolute bottom-0 end-0 grid size-8 place-items-center rounded-full border border-white bg-[#0e5e57] text-white shadow-sm"
              >
                <Camera size={14} />
              </button>
            </div>
            <h2 className="mt-3 text-[18px] font-bold text-[#0b2321]">{profile.name}</h2>
            <p className="mt-0.5 text-[12px] text-[#77837d]">{profile.title}</p>
            <ToneBadge tone={profile.readOnly ? "sky" : "green"}>{profile.readOnly ? "قراءة فقط" : "صلاحيات نشطة"}</ToneBadge>
            <p className="mt-3 max-w-[30ch] text-[11px] leading-5 text-[#8b9690]">{profile.description}</p>
          </div>

          <div className="mt-5 space-y-2">
            {profile.capabilities.length > 0 ? (
              profile.capabilities.map((cap) => (
                <div key={cap} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                  <span className="text-[11.5px] font-semibold text-[#4c5b55]">{CAPABILITY_LABEL[cap]}</span>
                  <span className="chip chip-mint">مفعّلة</span>
                </div>
              ))
            ) : (
              <div className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                <span className="text-[11.5px] font-semibold text-[#4c5b55]">
                  {profile.platform ? "صلاحية إدارة المنصة" : "سجل المريض"}
                </span>
                <span className="chip chip-gray">نطاق خاص</span>
              </div>
            )}
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-8">
          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">البيانات الأساسية</h2>
            <div className="mt-4 grid gap-4 sm:grid-cols-2">
              <div>
                <label className="label">الاسم</label>
                <input value={name} onChange={(event) => setName(event.target.value)} className="input" />
              </div>
              <div>
                <label className="label">البريد</label>
                <input value={email} onChange={(event) => setEmail(event.target.value)} className="input" />
              </div>
              <div>
                <label className="label">الهاتف</label>
                <input value={phone} onChange={(event) => setPhone(event.target.value)} className="input text-right" dir="ltr" />
              </div>
              <div>
                <label className="label">الدور</label>
                <input value={profile.title} readOnly className="input bg-[#f5f8f5] text-[#66736d]" />
              </div>
            </div>
          </section>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <KeyRound size={17} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">تغيير كلمة المرور</h2>
            </div>
            <div className="mt-4 grid gap-4 sm:grid-cols-3">
              <div>
                <label className="label">الحالية</label>
                <input type="password" className="input" placeholder="••••••••" />
              </div>
              <div>
                <label className="label">الجديدة</label>
                <input type="password" className="input" placeholder="12 حرفًا على الأقل" />
              </div>
              <div>
                <label className="label">التأكيد</label>
                <input type="password" className="input" placeholder="••••••••" />
              </div>
            </div>
            <p className="mt-2 text-[10.5px] text-[#9aa59f]">12 حرفًا على الأقل، ولا تُستخدم كلمة مرور مركز أخرى.</p>
          </section>

          <div className="grid gap-4 sm:grid-cols-2">
            <section className="panel p-5">
              <div className="flex items-center gap-2">
                <Palette size={17} className="text-[#0e5e57]" />
                <h2 className="text-[16px] font-bold text-[#0b2321]">التفضيلات</h2>
              </div>
              <div className="mt-4 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-2 text-[12px] font-semibold text-[#4c5b55]">
                    <Globe2 size={14} /> اللغة
                  </span>
                  <span className="chip chip-mint">العربية</span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-2 text-[12px] font-semibold text-[#4c5b55]">
                    <Palette size={14} /> المظهر
                  </span>
                  <span className="chip chip-gray">فاتح</span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-2 text-[12px] font-semibold text-[#4c5b55]">
                    <Smartphone size={14} /> إشعارات الجوال
                  </span>
                  <span className="chip chip-mint">مفعّلة</span>
                </div>
              </div>
            </section>

            <section className="panel p-5">
              <div className="flex items-center gap-2">
                <Monitor size={17} className="text-[#0e5e57]" />
                <h2 className="text-[16px] font-bold text-[#0b2321]">الجلسات النشطة</h2>
              </div>
              <div className="mt-4 space-y-2.5">
                {[
                  { device: "هذا الجهاز", place: "القاهرة · Chrome", on: true },
                  { device: "تطبيق الجوال", place: "iPhone · ClinicFlow", on: false },
                ].map((row) => (
                  <div key={row.device} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                    <div>
                      <p className="text-[11.5px] font-bold text-[#26332e]">{row.device}</p>
                      <p className="mt-0.5 text-[10px] text-[#8b9690]">{row.place}</p>
                    </div>
                    <span className={`size-2 rounded-full ${row.on ? "bg-[#14b8a6]" : "bg-[#c9d8d0]"}`} />
                  </div>
                ))}
              </div>
            </section>
          </div>

          <section className="panel p-5">
            <div className="flex items-center gap-2">
              <ShieldCheck size={17} className="text-[#0e5e57]" />
              <h2 className="text-[16px] font-bold text-[#0b2321]">الأمان</h2>
            </div>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#eef2ee] p-3">
              <p className="text-[11.5px] leading-5 text-[#77837d]">
                تم تأكيد رقم الهاتف · آخر دخول اليوم. إلغاء الجلسات تُبطل كل الرموز فورًا.
              </p>
              <button type="button" onClick={() => toast("تم إلغاء الجلسات", "كل الرموز الأخرى أُبطلت.")} className="btn btn-ghost btn-sm">
                إنهاء الجلسات
              </button>
            </div>
          </section>

          <section className="rounded-2xl border border-[#f5d7d0] bg-[#fdf5f2] p-4">
            <p className="text-[13px] font-bold text-[#a94432]">تسجيل الخروج</p>
            <p className="mt-0.5 text-[11px] text-[#a97566]">ينهي جلستك على هذا الجهاز فقط.</p>
            <button
              type="button"
              onClick={() => {
                logout();
                router.push("/");
              }}
              className="btn btn-danger btn-sm mt-2"
            >
              <LogOut size={14} /> تسجيل الخروج
            </button>
          </section>
        </div>
      </div>
    </div>
  );
}
