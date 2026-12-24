"use client";

import { BranchLine } from "@/components/branch-line";
import { ImagePlus, Plus, Save } from "lucide-react";
import { useEffect, useState } from "react";
import { Modal, PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { normalisePhone } from "@/lib/phone";
import { send, useCentre, type BranchRow } from "@/lib/centre";
import { ColourField } from "@/components/colour";
import { HoursEditor, weekText, type HoursWeek } from "@/components/hours";

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  pending: "قيد التفعيل",
  suspended: "موقوف",
  closed: "مغلق",
};

const BRANCH_LABEL: Record<string, string> = {
  active: "نشط",
  suspended: "موقوف",
  closed: "مغلق",
};

/** What the add and edit forms hold, in the shape the API takes. */
interface BranchDraft {
  id: string | null;
  code: string;
  name: string;
  addressLine: string;
  phone: string;
  city: string;
  isPrimary: boolean;
  status: string;
  /** The pin, as the two boxes hold it: text, so an empty box is no pin. */
  latitude: string;
  longitude: string;
  /** The branch's week as the form holds it; null means the branch never set one. */
  hours: HoursWeek | null;
}

const emptyDraft = (): BranchDraft => ({
  id: null,
  code: "",
  name: "",
  addressLine: "",
  phone: "",
  city: "",
  isPrimary: false,
  status: "active",
  latitude: "",
  longitude: "",
  hours: null,
});

/**
 * The centre's own record: what it is called, how it looks, and the branches it works in.
 *
 * `PATCH providers/{provider}` is the route behind the save button, and the screen says
 * what the server answered instead of assuming it saved. The centre's own name - Arabic
 * and English -, the line it writes about itself and the colour it picked at setup are
 * written on the same route. The logo has a route of its own (`POST
 * providers/{provider}/logo`) that takes a file, and it is uploaded from here with a
 * preview before it is sent. Branches are their own two routes, listed and written here.
 */
