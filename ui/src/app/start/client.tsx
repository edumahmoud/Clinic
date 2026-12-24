"use client";

import { ArrowLeft, Building2, Check } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { DoorShell } from "@/components/door";
import { ColourField } from "@/components/colour";
import { useSession } from "@/components/session";

/**
 * The centre a new account starts with.
 *
 * The account that finishes its first sign-in has no clinic behind it: this is the one
 * door that makes one, and the person who walks through it becomes its supervisor. The
 * type stays a free name because the API defines no closed set for it, so the list here
 * is a shortlist of the usual ones, not a rule.
 */
export default function StartClient() {
  const router = useRouter();
  const { reload } = useSession();
  const [type, setType] = useState("clinic");
  const [legalName, setLegalName] = useState("");
  const [displayName, setDisplayName] = useState("");
  const [nameAr, setNameAr] = useState("");
  const [nameEn, setNameEn] = useState("");
  const [slogan, setSlogan] = useState("");
  const [colour, setColour] = useState("#2f6455");
  const [logo, setLogo] = useState<File | null>(null);
  const [country, setCountry] = useState("EG");
  const [currency, setCurrency] = useState("EGP");
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  const create = async (event: React.FormEvent): Promise<void> => {
    event.preventDefault();
    setBusy(true);
    setFailure(null);

    const answer = await fetch("/api/proxy/providers", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        provider_type: type,
        legal_name: legalName.trim(),
        display_name: displayName.trim(),
        name_ar: nameAr.trim() === "" ? undefined : nameAr.trim(),
        name_en: nameEn.trim() === "" ? undefined : nameEn.trim(),
        slogan: slogan.trim() === "" ? undefined : slogan.trim(),
        brand_color: colour,
        country_code: country,
        default_currency: currency,
      }),
    }).catch(() => null);

    if (answer === null) {
      setFailure("تعذّر الوصول إلى الخادم. حاول مرة أخرى.");
      setBusy(false);

      return;
    }

    const payload = (await answer.json().catch(() => ({}))) as {
      message?: string;
      errors?: Record<string, string[]>;
      provider?: { id?: string };
    };

    if (!answer.ok) {
      const first = payload.errors === undefined ? undefined : Object.values(payload.errors)[0]?.[0];
      setFailure(first ?? payload.message ?? "تعذّر إنشاء المركز. حاول مرة أخرى.");
      setBusy(false);

      return;
    }

    // The logo belongs to the centre that now exists: it goes up before the screen moves
    // on, and a logo the server refuses does not lose the centre itself.
    const id = payload.provider?.id;

    if (logo !== null && typeof id === "string" && id !== "") {
      const form = new FormData();
      form.append("logo", logo);
      await fetch(`/api/proxy/providers/${id}/logo`, { method: "POST", body: form }).catch(() => null);
    }

    // The membership this created is what the app opens with, so the session is read
    // again before the dashboard draws itself. If the read does not come back with a
    // centre, the setup is not declared finished: the screen says so instead of sending
    // the person to a dashboard that would walk them straight back into the wizard.
    const rows = await reload().catch(() => []);

    if (rows.length === 0) {
      setFailure("أُنشئ المركز، لكن الجلسة لم تتحدّث بعد. أعد تحميل الصفحة لتفتح المركز.");
      setBusy(false);

      return;
    }

    router.replace("/app");
  };

  return (
    <DoorShell
      title="أنشئ مركزك"
      body="الحساب جاهز، ولم يبقَ إلا المركز الذي تعمل به: اسمه، ونوعه، ولونه."
      steps={["رقم الموبايل", "الكود", "كلمة المرور", "المركز"]}
      active={3}
      panelLabel="آخر خطوة"
      panelLead="ثم يبدأ اليوم"
      panelTitle="بقيت خطوة واحدة:"
      panelAccent="المركز الذي تعمل به."
      panelBody="المركز هو ما يجمع الفريق والمواعيد والمال. تكتب اسمه الآن، ويمكنك تعديل بياناته وشعاره بعد ذلك من الإعدادات."
      panelFooter="يبدأ المركز بحالة انتظار حتى تُعتمده إدارة المنصة، ويمكنك تجهيز فريقه من الآن."
    >
      <form className="space-y-4" onSubmit={(event) => void create(event)}>
        <div>
          <label className="label" htmlFor="type">
            نوع المركز
          </label>
          <select id="type" className="select" value={type} onChange={(event) => setType(event.target.value)}>
            <option value="clinic">عيادة</option>
            <option value="center">مركز طبي</option>
            <option value="hospital">مستشفى</option>
            <option value="lab">معمل</option>
          </select>
        </div>

        <div>
          <label className="label" htmlFor="legal-name">
            الاسم القانوني
          </label>
          <input
            id="legal-name"
            className="input"
            required
            value={legalName}
            onChange={(event) => setLegalName(event.target.value)}
          />
        </div>

        <div>
          <label className="label" htmlFor="display-name">
            الاسم الذي يراه المرضى
          </label>
          <input
            id="display-name"
            className="input"
            required
            value={displayName}
            onChange={(event) => setDisplayName(event.target.value)}
          />
        </div>

        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label className="label" htmlFor="name-ar">
              الاسم بالعربية
            </label>
            <input id="name-ar" className="input" value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
          </div>
          <div>
            <label className="label" htmlFor="name-en">
              الاسم بالإنجليزية
            </label>
            <input
              id="name-en"
              dir="ltr"
              className="input text-start"
              value={nameEn}
              onChange={(event) => setNameEn(event.target.value)}
            />
          </div>
        </div>

        <div>
          <label className="label" htmlFor="slogan">
            سطر تعريفي تحت الاسم
          </label>
          <input
            id="slogan"
            className="input"
            maxLength={160}
            placeholder="مثال: عيادة متخصصة في تقويم الأسنان"
            value={slogan}
            onChange={(event) => setSlogan(event.target.value)}
          />
          <p className="mt-1.5 text-[12px] text-[var(--muted)]">يظهر تحت اسم المركز في الترويسة. اتركه فارغًا إن لم ترد سطرًا.</p>
        </div>

        <div>
          <label className="label" htmlFor="colour">
            لون المركز
          </label>
          <ColourField id="colour" value={colour} onChange={setColour} palette />
        </div>

        {/* The picker is the screen's own, in the screen's own words: a browser's native
            file control speaks the browser's language, not the centre's. */}
        <div>
          <span className="label">شعار المركز</span>
          <label
            htmlFor="centre-logo"
            className="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-[var(--line-strong)] bg-[var(--surface)] px-3.5 py-3"
          >
            <input
              id="centre-logo"
              className="hidden"
              type="file"
              accept="image/png,image/jpeg,image/webp"
              onChange={(event) => setLogo(event.target.files?.[0] ?? null)}
            />
            <span className="btn btn-soft btn-sm">
              <Building2 size={15} />
              <span>اختر ملفًا</span>
            </span>
            <span className="truncate text-[12px] text-[var(--muted)]" dir="ltr">
              {logo === null ? "لم يُختر ملف" : logo.name}
            </span>
          </label>
          <p className="mt-1.5 text-[12px] text-[var(--muted)]">PNG أو JPG أو WebP، ويُفضل مربّع.</p>
        </div>

        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label className="label" htmlFor="country">
              الدولة
            </label>
            <input
              id="country"
              dir="ltr"
              maxLength={2}
              className="input text-start"
              value={country}
              onChange={(event) => setCountry(event.target.value.toUpperCase())}
            />
          </div>
          <div>
            <label className="label" htmlFor="currency">
              العملة
            </label>
            <input
              id="currency"
              dir="ltr"
              maxLength={3}
              className="input text-start"
              value={currency}
              onChange={(event) => setCurrency(event.target.value.toUpperCase())}
            />
          </div>
        </div>

        {failure !== null && (
          <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
            {failure}
          </p>
        )}

        <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
          <span>{busy ? "جارٍ الإنشاء…" : "أنشئ المركز وابدأ"}</span>
          <span className="grid size-7 place-items-center rounded-full bg-white/15">
            {busy ? <Check size={16} /> : <ArrowLeft size={16} />}
          </span>
        </button>
      </form>
    </DoorShell>
  );
}
