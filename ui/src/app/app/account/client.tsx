"use client";

import { KeyRound, LogOut, Mail, ShieldCheck, User2 } from "lucide-react";
import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Avatar, PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { ROLE_LABEL } from "@/lib/permissions";
import { send, useAccount } from "@/lib/centre";

/**
 * The signed-in account.
 *
 * `PATCH auth/me` carries the name, `POST auth/password` the password, and the
 * memberships below are the ones the API returned for this session. The picture has its
 * own route that takes a file; this screen has no upload field, so it shows the picture
 * the account already has instead of offering a control it cannot finish.
 */
export default function AccountPage() {
  const router = useRouter();
  const { toast } = useToast();
  const { account, state, reload } = useAccount();
  const { memberships, profile, logout } = useSession();
  const [name, setName] = useState("");
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [busy, setBusy] = useState<"name" | "password" | "photo" | null>(null);
  const [photo, setPhoto] = useState<File | null>(null);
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
      toast("تم الحفظ", "حدّث الخادم اسم الحساب.", "success");
      reload();
    } catch {
      toast("لم يُحفظ", "رفض الخادم تعديل الاسم.", "warning");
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
        toast("لم تُرفع الصورة", "PNG أو JPG أو WebP، حتى ٢ ميجابايت.", "warning");

        return;
      }

      toast("تم", "صورتك صارت صورتك في الترويسة.", "success");
      reload();
      await reloadAccount();
      setPhoto(null);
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
    if (current === "" || next.length < 12) {
      toast("كلمة المرور قصيرة", "كلمة المرور الجديدة ١٢ حرفًا على الأقل.", "warning");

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
      <PageHeader
        eyebrow="حسابي"
        title="حسابك"
        subtitle="اسمك، وكلمة مرورك، والمراكز التي تعمل فيها."
        actions={
          <button
            type="button"
            onClick={() => {
              logout();
              router.replace("/");
            }}
            className="inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee]"
          >
            <LogOut size={15} />
            تسجيل الخروج
          </button>
        }
      />

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-7">
          <div className="mb-4 flex items-center gap-3">
            {photoPreview !== null || account?.photoUrl ? (
              <img
                src={photoPreview ?? (account?.photoUrl ?? "")}
                alt={account?.name ?? ""}
                className="size-12 shrink-0 rounded-full object-cover ring-1 ring-black/5"
              />
            ) : (
              <Avatar name={account?.name ?? "?"} color="var(--brand)" size={48} />
            )}
            <div className="min-w-0">
              <p className="truncate text-[15px] font-bold text-[#0b2321]">{account?.name ?? "…"}</p>
              <p className="flex items-center gap-1 text-[11.5px] text-[#77837d]">
                <Mail size={11} />
                {account?.email ?? ""}
              </p>
            </div>
            {account?.phone === null || account === null ? null : (
              <ToneBadge tone={account.phoneVerified ? "green" : "amber"}>
                {account.phoneVerified ? "الرقم مؤكد" : "الرقم غير مؤكد"}
              </ToneBadge>
            )}
          </div>

          <div className="mb-4 flex flex-wrap items-center gap-2">
            <label
              htmlFor="account-photo"
              className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-dashed border-[#cfdad4] bg-white px-3 py-2 text-[12px] font-semibold text-[#26332e]"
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

                  setPhoto(file);
                  setPhotoPreview(URL.createObjectURL(file));
                  void uploadPhoto(file);
                }}
              />
              <User2 size={14} />
              <span>{busy === "photo" ? "جارٍ الرفع…" : account?.photoUrl ? "تغيير الصورة" : "أضف صورتك"}</span>
            </label>
            {account?.photoUrl ? (
              <button
                type="button"
                disabled={busy === "photo"}
                onClick={() => void removePhoto()}
                className="inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3 py-2 text-[12px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee] disabled:opacity-50"
              >
                إزالة الصورة
              </button>
            ) : null}
            <span className="text-[11px] text-[#9aa59f]">PNG أو JPG أو WebP، حتى ٢ ميجابايت.</span>
          </div>

          {state === "error" ? (
            <p className="text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل بيانات الحساب</p>
          ) : (
            <div className="space-y-3">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">الاسم</span>
                <div className="flex gap-2">
                  <input
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] text-[#0b2321] outline-none focus:border-[var(--brand)]"
                  />
                  <button
                    type="button"
                    disabled={busy !== null}
                    onClick={() => void saveName()}
                    className="shrink-0 rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-60"
                  >
                    حفظ
                  </button>
                </div>
              </label>

              <div className="rounded-xl border border-[#eef2ee] p-3">
                <p className="mb-2 flex items-center gap-1.5 text-[12px] font-semibold text-[#4c5b55]">
                  <KeyRound size={13} />
                  تغيير كلمة المرور
                </p>
                <div className="grid gap-2 sm:grid-cols-2">
                  <input
                    value={current}
                    onChange={(event) => setCurrent(event.target.value)}
                    type="password"
                    placeholder="كلمة المرور الحالية"
                    dir="ltr"
                    className="rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[var(--brand)]"
                  />
                  <input
                    value={next}
                    onChange={(event) => setNext(event.target.value)}
                    type="password"
                    placeholder="الجديدة (١٢ حرفًا على الأقل)"
                    dir="ltr"
                    className="rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[var(--brand)]"
                  />
                </div>
                <button
                  type="button"
                  disabled={busy !== null}
                  onClick={() => void savePassword()}
                  className="mt-2 rounded-xl border border-[#e6ebe6] px-3.5 py-2 text-[12.5px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)] disabled:opacity-60"
                >
                  {busy === "password" ? "جارٍ التغيير…" : "تغيير كلمة المرور"}
                </button>
              </div>
            </div>
          )}
        </section>

        <section className="panel p-4 sm:p-5 xl:col-span-5">
          <h2 className="mb-3 flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
            <User2 size={17} className="text-[#9aa59f]" />
            عضوياتك
          </h2>

          {memberships.length === 0 ? (
            <p className="text-[12px] text-[#8b9690]">لا مركز مرتبط بهذا الحساب بعد.</p>
          ) : (
            <ul className="space-y-1.5">
              {memberships.map((membership) => (
                <li key={membership.membership_id} className="rounded-xl border border-[#e6ebe6] px-3 py-2.5">
                  <div className="flex items-center gap-2">
                    <p className="min-w-0 flex-1 truncate text-[12.5px] font-bold text-[#26332e]">{membership.provider_name}</p>
                    {membership.provider_id === profile?.id ? null : null}
                  </div>
                  <p className="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-[#8b9690]">
                    {membership.roles.map((role) => (
                      <ToneBadge key={role} tone="gray">
                        {ROLE_LABEL[role as keyof typeof ROLE_LABEL] ?? role}
                      </ToneBadge>
                    ))}
                    {membership.provider_wide ? "كل الفروع" : membership.branch_name ?? "فرع واحد"}
                  </p>
                  <p className="mt-1 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                    <ShieldCheck size={11} />
                    {membership.capabilities.length} صلاحية
                  </p>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </div>
  );
}