export default function SettingsPage() {
  const { providerId, branding, reload, reloadBranding } = useSession();
  const { toast } = useToast();
  const { centre, state, reload: reloadCentre } = useCentre(providerId);
  const [displayName, setDisplayName] = useState("");
  const [phone, setPhone] = useState("");
  const [phoneError, setPhoneError] = useState<string | null>(null);
  const [branchPhoneError, setBranchPhoneError] = useState<string | null>(null);
  const [address, setAddress] = useState("");
  const [nameAr, setNameAr] = useState("");
  const [nameEn, setNameEn] = useState("");
  const [slogan, setSlogan] = useState("");
  const [brand, setBrand] = useState("var(--brand)");
  // The second colour is the centre's own choice, not a hue rotated from the first.
  const [secondary, setSecondary] = useState("#c98a24");
  // The centre's week. Null until the read comes back, so a form that never loaded a
  // week can never send one and wipe the hours the clinic set.
  const [centreHours, setCentreHours] = useState<HoursWeek | null>(null);
  const [busy, setBusy] = useState(false);
  const [logo, setLogo] = useState<File | null>(null);
  const [logoPreview, setLogoPreview] = useState<string | null>(null);
  const [draft, setDraft] = useState<BranchDraft | null>(null);
  const [branchBusy, setBranchBusy] = useState(false);

  // The form is filled from the record once per version of it. Depending on the record
  // object itself re-ran on every render and wiped whatever was being typed.
  useEffect(() => {
    if (centre === null) return;

    setDisplayName(centre.displayName);
    setPhone(centre.phone ?? "");
    setAddress(centre.address ?? "");
    setNameAr(centre.nameAr ?? "");
    setNameEn(centre.nameEn ?? "");
    setSlogan(centre.slogan ?? "");
    setBrand(centre.brandColour ?? "var(--brand)");
    setSecondary(centre.secondaryColour ?? "#c98a24");
    setCentreHours(centre.hours);
  }, [
    centre?.id,
    centre?.displayName,
    centre?.phone,
    centre?.address,
    centre?.nameAr,
    centre?.nameEn,
    centre?.slogan,
    centre?.brandColour,
    centre?.secondaryColour,
  ]);

  // A picture chosen in the picker is shown before it is sent: the file is the browser's
  // own, and the address it lives at dies when the screen does.
  useEffect(() => {
    if (logo === null) {
      setLogoPreview(null);

      return;
    }

    const url = URL.createObjectURL(logo);
    setLogoPreview(url);

    return () => URL.revokeObjectURL(url);
  }, [logo]);

  const save = async () => {
    if (providerId === null) return;

    // The centre's number, typed the way a person types it and sent the way the API reads it.
    const centrePhone = normalisePhone(phone);

    if ("error" in centrePhone) {
      setPhoneError(centrePhone.error);

      return;
    }

    setPhoneError(null);

    if (displayName.trim() === "") {
      toast("الاسم مطلوب", "اكتب اسم المركز كما يظهر للمرضى.", "warning");

      return;
    }

    setBusy(true);
    try {
      await send(`providers/${providerId}`, "PATCH", {
        display_name: displayName.trim(),
        phone: centrePhone.value === "" ? null : centrePhone.value,
        address: address.trim() === "" ? null : address.trim(),
        name_ar: nameAr.trim() === "" ? null : nameAr.trim(),
        name_en: nameEn.trim() === "" ? null : nameEn.trim(),
        slogan: slogan.trim(),
        brand_color: brand,
        secondary_color: secondary,
        // Only a week that was actually read is written back.
        ...(centreHours === null ? {} : { hours: centreHours }),
      });

      // The logo is its own route and its own file; a logo the server refuses does not
      // undo the rest of what was saved.
      if (logo !== null) {
        const form = new FormData();
        form.append("logo", logo);

        const answer = await fetch(`/api/proxy/providers/${providerId}/logo`, { method: "POST", body: form }).catch(() => null);

        if (answer === null || !answer.ok) {
          toast("حُفظت البيانات، ولم يُرفع الشعار", "رفض الخادم الملف. جرّب صورة PNG أو JPG أصغر من ٢ ميجابايت.", "warning");
        } else {
          setLogo(null);
        }
      }

      toast("تم الحفظ", "حدّث الخادم بيانات المركز.", "success");
      reloadCentre();
      // The shell writes the palette from the session's own copy of the centre, so the
      // saved colours repaint the sidebar, the buttons and the accents without a reload.
      await reloadBranding();
      await reload();
    } catch {
      toast("لم يُحفظ", "رفض الخادم التعديل. تأكد أنك مدير المركز.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const saveBranch = async () => {
    if (providerId === null || draft === null) return;

    if (draft.name.trim() === "") {
      toast("اسم الفرع مطلوب", "اكتب اسم الفرع كما يظهر للفريق والمرضى.", "warning");

      return;
    }

    // The code is the branch's short name in the API; a branch without one gets the code
    // the centre would have typed, made from its own name.
    const code = (draft.code.trim() === "" ? draft.name.trim().slice(0, 12) : draft.code.trim()).toUpperCase();

    const branchPhone = normalisePhone(draft.phone);

    if ("error" in branchPhone) {
      setBranchPhoneError(branchPhone.error);

      return;
    }

    setBranchPhoneError(null);

    const body = {
      code,
      name: draft.name.trim(),
      address_line: draft.addressLine.trim() === "" ? null : draft.addressLine.trim(),
      phone: branchPhone.value === "" ? null : branchPhone.value,
      city: draft.city.trim() === "" ? null : draft.city.trim(),
      is_primary: draft.isPrimary,
      status: draft.status,
      // The map pin. An empty box clears it, so a branch is never left half-placed.
      latitude: draft.latitude.trim() === "" ? null : Number(draft.latitude),
      longitude: draft.longitude.trim() === "" ? null : Number(draft.longitude),
      // The branch's own week. Null is "this branch never set one and follows the centre",
      // and it is sent as null rather than as an empty week, which would shut every day.
      hours: draft.hours,
    };

    setBranchBusy(true);
    try {
      if (draft.id === null) {
        await send(`providers/${providerId}/branches`, "POST", body);
        toast("أُضيف الفرع", "الفرع الجديد ظاهر في القائمة الآن.", "success");
      } else {
        await send(`providers/${providerId}/branches/${draft.id}`, "PATCH", body);
        toast("حُفظ الفرع", "حدّث الخادم بيانات الفرع.", "success");
      }

      setDraft(null);
      reloadCentre();
    } catch {
      toast("لم يُحفظ الفرع", "رفض الخادم التعديل. تأكد أنك مدير المركز وأن الكود غير مستخدم.", "warning");
    } finally {
      setBranchBusy(false);
    }
  };

  const toggleBranch = async (branch: BranchRow) => {
    if (providerId === null) return;

    const next = branch.status === "active" ? "suspended" : "active";

    setBranchBusy(true);
    try {
      await send(`providers/${providerId}/branches/${branch.id}`, "PATCH", { status: next });
      toast(next === "active" ? "فُعّل الفرع" : "أُوقف الفرع", next === "active" ? "يمكن الحجز فيه من جديد." : "لن يظهر للحجز حتى يُفعَّل.", "success");
      reloadCentre();
    } catch {
      toast("لم يتغيّر الفرع", "رفض الخادم التعديل.", "warning");
    } finally {
      setBranchBusy(false);
    }
  };

  const branches = centre?.branches ?? [];

  return (
    <div className="page-enter">
      <PageHeader title="بيانات المركز" />

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="border-t border-[#e3e7e4] pt-4 xl:col-span-7">
          <h2 className="mb-3 text-[13px] font-semibold text-[var(--ink)]">الهوية</h2>

          {state === "error" ? (
            <p className="text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل بيانات المركز</p>
          ) : (
            <div className="space-y-3">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز</span>
                <input
                  value={displayName}
                  onChange={(event) => setDisplayName(event.target.value)}
                  className="input"
                />
              </label>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="block">
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز بالعربية</span>
                  <input
                    value={nameAr}
                    onChange={(event) => setNameAr(event.target.value)}
                    placeholder="كما يظهر في السايدبار والتطبيق"
                    className="input"
                  />
                </label>
                <label className="block">
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم المركز بالإنجليزية</span>
                  <input
                    value={nameEn}
                    onChange={(event) => setNameEn(event.target.value)}
                    dir="ltr"
                    className="input"
                  />
                </label>
              </div>

              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">سطر تعريفي تحت الاسم (اختياري)</span>
                <input
                  value={slogan}
                  onChange={(event) => setSlogan(event.target.value)}
                  maxLength={160}
                  placeholder="يظهر تحت اسم المركز في الترويسة"
                  className="input"
                />
              </label>

              <div className="grid gap-3 sm:grid-cols-2">
                <div>
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اللون الأساسي</span>
                  <ColourField id="centre-brand" value={brand} onChange={setBrand} palette />
                </div>
                <div>
                  <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اللون الثانوي</span>
                  <ColourField id="centre-secondary" value={secondary} onChange={setSecondary} />
                </div>
              </div>

              {/* The logo: a picture is chosen, shown, and sent on save. */}
              <div>
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">شعار المركز</span>
                <div className="flex items-center gap-3">
                  {/* The saved logo, or the frame it will land in: a logo field with
                      nothing in it is the one place a person cannot see what is saved.
                      56px of height, width following the picture, so the mark is legible
                      and not just present. */}
                  <span
                    className={`flex h-14 shrink-0 items-center justify-center overflow-hidden border border-[#e3e7e4] ${
                      logoPreview === null && (branding.logoUrl ?? null) === null ? "w-14" : ""
                    }`}
                  >
                    {logoPreview === null && (branding.logoUrl ?? null) === null ? null : (
                      <img
                        src={(logoPreview ?? branding.logoUrl) as string}
                        alt=""
                        className="h-full w-auto object-contain"
                      />
                    )}
                  </span>
                  <label
                    htmlFor="centre-logo"
                    className="flex cursor-pointer items-center gap-1.5 text-[12px] font-semibold text-[var(--ink)] hover:underline"
                  >
                    <input
                      id="centre-logo"
                      className="hidden"
                      type="file"
                      accept="image/png,image/jpeg,image/webp"
                      onChange={(event) => setLogo(event.target.files?.[0] ?? null)}
                    />
                    <ImagePlus size={14} />
                    <span>{logo === null ? "اختر ملفًا" : "تغيير الملف"}</span>
                  </label>
                  <span className="truncate text-[11px] text-[#8b9690]" dir="ltr">
                    {logo === null ? "PNG · JPG · WebP" : logo.name}
                  </span>
                </div>
              </div>

              {/* The centre's week. Every branch that has not set its own follows this
                  one, so it is the default and the screen says so. */}
              <div>
                <div className="mb-1 flex items-baseline justify-between gap-2">
                  <span className="text-[11.5px] font-semibold text-[#77837d]">ساعات عمل المركز</span>
                  <span className="text-[11px] text-[#8b9690]">يفتح عليها كل فرع لم يحدد ساعاته</span>
                </div>
                {centreHours === null ? (
                  <p className="border-t border-[#eef1ef] py-2 text-[12px] text-[#8b9690]">
                    {state === "loading" ? "جارٍ تحميل الساعات…" : "لم يحدد المركز ساعات بعد."}
                  </p>
                ) : (
                  <HoursEditor week={centreHours} onChange={setCentreHours} />
                )}
              </div>

              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">الهاتف</span>
                <input
                  value={phone}
                  onChange={(event) => setPhone(event.target.value)}
                  dir="ltr"
                  inputMode="tel"
                  placeholder="0222345678"
                  className="input"
                />
                {phoneError === null ? null : <span className="mt-1 block text-[11px] text-[#a3432c]">{phoneError}</span>}
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">العنوان</span>
                <input
                  value={address}
                  onChange={(event) => setAddress(event.target.value)}
                  placeholder="الشارع والحي والمدينة"
                  className="input"
                />
              </label>

              <div className="flex items-center gap-2 pt-1">
                <button
                  type="button"
                  disabled={busy || state === "loading"}
                  onClick={() => void save()}
                  className="btn btn-primary btn-sm"
                >
                  <Save size={14} />
                  {busy ? "جارٍ الحفظ…" : "حفظ التعديل"}
                </button>
                {centre === null ? null : (
                  <span className="text-[12px] text-[var(--muted)]">{STATUS_LABEL[centre.status] ?? centre.status}</span>
                )}
              </div>
            </div>
          )}
        </section>

        <section className="border-t border-[#e3e7e4] pt-4 xl:col-span-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <h2 className="flex items-baseline gap-2 text-[13px] font-semibold text-[var(--ink)]">
              الفروع
              <span className="text-[12px] font-normal text-[var(--muted)] tabular-nums">{branches.length}</span>
            </h2>
            <button
              type="button"
              onClick={() => setDraft(emptyDraft())}
              className="inline-flex shrink-0 items-center gap-1 text-[12px] font-semibold text-[var(--ink)] hover:underline"
            >
              <Plus size={13} /> إضافة فرع
            </button>
          </div>

          {branches.length === 0 ? (
            <p className="rounded-xl border border-dashed border-[#dfe6e0] px-3 py-6 text-center text-[12px] text-[#8b9690]">
              لا فروع بعد. أضف أول فرع لتبدأ المواعيد.
            </p>
          ) : (
            <div className="divide-y divide-[#eef2ee]">
              {branches.map((branch) => (
                <BranchLine
                  key={branch.id}
                  branch={branch}
                  mayWrite
                  busy={branchBusy}
                  onEdit={() =>
                    setDraft({
                      id: branch.id,
                      code: branch.code,
                      name: branch.name,
                      addressLine: branch.addressLine ?? "",
                      phone: branch.phone ?? "",
                      city: branch.city ?? "",
                      isPrimary: branch.isPrimary,
                      status: branch.status,
                      latitude: branch.latitude === null || branch.latitude === undefined ? "" : String(branch.latitude),
                      longitude: branch.longitude === null || branch.longitude === undefined ? "" : String(branch.longitude),
                      hours: branch.hours,
                    })
                  }
                  onToggle={() => void toggleBranch(branch)}
                />
              ))}
            </div>
          )}
        </section>
      </div>

      <Modal
        open={draft !== null}
        onClose={() => setDraft(null)}
        title={draft?.id === null ? "إضافة فرع" : "تعديل الفرع"}
        subtitle="الاسم كما يراه الفريق، والعنوان الذي يذهب إليه المريض."
        width="max-w-[520px]"
        footer={
          <div className="flex items-center justify-end gap-2">
            <button type="button" onClick={() => setDraft(null)} className="btn btn-ghost btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={branchBusy} onClick={() => void saveBranch()} className="btn btn-primary btn-sm">
              {branchBusy ? "جارٍ الحفظ…" : "حفظ الفرع"}
            </button>
          </div>
        }
      >
        {draft === null ? null : (
          <div className="space-y-3">
            <label className="block">
              <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم الفرع</span>
              <input
                value={draft.name}
                onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                className="input"
                placeholder="فرع المعادي"
              />
            </label>
            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">خط العرض (Latitude)</span>
                <input
                  value={draft.latitude}
                  onChange={(event) => setDraft({ ...draft, latitude: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  inputMode="decimal"
                  placeholder="30.0444"
                />
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">خط الطول (Longitude)</span>
                <input
                  value={draft.longitude}
                  onChange={(event) => setDraft({ ...draft, longitude: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  inputMode="decimal"
                  placeholder="31.2357"
                />
              </label>
            </div>
            <p className="text-[11px] leading-5 text-[#9aa59f]">
              مكان الفرع على الخريطة، وهو ما يظهر للمريض في التطبيق. انسخ الرقمين من خرائط جوجل: اضغط على الموقع
              بالزر الأيمن واختر الإحداثيات، فيظهر خط العرض أولًا ثم خط الطول. اتركهما فارغين إن لم تكن متأكدًا،
              ولا يُرسم للفرع دبوس حتى تصحّحه.
            </p>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">كود الفرع</span>
                <input
                  value={draft.code}
                  onChange={(event) => setDraft({ ...draft, code: event.target.value.toUpperCase() })}
                  className="input text-start"
                  dir="ltr"
                  maxLength={40}
                  placeholder="MAADI"
                />
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">المدينة</span>
                <input
                  value={draft.city}
                  onChange={(event) => setDraft({ ...draft, city: event.target.value })}
                  className="input"
                  placeholder="القاهرة"
                />
              </label>
            </div>
            <label className="block">
              <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">العنوان</span>
              <input
                value={draft.addressLine}
                onChange={(event) => setDraft({ ...draft, addressLine: event.target.value })}
                className="input"
                placeholder="١٢ شارع ٩، المعادي"
              />
            </label>
            <label className="block">
              <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">هاتف الفرع</span>
              <input
                value={draft.phone}
                onChange={(event) => setDraft({ ...draft, phone: event.target.value })}
                className="input text-start"
                dir="ltr"
                inputMode="tel"
                placeholder="0222345678"
              />
              {branchPhoneError === null ? null : (
                <span className="mt-1 block text-[11px] text-[#a3432c]">{branchPhoneError}</span>
              )}
            </label>
            <label className="input">
              <input
                type="checkbox"
                checked={draft.isPrimary}
                onChange={(event) => setDraft({ ...draft, isPrimary: event.target.checked })}
                className="size-4 accent-[var(--brand)]"
              />
              <span className="text-[12px] font-semibold text-[#26332e]">هذا هو الفرع الرئيسي</span>
            </label>
            <p className="text-[11px] leading-5 text-[#9aa59f]">
              الرئيسي واحد لكل مركز: اختياره هنا يرفع العلامة عن الفرع الذي كان رئيسيًا.
            </p>

            {/* The branch's own week, or the centre's. Two windows are the midday break
                and both are always on screen: the phone prints one string a day. */}
            <div>
              <div className="mb-1 flex items-baseline justify-between gap-2">
                <span className="text-[11.5px] font-semibold text-[#77837d]">ساعات العمل</span>
                {draft.hours === null ? (
                  <span className="text-[11px] text-[#8b9690]">يتبع ساعات المركز</span>
                ) : (
                  <button
                    type="button"
                    onClick={() => setDraft({ ...draft, hours: null })}
                    className="text-[11.5px] font-semibold text-[#3a4642] hover:underline"
                  >
                    اتبع ساعات المركز
                  </button>
                )}
              </div>
              {draft.hours === null ? (
                <p className="border-t border-[#eef1ef] py-2 text-[12px] text-[#6b7772]">
                  {centre?.hours === null || centre?.hours === undefined
                    ? "لا ساعات للمركز بعد، وهذا الفرع يتبعها."
                    : `يفتح على ساعات المركز: ${weekText(centre.hours)}.`}
                </p>
              ) : (
                <HoursEditor week={draft.hours} onChange={(hours) => setDraft({ ...draft, hours })} />
              )}
              {draft.hours === null ? (
                <button
                  type="button"
                  onClick={() => setDraft({ ...draft, hours: {} })}
                  className="mt-2 text-[11.5px] font-semibold text-[#3a4642] hover:underline"
                >
                  حدّد ساعات خاصة بهذا الفرع
                </button>
              ) : null}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
