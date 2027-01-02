"use client";

import { BranchLine } from "@/components/branch-line";
import { ImagePlus, Plus, Save, Trash2 } from "lucide-react";
import { useEffect, useState } from "react";
import { Modal } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { normalisePhone } from "@/lib/phone";
import { send, useCentre, type BranchRow } from "@/lib/centre";
import { ColourField } from "@/components/colour";
import { HoursEditor, HoursRows, blankWeek, namedDays, type HoursWeek, weekIssue } from "@/components/hours";
import { MapPin } from "@/components/map-pin";
import { DisplayLinks } from "@/components/display-links";
import { MessagingCredentials } from "@/components/messaging-credentials";
import { isManager } from "@/lib/permissions";
import { BannersSection } from "./banners";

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
/** The console's own two colours, for a centre that has not chosen its own yet. */
const DEFAULT_BRAND = "#2f6455";
const DEFAULT_SECONDARY = "#255043";

const isHex = (value: string | null | undefined): boolean =>
  typeof value === "string" && /^#[0-9a-fA-F]{6}$/.test(value);

export default function SettingsPage() {
  const { providerId, branding, profile, account, reload, reloadBranding } = useSession();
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
  // The field holds the colour that will be saved, never a CSS variable: the API takes
  // #rrggbb, and sending it "var(--brand)" is a 422 that looks like a colour bug.
  const [brand, setBrand] = useState(DEFAULT_BRAND);
  // The second colour is the centre's own choice, not a hue rotated from the first.
  const [secondary, setSecondary] = useState("#255043");
  // The centre's week. Null until the read comes back, so a form that never loaded a
  // week can never send one and wipe the hours the clinic set.
  const [centreHours, setCentreHours] = useState<HoursWeek | null>(null);
  // Whether the admin has touched the week. A form that saves only what it read keeps a
  // centre that never set hours from having a week written over it by an unrelated save.
  const [hoursDirty, setHoursDirty] = useState(false);
  // Whether the centre had no week at all when the form read it. A first week writes
  // only the days that were set; a week that already existed is written whole, because
  // the API replaces the value rather than merging into it.
  const [hoursWereEmpty, setHoursWereEmpty] = useState(false);
  const [stopNote, setStopNote] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [logo, setLogo] = useState<File | null>(null);
  // Whether the logo keeps a second copy with its background taken out. The platform
  // works that copy out from the picture itself; the manager only says whether they
  // want it, and the answer is yes unless they say otherwise.
  const [cutOut, setCutOut] = useState(true);
  const [logoPreview, setLogoPreview] = useState<string | null>(null);
  // The texture behind the header and the rail. Its own route, like the logo, so a
  // pattern the server refuses does not undo the rest of the form.
  const [pattern, setPattern] = useState<File | null>(null);
  const [patternPreview, setPatternPreview] = useState<string | null>(null);
  const [patternBusy, setPatternBusy] = useState(false);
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
    setBrand(isHex(centre.brandColour) ? (centre.brandColour as string) : DEFAULT_BRAND);
    setSecondary(isHex(centre.secondaryColour) ? (centre.secondaryColour as string) : DEFAULT_SECONDARY);
    // The API answers null for a centre that has never set a week, and null cannot be
    // drawn. The form starts from a week of unset days instead, so the first week can
    // actually be entered.
    setCentreHours(centre.hours ?? blankWeek());
    setHoursWereEmpty(centre.hours === null);
    setHoursDirty(false);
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

  // The chosen texture is shown before it is sent, for the same reason the logo is: a
  // file that is only a name in a box is a file nobody can judge.
  useEffect(() => {
    if (pattern === null) {
      setPatternPreview(null);

      return;
    }

    const url = URL.createObjectURL(pattern);
    setPatternPreview(url);

    return () => URL.revokeObjectURL(url);
  }, [pattern]);

  // What a failed upload actually says.
  //
  // A 422 is the server judging the file: wrong type, too big. Anything else - a route
  // the deployed API does not have yet, a service that is down, a network that dropped -
  // is not the person's picture, and telling them their file is wrong sends them to fix
  // the one thing that is fine. The bytes stay chosen either way, so a retry needs no
  // re-picking.
  const uploadFailure = (answer: Response | null, what: string): [string, string] => {
    const status = answer?.status ?? 0;

    if (status === 422) {
      return [`حُفظت البيانات، ولم يُرفع ${what}`, "تعذّر رفع الملف. جرّب صورة PNG أو JPG أصغر من ٢ ميجابايت."];
    }

    return [
      `حُفظت البيانات، ولم يُرفع ${what}`,
      "خدمة الصور غير متاحة الآن. حُفظت بياناتك، وأعد رفع الملف بعد قليل.",
    ];
  };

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

    // A window that ends before it starts is refused here, with the day named: the editor
    // keeps what was typed so both boxes can be filled in any order, and this is where the
    // finished week is judged.
    const issue = centreHours === null ? null : weekIssue(centreHours);

    if (issue !== null) {
      toast("لم تُحفظ الساعات", `${issue}: وقت النهاية يجب أن يكون بعد وقت البداية.`, "warning");

      return;
    }

    setBusy("save");
    try {
      await send(`providers/${providerId}`, "PATCH", {
        display_name: displayName.trim(),
        phone: centrePhone.value === "" ? null : centrePhone.value,
        address: address.trim() === "" ? null : address.trim(),
        name_ar: nameAr.trim() === "" ? null : nameAr.trim(),
        name_en: nameEn.trim() === "" ? null : nameEn.trim(),
        slogan: slogan.trim(),
        brand_color: isHex(brand) ? brand : DEFAULT_BRAND,
        secondary_color: isHex(secondary) ? secondary : DEFAULT_SECONDARY,
        // Only a week that was actually read is written back.
        ...(centreHours === null || !hoursDirty
          ? {}
          : { hours: hoursWereEmpty ? namedDays(centreHours) : centreHours }),
      });

      // The logo is its own route and its own file; a logo the server refuses does not
      // undo the rest of what was saved.
      if (logo !== null) {
        const form = new FormData();
        form.append("logo", logo);
        form.append("transparent", cutOut ? "1" : "0");

        const answer = await fetch(`/api/proxy/providers/${providerId}/logo`, { method: "POST", body: form }).catch(() => null);

        if (answer === null || !answer.ok) {
          toast(...uploadFailure(answer, "الشعار"), "warning");
        } else {
          setLogo(null);
        }
      }

      // The pattern is the same shape: its own route, its own file, and a refusal that
      // leaves the rest of the save standing.
      if (pattern !== null) {
        const form = new FormData();
        form.append("pattern", pattern);

        const answer = await fetch(`/api/proxy/providers/${providerId}/pattern`, { method: "POST", body: form }).catch(() => null);

        if (answer === null || !answer.ok) {
          toast(...uploadFailure(answer, "صورة النقش"), "warning");
        } else {
          setPattern(null);
        }
      }

      toast("تم الحفظ", "تم تحديث بيانات المركز.", "success");
      reloadCentre();
      // The shell writes the palette from the session's own copy of the centre, so the
      // saved colours repaint the sidebar, the buttons and the accents without a reload.
      await reloadBranding();
      await reload();
    } catch {
      toast("لم يُحفظ", "تعذّر حفظ التعديل. تأكد أنك مدير المركز.", "warning");
    } finally {
      setBusy(null);
    }
  };

  // Removing the texture is its own action, not a side effect of saving: a centre that
  // wants its flat colour back should not have to re-enter the rest of the form.
  const removePattern = async () => {
    if (providerId === null) return;

    setPatternBusy(true);

    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/pattern`, { method: "DELETE" }).catch(() => null);

      if (answer === null || !answer.ok) {
        toast("لم يُحذف النقش", "تعذّر حذف صورة النقش. تأكد أنك مدير المركز.", "warning");

        return;
      }

      setPattern(null);
      await reloadBranding();
      toast("تم الحذف", "رجعت خلفية الهيدر والقائمة إلى اللون الثابت.", "success");
    } finally {
      setPatternBusy(false);
    }
  };

  const saveBranch = async () => {
    if (providerId === null || draft === null) return;

    // The branch's own week is judged the same way as the centre's.
    const branchIssue = draft.hours === null ? null : weekIssue(draft.hours);

    if (branchIssue !== null) {
      toast("لم تُحفظ ساعات الفرع", `${branchIssue}: وقت النهاية يجب أن يكون بعد وقت البداية.`, "warning");

      return;
    }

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
        toast("حُفظ الفرع", "تم تحديث بيانات الفرع.", "success");
      }

      setDraft(null);
      reloadCentre();
    } catch {
      toast("لم يُحفظ الفرع", "تعذّر حفظ التعديل. تأكد أنك مدير المركز وأن الكود غير مستخدم.", "warning");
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
      toast("لم يتغيّر الفرع", "تعذّر حفظ التعديل.", "warning");
    } finally {
      setBranchBusy(false);
    }
  };

  const branches = centre?.branches ?? [];

  return (
    <div className="page-enter">
      {/* The centre's switch over everything of this kind: its offers on the patient's
          home screen and the messages it sends. It sits here because this is the centre's
          own page, and off has to mean nothing goes out at all. */}
      <OutreachSwitch providerId={providerId ?? ""} />

      {/* The centre's own record: one column of fields, the branches beside it, and the
          save at the head where the screen's one action belongs - not at the foot of a
          form the reader has already scrolled past. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">بيانات المركز</h1>
          <span className="text-[12px] text-[var(--muted)]">
            {centre === null ? "—" : (STATUS_LABEL[centre.status] ?? "حالة أخرى")}
          </span>
        </div>
        <button
          type="button"
          disabled={busy === "save" || state === "loading"}
          onClick={() => void save()}
          className="btn btn-primary btn-sm"
        >
          <Save size={14} />
          {busy === "save" ? "جارٍ الحفظ…" : "حفظ التعديل"}
        </button>
      </header>

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="border-t border-[var(--line)] pt-4 xl:col-span-7">
          <h2 className="mb-3 text-[14px] font-semibold text-[var(--ink)]">الهوية</h2>

          {state === "error" ? (
            <p className="text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل بيانات المركز</p>
          ) : (
            <div className="space-y-3">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم المركز</span>
                <input
                  value={displayName}
                  onChange={(event) => setDisplayName(event.target.value)}
                  className="input"
                />
              </label>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="block">
                  <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم المركز بالعربية</span>
                  <input
                    value={nameAr}
                    onChange={(event) => setNameAr(event.target.value)}
                    placeholder="كما يظهر في السايدبار والتطبيق"
                    className="input"
                  />
                </label>
                <label className="block">
                  <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم المركز بالإنجليزية</span>
                  <input
                    value={nameEn}
                    onChange={(event) => setNameEn(event.target.value)}
                    dir="ltr"
                    className="input"
                  />
                </label>
              </div>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">سطر تعريفي تحت الاسم (اختياري)</span>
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
                  <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اللون الأساسي</span>
                  <ColourField id="centre-brand" value={brand} onChange={setBrand} palette />
                </div>
                <div>
                  <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اللون الثانوي</span>
                  <ColourField id="centre-secondary" value={secondary} onChange={setSecondary} />
                </div>
              </div>

              {/* The logo: a picture is chosen, shown, and sent on save. */}
              <div>
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">شعار المركز</span>
                <div className="flex items-center gap-3">
                  {/* The saved logo, or the frame it will land in: a logo field with
                      nothing in it is the one place a person cannot see what is saved.
                      56px of height, width following the picture, so the mark is legible
                      and not just present. */}
                  <span
                    className={`flex h-14 shrink-0 items-center justify-center overflow-hidden border border-[var(--line)] ${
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
                  <span className="truncate text-[12px] text-[var(--muted)]" dir="ltr">
                    {logo === null ? "PNG · JPG · WebP" : logo.name}
                  </span>
                </div>
                {/* The background decision belongs with the upload: a logo drawn on a
                    white card is the shape most logos arrive in, and the platform can
                    take that card out. The manager is told what it does and what it
                    suits, and can keep the picture as it is. */}
                <label className="mt-2 flex cursor-pointer items-start gap-2 text-[12px] text-[var(--ink)]">
                  <input
                    type="checkbox"
                    className="mt-0.5"
                    checked={cutOut}
                    onChange={(event) => setCutOut(event.target.checked)}
                  />
                  <span>
                    <span className="font-semibold">أفرغ خلفية الشعار</span>
                    <span className="block text-[11px] leading-5 text-[var(--muted)]">
                      تُحسب من الصورة نفسها وتُستخدم على الهيدر وشاشة الدخول، فيظهر الشعار على لون المركز بدل مربع أبيض. الأنسب لشعار على خلفية سادة، ويُترك مغلقًا لشعار بخلفية مصمَّمة.
                    </span>
                  </span>
                </label>
              </div>

              {/* The texture behind the header and the rail. One picture, repeated over
                  the centre's own colour on both surfaces; removing it puts the flat
                  colour back without touching the rest of the form. */}
              <div>
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">نقش الهيدر والقائمة</span>
                <div className="flex items-center gap-3">
                  <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden border border-[var(--line)] bg-[var(--surface)]">
                    {patternPreview === null && branding.patternUrl === null ? null : (
                      <img
                        src={(patternPreview ?? branding.patternUrl) as string}
                        alt=""
                        className="size-full object-cover"
                      />
                    )}
                  </span>
                  <label
                    htmlFor="centre-pattern"
                    className={`flex items-center gap-1.5 text-[12px] font-semibold ${
                      branding.patternSupported
                        ? "cursor-pointer text-[var(--ink)] hover:underline"
                        : "cursor-not-allowed text-[var(--muted)]"
                    }`}
                  >
                    <input
                      id="centre-pattern"
                      className="hidden"
                      type="file"
                      accept="image/png,image/jpeg,image/webp"
                      // A server that was built before this field existed has no route to
                      // take the file: offering the picker there makes the person believe
                      // their picture is the problem.
                      disabled={!branding.patternSupported}
                      onChange={(event) => setPattern(event.target.files?.[0] ?? null)}
                    />
                    <ImagePlus size={14} />
                    <span>{pattern === null ? "اختر ملفًا" : "تغيير الملف"}</span>
                  </label>
                  {branding.patternUrl === null ? null : (
                    <button
                      type="button"
                      onClick={removePattern}
                      disabled={patternBusy}
                      className="flex items-center gap-1 text-[12px] font-semibold text-[var(--alert)] hover:underline disabled:opacity-50"
                    >
                      <Trash2 size={14} />
                      إزالة
                    </button>
                  )}
                  <span className="truncate text-[12px] text-[var(--muted)]" dir="ltr">
                    {pattern === null ? "PNG · JPG · WebP" : pattern.name}
                  </span>
                </div>
                {branding.patternSupported ? (
                  <p className="mt-1 text-[12px] text-[var(--muted)]">
                    صورة صغيرة تتكرّر خلف الهيدر والقائمة فوق لون المركز. النص يفضل فوقها بلون المركز.
                  </p>
                ) : (
                  <p className="mt-1 text-[12px] text-[var(--alert)]">
                    الرفع غير متاح على الخدمة الحالية، وملفك سليم. سيُفعَّل بعد تحديث الخدمة.
                  </p>
                )}
              </div>

              {/* The centre's week. Every branch that has not set its own follows this
                  one, so it is the default and the screen says so. */}
              <div>
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">ساعات عمل المركز</span>
                {centreHours === null ? (
                  <p className="border-t border-[var(--line-soft)] py-2 text-[12px] text-[var(--muted)]">
                    جارٍ تحميل الساعات…
                  </p>
                ) : (
                  <HoursEditor
                    week={centreHours}
                    onChange={(week) => {
                      setCentreHours(week);
                      setHoursDirty(true);
                    }}
                  />
                )}
              </div>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">الهاتف</span>
                <input
                  value={phone}
                  onChange={(event) => setPhone(event.target.value)}
                  dir="ltr"
                  inputMode="tel"
                  placeholder="0222345678"
                  className="input"
                />
                {phoneError === null ? null : <span className="mt-1 block text-[12px] text-[var(--alert)]">{phoneError}</span>}
              </label>
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">العنوان</span>
                <input
                  value={address}
                  onChange={(event) => setAddress(event.target.value)}
                  placeholder="الشارع والحي والمدينة"
                  className="input"
                />
              </label>

            </div>
          )}
        </section>

        <section className="border-t border-[var(--line)] pt-4 xl:col-span-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <h2 className="flex items-baseline gap-2 text-[14px] font-semibold text-[var(--ink)]">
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
            <p className="border-b border-[var(--line-soft)] py-6 text-[12px] text-[var(--muted)]">
              لا فروع بعد. أضف أول فرع لتبدأ المواعيد.
            </p>
          ) : (
            <div className="divide-y divide-[var(--line-soft)]">
              {branches.map((branch) => (
                <BranchLine
                  key={branch.id}
                  branch={branch}
                  mayWrite
                  busy={branchBusy}
                  centreHours={centre?.hours ?? null}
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

      {/* The key a patient's code is sent with. The manager's own, on the manager's own
          screen: it is the centre's secret, and nobody else can read or replace it. */}
      {providerId !== null && profile !== null && isManager(profile) ? (
        <>
          <BannersSection providerId={providerId} />
          <DisplayLinks providerId={providerId} branches={branches} />
          <MessagingCredentials providerId={providerId} phone={account.phone} />
        </>
      ) : null}

      <Modal
        open={draft !== null}
        onClose={() => setDraft(null)}
        title={draft?.id === null ? "إضافة فرع" : "تعديل الفرع"}
        subtitle="الاسم كما يراه الفريق، والعنوان الذي يذهب إليه المريض."
        width="max-w-[520px]"
        footer={
          // One primary and one cancel. Stopping a branch is destructive and belongs at
          // the foot of the body, behind a rule, not a slip away from حفظ الفرع.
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
            {stopNote === null ? null : (
              <p className="border-s-2 border-[var(--alert)] ps-2 text-[12px] font-semibold text-[var(--alert)]">{stopNote}</p>
            )}
            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم الفرع</span>
              <input
                value={draft.name}
                onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                className="input"
                placeholder="فرع المعادي"
              />
            </label>
            {/* The pin is placed on a map, not typed: a person who does not know what a
                latitude is can still point at the door. */}
            <div>
              <div className="mb-1 flex items-baseline justify-between gap-2">
                <span className="text-[12px] font-semibold text-[var(--muted)]">الموقع على الخريطة</span>
                {draft.latitude.trim() === "" || draft.longitude.trim() === "" ? (
                  <span className="text-[12px] text-[var(--muted)]">بلا دبوس</span>
                ) : (
                  <button
                    type="button"
                    onClick={() => setDraft({ ...draft, latitude: "", longitude: "" })}
                    className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                  >
                    أزل الدبوس
                  </button>
                )}
              </div>
              <MapPin
                latitude={draft.latitude.trim() === "" ? null : Number(draft.latitude)}
                longitude={draft.longitude.trim() === "" ? null : Number(draft.longitude)}
                onChange={(latitude, longitude) =>
                  setDraft({ ...draft, latitude: String(latitude), longitude: String(longitude) })
                }
              />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">كود الفرع</span>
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
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">المدينة</span>
                <input
                  value={draft.city}
                  onChange={(event) => setDraft({ ...draft, city: event.target.value })}
                  className="input"
                  placeholder="القاهرة"
                />
              </label>
            </div>
            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">العنوان</span>
              <input
                value={draft.addressLine}
                onChange={(event) => setDraft({ ...draft, addressLine: event.target.value })}
                className="input"
                placeholder="١٢ شارع ٩، المعادي"
              />
            </label>
            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">هاتف الفرع</span>
              <input
                value={draft.phone}
                onChange={(event) => setDraft({ ...draft, phone: event.target.value })}
                className="input text-start"
                dir="ltr"
                inputMode="tel"
                placeholder="0222345678"
              />
              {branchPhoneError === null ? null : (
                <span className="mt-1 block text-[12px] text-[var(--alert)]">{branchPhoneError}</span>
              )}
            </label>
            <label className="input">
              <input
                type="checkbox"
                checked={draft.isPrimary}
                onChange={(event) => setDraft({ ...draft, isPrimary: event.target.checked })}
                className="size-4 accent-[var(--brand)]"
              />
              <span className="text-[12px] font-semibold text-[var(--ink-soft)]">هذا هو الفرع الرئيسي</span>
            </label>
            <p className="text-[12px] leading-5 text-[var(--muted)]">
              الرئيسي واحد لكل مركز: اختياره هنا يرفع العلامة عن الفرع الذي كان رئيسيًا.
            </p>

            {/* The branch's own week, or the centre's. Two windows are the midday break
                and both are always on screen: the phone prints one string a day. */}
            <div>
              <div className="mb-1 flex items-baseline justify-between gap-2">
                <span className="text-[12px] font-semibold text-[var(--muted)]">ساعات العمل</span>
                {draft.hours === null ? (
                  <span className="text-[12px] text-[var(--muted)]">يتبع ساعات المركز</span>
                ) : (
                  <button
                    type="button"
                    onClick={() => setDraft({ ...draft, hours: null })}
                    className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                  >
                    اجعل الفرع يتبع المركز
                  </button>
                )}
              </div>
              {draft.hours === null ? (
                // Following the centre shows the centre's week, not the branch's old one:
                // a label that says "follows the centre" over the branch's own hours is
                // the screen contradicting itself.
                <HoursRows week={centre?.hours ?? null} />
              ) : (
                <HoursEditor week={draft.hours} onChange={(hours) => setDraft({ ...draft, hours })} />
              )}
              {draft.hours === null ? (
                <button
                  type="button"
                  onClick={() => setDraft({ ...draft, hours: {} })}
                  className="mt-2 text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  حدّد ساعات خاصة بهذا الفرع
                </button>
              ) : null}
            </div>

            {/* The end of the branch's own page, past a rule: the one thing here that
                takes the branch out of the patient's choice. A primary branch answers
                the attempt with the reason instead of doing it. */}
            {draft.id === null ? null : (
              <div className="border-t border-[var(--line-soft)] pt-3">
                <button
                  type="button"
                  onClick={() => {
                    const branch = branches.find((row) => row.id === draft.id);

                    if (branch === undefined) return;

                    if (branch.isPrimary && branch.status === "active") {
                      setStopNote("الفرع الرئيسي لا يُوقف قبل أن يصبح غيره رئيسيًا. اجعل فرعًا آخر رئيسيًا أولًا.");

                      return;
                    }

                    setStopNote(null);
                    void toggleBranch(branch);
                    setDraft(null);
                  }}
                  className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--alert)]"
                >
                  {branches.find((row) => row.id === draft.id)?.status === "active" ? "إيقاف الفرع" : "تشغيل الفرع"}
                </button>
              </div>
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}

/**
 * «العروض ورسائل المرضى»: one switch, two states, the same words on both sides of it.
 *
 * Off hides every offer from the patient app and refuses the centre's messages at the
 * API with `outreach_disabled`, so nothing of this kind goes out while it is off. On is
 * the ordinary state: the offers show, and a message the manager writes is sent.
 */
function OutreachSwitch({ providerId }: { providerId: string }) {
  const { toast } = useToast();
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  useEffect(() => {
    if (providerId === "") return;

    let live = true;

    void fetch(`/api/proxy/providers/${providerId}/banners`, { cache: "no-store" })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { enabled?: boolean }) : null))
      .then((body) => {
        if (live) setEnabled(body === null ? null : body.enabled !== false);
      })
      .catch(() => {
        if (live) setEnabled(null);
      });

    return () => {
      live = false;
    };
  }, [providerId]);

  if (enabled === null) return null;

  const flip = async (next: boolean): Promise<void> => {
    setBusy("flip");

    try {
      await send(`providers/${providerId}/banner-settings`, "PATCH", { enabled: next });
      setEnabled(next);
      toast(
        next ? "العروض والرسائل مفتوحة" : "العروض والرسائل موقوفة",
        next ? "ستظهر العروض وتُرسل الرسائل." : "لن يظهر عرض ولن تُرسل رسالة من المركز.",
        "success",
      );
    } catch {
      toast("لم يُحفظ", "تعذّر تغيير المفتاح.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <section className="mb-4 rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-[13.5px] font-semibold text-[var(--ink)]">العروض ورسائل المرضى</p>
          <p className="mt-0.5 text-[12px] leading-5 text-[var(--muted)]">
            {enabled
              ? "مفتوحة: تظهر عروض المركز في التطبيق، وتُرسل الرسائل من المركز."
              : "موقوفة: لا يظهر أي عرض في التطبيق، ولا تُرسل أي رسالة من المركز."}
          </p>
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={enabled}
          disabled={busy === "flip"}
          onClick={() => void flip(!enabled)}
          className={`relative h-7 w-12 rounded-full transition ${enabled ? "bg-[var(--brand)]" : "bg-[var(--line-strong)]"}`}
        >
          <span className={`absolute top-1 size-5 rounded-full bg-white transition-all ${enabled ? "start-1" : "start-6"}`} />
        </button>
      </div>
    </section>
  );
}
