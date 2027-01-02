"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { PhotoView } from "@/components/photo-view";
import { ROLE_LABEL } from "@/lib/permissions";
import { send, useAccount } from "@/lib/centre";
import { CAPABILITY_COUNT, counted } from "@/lib/count";

/** The letters a square slot shows when there is no picture: two, or one for a name with no second word. */
const initialsOf = (name: string): string => {
  const parts = name.replace(/^د\.\s*/, "").split(/\s+/).filter(Boolean);

  return parts.length > 1 ? (parts[0]?.[0] ?? "") + (parts[1]?.[0] ?? "") : (parts[0]?.slice(0, 2) ?? "");
};

/**
 * The signed-in account.
 *
 * `PATCH auth/me` carries the name, `POST auth/password` the password, and the
 * memberships below are the ones the API returned for this session. The picture has its
 * own route that takes a file; the file is sent as soon as it is chosen, and the screen
 * says what the server answered instead of assuming it saved.
 */
export default function AccountPage() {
  const router = useRouter();
  const { toast } = useToast();
  const { account, state, reload } = useAccount();
  const { memberships, logout } = useSession();
  const [name, setName] = useState("");
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [busy, setBusy] = useState<"name" | "password" | "photo" | null>(null);
  const [photoPreview, setPhotoPreview] = useState<string | null>(null);
  const { reloadAccount } = useSession();

  // Filled from the record once per version of it. Depending on the record object itself
  // re-ran on every render - the hook rebuilds it - and put the old name back over
  // whatever was being typed, so no edit ever reached the save button.
  useEffect(() => {
    if (account !== null) setName(account.name);
  }, [account?.id, account?.name]);

  const saveName = async () => {
    if (name.trim() === "") {
      toast("الاسم مطلوب", "اكتب اسمك كما تريد أن يظهر.", "warning");

      return;
    }

    setBusy("name");
    try {
      await send("auth/me", "PATCH", { name: name.trim() });
      toast("تم الحفظ", "تم تحديث اسم الحساب.", "success");
      reload();
    } catch {
      toast("لم يُحفظ", "تعذّر تعديل الاسم.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const uploadPhoto = async (file: File): Promise<void> => {
    setBusy("photo");
    try {
      const form = new FormData();
      form.append("photo", file);

      const answer = await fetch("/api/proxy/auth/me/photo", { method: "POST", body: form });

      if (!answer.ok) {
        setPhotoPreview(null);
        toast("لم تُرفع الصورة", "PNG أو JPG أو WebP، حتى ٢ ميجابايت.", "warning");

        return;
      }

      toast("تم", "صورتك صارت صورتك في الترويسة.", "success");
      reload();
      await reloadAccount();
      setPhotoPreview(null);
    } finally {
      setBusy(null);
    }
  };

  const removePhoto = async (): Promise<void> => {
    setBusy("photo");
    try {
      await fetch("/api/proxy/auth/me/photo", { method: "DELETE" });
      toast("أُزيلت الصورة", "عاد الحساب إلى حروفه الأولى.", "success");
      reload();
      await reloadAccount();
    } finally {
      setBusy(null);
    }
  };

  const savePassword = async () => {
    if (current === "" || next.length < 8) {
      toast("كلمة المرور قصيرة", "كلمة المرور الجديدة ٨ أحرف على الأقل.", "warning");

      return;
    }

    setBusy("password");
    try {
      await send("auth/password", "POST", { current_password: current, password: next });
      toast("تم التغيير", "كلمة المرور الجديدة صارت كلمة الدخول.", "success");
      setCurrent("");
      setNext("");
    } catch {
      toast("لم يتغيّر", "كلمة المرور الحالية غير صحيحة أو الجديدة مرفوضة.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      {/* The account is one column of four bands on one plane: who you are, your name,
          your password, and where you work. The head carries the one action a person
          comes here to finish - leaving - and the email beside the title is the fact
          that says which account this is. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">حسابي</h1>
          <span className="text-[12px] text-[var(--muted)]" dir="ltr">
            {account?.email ?? ""}
          </span>
        </div>
        <button
          type="button"
          onClick={() => {
            logout();
            router.replace("/");
          }}
          className="text-[12px] font-semibold text-[var(--ink)] hover:underline"
        >
          تسجيل الخروج
        </button>
      </header>

      <div className="max-w-[720px]">
        {/* Who the account is. The picture is the only thing here that can be wrong in a
            way the reader sees, so it shows what the server holds, not what was picked. */}
        <section className="border-b border-[var(--line)] py-3">
          {/* One group: the picture, the name, and the control that changes the picture
              with the note that says what it accepts. The slot is a square in both
              states - a photo, or the letters - so it does not change shape the day
              someone uploads one, and the letters sit in a neutral tint: coral is for
              the screen's state or its one action, and a placeholder is neither. */}
          <div className="flex items-start gap-3">
            {account?.photoUrl === undefined || account.photoUrl === null ? (
              <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden border border-[var(--line)] bg-[var(--wash)] text-[12px] font-semibold text-[var(--ink)]">
                {photoPreview !== null ? (
                  <img src={photoPreview} alt="" className="size-full object-cover" />
                ) : (
                  initialsOf(account?.name ?? "")
                )}
              </span>
            ) : (
              // The picture opens at size with the file itself to take away: the console
              // draws it at 40 pixels, which is enough to recognise and not enough to use.
              <PhotoView name={account.name} photoUrl={photoPreview ?? account.photoUrl} size={40}>
                <img
                  src={photoPreview ?? account.photoUrl}
                  alt=""
                  className="size-full border border-[var(--line)] object-cover"
                />
              </PhotoView>
            )}
            <div className="min-w-0 flex-1">
              <p className="truncate text-[15px] font-semibold text-[var(--ink)]">{account?.name ?? "…"}</p>
              <p className="flex flex-wrap items-center gap-x-1.5 text-[12px] text-[var(--muted)]">
                {account === null || account.phone === null ? null : (
                  <>
                    <span dir="ltr">{account.phone}</span>
                    <span>·</span>
                    <span>{account.phoneVerified ? "الرقم مؤكد" : "الرقم غير مؤكد"}</span>
                  </>
                )}
              </p>
              <div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                <label
                  htmlFor="account-photo"
                  className={`cursor-pointer text-[12px] font-semibold text-[var(--ink)] hover:underline ${
                    busy === "photo" ? "opacity-60" : ""
                  }`}
                >
                  <input
                    id="account-photo"
                    className="hidden"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    disabled={busy === "photo"}
                    onChange={(event) => {
                      const file = event.target.files?.[0] ?? null;

                      if (file === null) return;

                      setPhotoPreview(URL.createObjectURL(file));
                      void uploadPhoto(file);
                    }}
                  />
                  <span>
                    {busy === "photo" ? "جارٍ الرفع…" : account?.photoUrl ? "تغيير الصورة" : "أضف صورتك"}
                  </span>
                </label>
                {account?.photoUrl ? (
                  <button
                    type="button"
                    disabled={busy === "photo"}
                    onClick={() => void removePhoto()}
                    className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--ink)]"
                  >
                    إزالة
                  </button>
                ) : null}
                <span className="text-[12px] text-[var(--muted)]">PNG أو JPG أو WebP، حتى ٢ ميجابايت.</span>
              </div>
            </div>
          </div>
          {state === "error" ? (
            <p className="mt-2 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل بيانات الحساب.</p>
          ) : null}
        </section>

        <section className="border-b border-[var(--line)] py-3">
          <h2 className="mb-1 text-[14px] font-semibold text-[var(--ink)]">الاسم</h2>
          <p className="mb-2 text-[12px] text-[var(--muted)]">كما يظهر في الترويسة وفي سجل الزيارات.</p>
          <div className="flex gap-2">
            <input
              value={name}
              onChange={(event) => setName(event.target.value)}
              className="input flex-1"
              aria-label="الاسم"
            />
            <button
              type="button"
              disabled={busy === "name"}
              onClick={() => void saveName()}
              className="shrink-0 border border-[var(--line-strong)] px-3 text-[12px] font-semibold text-[var(--ink)] hover:bg-[var(--wash)]"
            >
              {busy === "name" ? "جارٍ الحفظ…" : "حفظ"}
            </button>
          </div>
        </section>

        <section className="border-b border-[var(--line)] py-3">
          <h2 className="mb-1 text-[14px] font-semibold text-[var(--ink)]">كلمة المرور</h2>
          <p className="mb-2 text-[12px] text-[var(--muted)]">٨ أحرف على الأقل. تُطلب الحالية قبل التغيير.</p>
          <div className="grid gap-2 sm:grid-cols-2">
            <input
              value={current}
              onChange={(event) => setCurrent(event.target.value)}
              type="password"
              placeholder="كلمة المرور الحالية"
              dir="ltr"
              className="input"
              aria-label="كلمة المرور الحالية"
            />
            <input
              value={next}
              onChange={(event) => setNext(event.target.value)}
              type="password"
              placeholder="الجديدة (٨ أحرف على الأقل)"
              dir="ltr"
              className="input"
              aria-label="كلمة المرور الجديدة"
            />
          </div>
          <button
            type="button"
            disabled={busy === "password"}
            onClick={() => void savePassword()}
            className="mt-2 border border-[var(--line-strong)] px-3 py-2 text-[12px] font-semibold text-[var(--ink)] hover:bg-[var(--wash)]"
          >
            {busy === "password" ? "جارٍ التغيير…" : "تغيير كلمة المرور"}
          </button>
        </section>

        {/* Where this account works, and in what post. The post is the column's question,
            so it leads: the centre, then the role, then how wide that membership reaches. */}
        <section className="py-3">
          <h2 className="mb-1 text-[14px] font-semibold text-[var(--ink)]">عضوياتك</h2>
          {memberships.length === 0 ? (
            <p className="border-t border-[var(--line-soft)] py-2 text-[12px] text-[var(--muted)]">
              لا مركز مرتبط بهذا الحساب بعد.
            </p>
          ) : (
            <ul className="border-t border-[var(--line-soft)]">
              {memberships.map((membership) => (
                <li
                  key={membership.membership_id}
                  className="flex min-h-[44px] flex-wrap items-center gap-x-2 gap-y-0.5 border-b border-[var(--line-soft)] py-2"
                >
                  <p className="min-w-0 flex-1 truncate text-[14px] font-semibold text-[var(--ink)]">
                    {membership.provider_name}
                    <span className="ms-2 text-[12px] font-normal text-[var(--muted)]">
                      {membership.roles
                        .map((role) => ROLE_LABEL[role as keyof typeof ROLE_LABEL] ?? role)
                        .join(" · ")}
                    </span>
                  </p>
                  <span className="shrink-0 text-[12px] text-[var(--muted)]">
                    {membership.provider_wide ? "كل الفروع" : membership.branch_name ?? "فرع واحد"} ·{" "}
                    {counted(membership.capabilities.length, CAPABILITY_COUNT)}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </div>
  );
}
