"use client";

import { Building2, MapPin, Palette, Save } from "lucide-react";
import { useEffect, useState } from "react";
import { PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send, useCentre } from "@/lib/centre";
import { ColourField } from "@/components/colour";

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  pending: "قيد التفعيل",
  suspended: "موقوف",
  closed: "مغلق",
};

/**
 * The centre's own record: its name, its phone, its address and its branches.
 *
 * `PATCH providers/{provider}` is the route behind the save button, and the screen says
 * what the server answered instead of assuming it saved. The centre's own name - Arabic
 * and English - and the colour it picked at setup are written on the same route, so the
 * institution a person sees in the sidebar is the one this screen sets. The logo has a
 * route of its own (`POST providers/{provider}/logo`) that takes a file; this screen does
 * not carry an upload field yet, so it does not draw a button for it.
 */
export default function SettingsPage() {
  const { providerId, reload } = useSession();
  const { toast } = useToast();
  const { centre, state, reload: reloadCentre } = useCentre(providerId);
  const [displayName, setDisplayName] = useState("");
  const [phone, setPhone] = useState("");
  const [address, setAddress] = useState("");
  const [nameAr, setNameAr] = useState("");
  const [nameEn, setNameEn] = useState("");
  const [slogan, setSlogan] = useState("");
  const [brand, setBrand] = useState("var(--brand)");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (centre === null) return;

    setDisplayName(centre.displayName);
    setPhone(centre.phone ?? "");
    setAddress(centre.address ?? "");
    setNameAr(centre.nameAr ?? "");
    setNameEn(centre.nameEn ?? "");
    setSlogan(centre.slogan ?? "");
    setBrand(centre.brandColour ?? "var(--brand)");
  }, [centre]);

  const save = async () => {
    if (providerId === null) return;

    if (displayName.trim() === "") {
      toast("الاسم مطلوب", "اكتب اسم المركز كما يظهر للمرضى.", "warning");

      return;
    }

    setBusy(true);
    try {
      await send(`providers/${providerId}`, "PATCH", {
        display_name: displayName.trim(),
        phone: phone.trim() === "" ? null : phone.trim(),
        address: address.trim() === "" ? null : address.trim(),
        name_ar: nameAr.trim() === "" ? null : nameAr.trim(),
        name_en: nameEn.trim() === "" ? null : nameEn.trim(),
        slogan: slogan.trim(),
        brand_color: brand,
      });
      toast("تم الحفظ", "حدّث الخادم بيانات المركز.", "success");
      reloadCentre();
      await reload();
    } catch {
      toast("لم يُحفظ", "رفض الخادم التعديل. تأكد أنك مدير المركز.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إعدادات المركز"
        title="بيانات المركز"
        subtitle="الاسم والعنوان كما يظهران للمرضى، والفروع التي يعمل فيها المركز."
      />

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-7">
          <h2 className="mb-3 flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
            <Building2 size={17} className="text-[#9aa59f]" />
            الهوية
          </h2>

          {state === "error" ? (
            <p className="text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل بيانات المركز</p>
          ) : (
            <div className="space-y-3">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز</span>
                <input
                  value={displayName}
                  onChange={(event) => setDisplayName(event.target.value)}
                  className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                />
              </label>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="block">
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز بالعربية</span>
                  <input
                    value={nameAr}
                    onChange={(event) => setNameAr(event.target.value)}
                    placeholder="كما يظهر في السايدبار والتطبيق"
                    className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                  />
                </label>
                <label className="block">
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز بالإنجليزية</span>
                  <input
                    value={nameEn}
                    onChange={(event) => setNameEn(event.target.value)}
                    dir="ltr"
                    className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                  />
                </label>
              </div>

              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">سطر تعريفي تحت الاسم</span>
                <input
                  value={slogan}
                  onChange={(event) => setSlogan(event.target.value)}
                  maxLength={160}
                  placeholder="يظهر تحت اسم المركز في الترويسة"
                  className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                />
                <span className="mt-1 block text-[11px] text-[#9aa59f]">اتركه فارغًا ليختفي السطر من الترويسة.</span>
              </label>

              <div>
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">
                  <Palette size={12} className="me-1 inline" />
                  لون المركز
                </span>
                <ColourField
                  id="centre-brand"
                  value={brand}
                  onChange={setBrand}
                  hint="اللون الذي تلبسه أزرار المركز وشاشاته."
                />
              </div>

              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">الهاتف</span>
                <input
                  value={phone}
                  onChange={(event) => setPhone(event.target.value)}
                  dir="ltr"
                  className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                />
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">العنوان</span>
                <input
                  value={address}
                  onChange={(event) => setAddress(event.target.value)}
                  className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                />
              </label>

              <div className="flex items-center gap-2 pt-1">
                <button
                  type="button"
                  disabled={busy || state === "loading"}
                  onClick={() => void save()}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-60"
                >
                  <Save size={14} />
                  {busy ? "جارٍ الحفظ…" : "حفظ التعديل"}
                </button>
                {centre === null ? null : (
                  <ToneBadge tone={centre.status === "active" ? "green" : "amber"}>
                    {STATUS_LABEL[centre.status] ?? centre.status}
                  </ToneBadge>
                )}
              </div>
            </div>
          )}
        </section>

        <section className="panel p-4 sm:p-5 xl:col-span-5">
          <h2 className="mb-3 flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
            <MapPin size={17} className="text-[#9aa59f]" />
            الفروع
            <span className="text-[11.5px] font-semibold text-[#8b9690]">{centre?.branches.length ?? 0}</span>
          </h2>

          {(centre?.branches ?? []).length === 0 ? (
            <p className="text-[12px] text-[#8b9690]">لا فروع مسجّلة للمركز بعد.</p>
          ) : (
            <ul className="space-y-1.5">
              {(centre?.branches ?? []).map((branch) => (
                <li key={branch.id} className="flex items-center gap-2 rounded-xl border border-[#e6ebe6] px-3 py-2">
                  <div className="min-w-0">
                    <p className="truncate text-[12.5px] font-semibold text-[#26332e]">{branch.name}</p>
                    <p className="truncate text-[10.5px] text-[#8b9690]">
                      {branch.code}
                      {branch.city === null ? "" : ` · ${branch.city}`}
                    </p>
                  </div>
                  <ToneBadge tone={branch.status === "active" ? "green" : "gray"}>{branch.status === "active" ? "نشط" : branch.status}</ToneBadge>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      <p className="mt-4 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] px-3 py-2 text-[11.5px] leading-5 text-[#8a6a1f]">
        شعار المركز له مسار مستقل في الـAPI يستقبل ملفًا، ولم يُوصَّل بحقل رفع في هذه الشاشة بعد؛ تغييره من تطبيق المركز.
      </p>
    </div>
  );
}
