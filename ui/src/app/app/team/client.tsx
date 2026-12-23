"use client";

import { Copy, KeyRound, Mail, Phone, UserMinus, UserPlus, Users } from "lucide-react";
import { useState } from "react";
import { Avatar, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { useMarketCatalogue } from "@/lib/centre";
import { useTeam, type Member } from "@/lib/reports";
import { normalisePhone } from "@/lib/phone";
import { proxied } from "@/lib/url";
import { fieldErrorsFrom, refusalMessage } from "@/lib/validation";
import { addMember, CAPABILITIES, resetMemberPassword, setMemberStatus, updateMember, type Capability } from "@/lib/team";

const ROLE_LABEL: Record<string, string> = {
  provider_supervisor: "مدير المركز",
  doctor: "طبيب",
  booking_employee: "استقبال",
  accountant: "محاسب",
};

/**
 * What the centre calls each post.
 *
 * The desk and the call centre hold one role underneath, and are two jobs on the screen:
 * two rows in the list of permissions, two sets of grants, and two answers to "who is
 * this?" on a member's row.
 */
const POST_LABEL: Record<string, string> = {
  supervisor: "مدير المركز",
  reception: "استقبال",
  call_center: "كول سنتر",
  doctor: "طبيب",
  accountant: "محاسب",
};

/** What a member is, in one word: the doctor's specialty, or the post they were hired into. */
const postLabel = (member: Member): string =>
  member.specialty ?? POST_LABEL[member.post] ?? ROLE_LABEL[member.roles[0] ?? ""] ?? "—";

/** The posts a manager hires for, each with the grants the post usually carries. */
const POSTS: { key: string; label: string; role: string; preset: string; grants: Capability[] }[] = [
  // A second administrator is a role the API accepts and the screen offers: a centre with
  // one supervisor has nobody to cover them, and promoting afterwards was the only way.
  {
    key: "supervisor",
    label: "مدير المركز",
    role: "provider_supervisor",
    preset: "",
    grants: ["finance", "operations", "clinical", "reports", "staff", "booking"],
  },
  { key: "reception", label: "استقبال", role: "booking_employee", preset: "reception", grants: ["operations", "finance"] },
  { key: "call_center", label: "كول سنتر", role: "booking_employee", preset: "call_center", grants: ["booking"] },
  { key: "doctor", label: "طبيب", role: "doctor", preset: "doctor", grants: ["clinical"] },
  { key: "accountant", label: "محاسب", role: "accountant", preset: "accountant", grants: ["finance", "reports"] },
];

/**
 * The centre's team.
 *
 * The API answers who is a member, their post and the capabilities they hold, and this
 * screen writes through the same routes: a member is added with an address (or a name and
 * a temporary password when the address has no account yet), the post fills in the grants
 * it usually carries, and every grant stays editable one by one afterwards. Nothing here
 * decides who may hold what: the server refuses a grant wider than the manager's own, and
 * records every change in the audit trail.
 */
export default function TeamPage() {
  const { providerId } = useSession();
  const { toast } = useToast();
  const [query, setQuery] = useState("");
  const { members, state, forbidden, reload } = useTeam(providerId);
  const { branches } = useMarketCatalogue(providerId);

  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<Member | null>(null);
  const [busy, setBusy] = useState(false);

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [post, setPost] = useState(POSTS[0].key);
  const [grants, setGrants] = useState<Capability[]>(POSTS[0].grants);
  const [branch, setBranch] = useState("");
  // What the API refused, field by field.
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  // What each job may open, decided once for everybody who holds it. The API has kept
  // this set since the team screen was written; no screen offered it, so a manager could
  // only change one person at a time.
  const [rolesOpen, setRolesOpen] = useState(false);
  const [roleDefaults, setRoleDefaults] = useState<Record<string, string[]> | null>(null);
  const [rolesBusy, setRolesBusy] = useState(false);
  const [rolesError, setRolesError] = useState<string | null>(null);

  const openRoles = async (): Promise<void> => {
    if (providerId === null) return;

    setRolesOpen(true);
    setRolesError(null);

    const answer = await fetch(`/api/proxy/providers/${providerId}/roles`, { cache: "no-store" }).catch(() => null);

    if (answer === null || !answer.ok) {
      setRolesError("تعذّر تحميل صلاحيات الأدوار.");

      return;
    }

    const body = (await answer.json().catch(() => ({}))) as { roles?: Record<string, string[]> };
    setRoleDefaults(body.roles ?? {});
  };

  const saveRole = async (post: string): Promise<void> => {
    if (providerId === null || roleDefaults === null) return;

    setRolesBusy(true);
    setRolesError(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/roles/${post}/capabilities`, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ capabilities: roleDefaults[post] ?? [] }),
      }).catch(() => null);

      if (answer === null || !answer.ok) {
        setRolesError("رفض الخادم الحفظ. تغيير صلاحيات الأدوار لمدير المركز.");

        return;
      }

      toast("حُفظت صلاحيات الوظيفة", POST_LABEL[post] ?? post, "success");
      reload();
    } finally {
      setRolesBusy(false);
    }
  };

  const [editPost, setEditPost] = useState("reception");
  const [editGrants, setEditGrants] = useState<Capability[]>([]);
  const [roleFilter, setRoleFilter] = useState("all");

  // A temporary password the API answers once. It is shown until the panel is closed and
  // never fetched again: the route hashes on write and has no read that returns it.
  const [resetResult, setResetResult] = useState<{ name: string; password: string } | null>(null);
  const [resetBusy, setResetBusy] = useState(false);
  const [copied, setCopied] = useState(false);

  const needle = query.trim();
  const shown = members.filter((member) => {
    if (roleFilter !== "all" && member.post !== roleFilter) return false;

    if (needle === "") return true;

    return `${member.name} ${member.email} ${member.phone ?? ""} ${member.jobTitle ?? ""} ${postLabel(member)}`.includes(needle);
  });

  // Only the jobs this centre actually has, in the order a centre hires them.
  const postsPresent = POSTS.map((one) => one.key).filter((key) => members.some((member) => member.post === key));

  const openAdd = () => {
    setName("");
    setEmail("");
    setPhone("");
    setPassword("");
    setPost(POSTS[0].key);
    setGrants(POSTS[0].grants);
    setBranch("");
    setFieldErrors({});
    setAdding(true);
  };

  const openEdit = (member: Member) => {
    setEditPost(member.post);
    setEditGrants(member.capabilities.filter((one): one is Capability => CAPABILITIES.some((cap) => cap.key === one)));
    setEditing(member);
  };

  const toggle = (list: Capability[], key: Capability): Capability[] =>
    list.includes(key) ? list.filter((one) => one !== key) : [...list, key];

  const save = async () => {
    if (providerId === null) return;

    if (name.trim() === "" || email.trim() === "") {
      toast("ناقص", "الاسم والبريد مطلوبان.", "warning");

      return;
    }

    if (password !== "" && password.length < 12) {
      toast("كلمة المرور قصيرة", "كلمة المرور المؤقتة ١٢ حرفًا على الأقل.", "warning");

      return;
    }

    const chosen = POSTS.find((one) => one.key === post) ?? POSTS[0];

    // The number as the API reads it, from whatever was typed.
    const number = normalisePhone(phone);

    if ("error" in number) {
      setFieldErrors({ phone: number.error });

      return;
    }

    setFieldErrors({});
    setBusy(true);
    try {
      await addMember(providerId, {
        email: email.trim(),
        name: name.trim(),
        password: password === "" ? undefined : password,
        phone: number.value === "" ? undefined : number.value,
        role: chosen.role,
        // A supervisor carries every capability by definition, so no preset is sent for
        // one: the API grants the role's own set.
        preset: chosen.preset === "" ? undefined : chosen.preset,
        capabilities: grants,
        branch_id: branch === "" ? null : branch,
      });
      toast("أُضيف العضو", `${name.trim()} · ${chosen.label}`, "success");
      setAdding(false);
      reload();
    } catch (error) {
      const refused = fieldErrorsFrom(error);

      if (Object.keys(refused).length > 0) {
        setFieldErrors(refused);
        toast("لم يُضف العضو", "راجع الحقول المعلَّمة أدناه.", "warning");
      } else {
        toast("لم يُضف العضو", refusalMessage(error) ?? "تعذّر الحفظ. حاول مرة أخرى.", "warning");
      }
    } finally {
      setBusy(false);
    }
  };

  const saveEdit = async () => {
    if (providerId === null || editing === null) return;

    setBusy(true);
    try {
      const chosen = POSTS.find((one) => one.key === editPost) ?? POSTS[0];

      await updateMember(providerId, editing.membershipId, {
        role: chosen.role,
        post: chosen.key,
        capabilities: editGrants,
      });
      toast("حُفظت الإعدادات", `${editing.name} · ${chosen.label}`, "success");
      setEditing(null);
      reload();
    } catch {
      toast("لم تُحفظ", "رفض الخادم التعديل.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const resetPassword = async (member: Member) => {
    if (providerId === null) return;

    setResetBusy(true);
    try {
      const answer = await resetMemberPassword(providerId, member.membershipId);
      const password = answer.temporary_password;

      if (typeof password !== "string" || password === "") {
        toast("لم تتغيّر كلمة المرور", "لم يرسل الخادم كلمة مرور مؤقتة. حاول مرة أخرى.", "warning");

        return;
      }

      setCopied(false);
      setResetResult({ name: member.name, password });
      toast("أُعيد تعيين كلمة المرور", `${member.name} سيغيّرها عند أول دخول.`, "success");
    } catch (error) {
      toast("لم تتغيّر كلمة المرور", refusalMessage(error) ?? "رفض الخادم إعادة التعيين.", "warning");
    } finally {
      setResetBusy(false);
    }
  };

  const toggleStatus = async (member: Member) => {
    if (providerId === null) return;

    setBusy(true);
    try {
      await setMemberStatus(providerId, member.membershipId, member.status === "active" ? "suspend" : "activate");
      toast(member.status === "active" ? "أُوقف العضو" : "أُعيد تفعيل العضو", member.name, "success");
      reload();
    } catch {
      toast("لم يتغيّر", "رفض الخادم التغيير. لا يمكن ترك المركز بلا مدير.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الفريق"
        title="فريق المركز"
        subtitle="من يعمل هنا، وبأي دور، وبأي صلاحيات — والصلاحيات المعروضة هي ما منحه الخادم لهذا العضو."
        actions={
          <>
            <button type="button" onClick={() => void openRoles()} className="btn btn-soft btn-sm">
              صلاحيات الوظائف
            </button>
            <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
              <UserPlus size={14} />
              أضف عضوًا
            </button>
          </>
        }
      />

      <div className="mb-4 panel flex items-center gap-3 p-4">
        <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
          <Users size={19} />
        </span>
        <div>
          <p className="text-[23px] font-bold leading-none text-[#0b2321]">{members.length}</p>
          <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">عضو في المركز</p>
        </div>
        {state === "error" ? (
          <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">
            {forbidden ? "قائمة الفريق تُعرض لمدير المركز فقط." : "تعذّر تحميل الفريق"}
          </span>
        ) : null}
      </div>

      <ListToolbar
        search={
          <select
            aria-label="تصفية بالوظيفة"
            value={roleFilter}
            onChange={(event) => setRoleFilter(event.target.value)}
            className="h-9 w-full rounded-xl border border-[#e6ebe6] bg-white px-3 text-[12.5px] font-semibold text-[#5c6a64] outline-none sm:w-auto"
          >
            <option value="all">كل الوظائف</option>
            {postsPresent.map((key) => (
              <option key={key} value={key}>
                {POST_LABEL[key]}
              </option>
            ))}
          </select>
        }
      >
        <SearchInput value={query} onChange={setQuery} placeholder="ابحث بالاسم أو البريد…" />
      </ListToolbar>

      <div className="panel divide-y divide-[#eef2ee] p-1.5">
        {state === "loading" ? (
          <p className="py-8 text-center text-[13px] text-[#8b9690]">جارٍ التحميل…</p>
        ) : shown.length === 0 ? (
          <p className="py-8 text-center text-[13px] text-[#8b9690]">لا أعضاء بهذا البحث.</p>
        ) : (
          shown.map((member) => (
            // The whole row is the way into the member: their settings, their permissions
            // and the switch that stops them all live in the panel it opens.
            <div
              key={member.membershipId}
              role="button"
              tabIndex={0}
              onClick={() => openEdit(member)}
              onKeyDown={(event) => {
                if (event.key !== "Enter" && event.key !== " ") return;

                event.preventDefault();
                openEdit(member);
              }}
              className="flex cursor-pointer items-center gap-3 p-3 transition hover:bg-[#f5f8f5] focus-visible:bg-[#f5f8f5] focus-visible:outline-none"
            >
              <Avatar name={member.name} size={38} photoUrl={proxied(member.photoUrl)} />
              <div className="min-w-0 flex-1">
                <p className="flex items-center gap-2 text-[13px] font-bold text-[#0b2321]">
                  {member.name}
                  {member.status !== "active" ? <ToneBadge tone="amber">موقوف</ToneBadge> : null}
                </p>
                <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-[#8b9690]">
                  <span className="truncate" dir="ltr">
                    <Mail size={10} className="me-1 inline" />
                    {member.email}
                  </span>
                  {member.phone === null ? null : (
                    <span className="truncate" dir="ltr">
                      <Phone size={10} className="me-1 inline" />
                      {member.phone}
                    </span>
                  )}
                </p>
              </div>
              <ToneBadge tone="gray">{postLabel(member)}</ToneBadge>
            </div>
          ))
        )}
      </div>

      <Modal
        open={rolesOpen}
        onClose={() => setRolesOpen(false)}
        title="صلاحيات الوظائف"
        subtitle="ما تفتحه كل وظيفة في المركز. الحفظ هنا يغيّر ما يحمله كل من يعمل بها، ويُسجَّل في سجل التدقيق."
        footer={
          <button type="button" onClick={() => setRolesOpen(false)} className="btn btn-soft btn-sm">
            إغلاق
          </button>
        }
      >
        {roleDefaults === null ? (
          <p className="py-6 text-center text-[12.5px] text-[#8b9690]">{rolesError ?? "جارٍ التحميل…"}</p>
        ) : (
          <div className="grid gap-3">
            {rolesError === null ? null : (
              <p className="rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[11.5px] text-[#a3432c]">{rolesError}</p>
            )}
            {Object.entries(roleDefaults).map(([post, caps]) => (
              <div key={post} className="rounded-xl border border-[#e6ebe6] p-3">
                <div className="mb-2 flex items-center justify-between gap-2">
                  <p className="text-[12.5px] font-bold text-[#26332e]">{POST_LABEL[post] ?? post}</p>
                  <button
                    type="button"
                    disabled={rolesBusy}
                    onClick={() => void saveRole(post)}
                    className="rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[11px] font-semibold text-white disabled:opacity-50"
                  >
                    احفظ
                  </button>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {CAPABILITIES.map((cap) => {
                    const held = caps.includes(cap.key);

                    return (
                      <button
                        key={cap.key}
                        type="button"
                        onClick={() =>
                          setRoleDefaults({
                            ...roleDefaults,
                            [post]: held ? caps.filter((one) => one !== cap.key) : [...caps, cap.key],
                          })
                        }
                        className={
                          held
                            ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                            : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
                        }
                      >
                        {cap.label}
                      </button>
                    );
                  })}
                </div>
                {post === "supervisor" ? (
                  <p className="mt-1.5 text-[10.5px] text-[#8b9690]">مدير المركز يملك كل الصلاحيات بحكم دوره.</p>
                ) : null}
              </div>
            ))}
          </div>
        )}
      </Modal>

      <Modal
        open={adding}
        onClose={() => setAdding(false)}
        title="عضو جديد"
        subtitle="بريد العضو، وبوستُه: الصلاحيات تُملأ من البوست وتبقى قابلة للتعديل بعده."
        footer={
          <>
            <button type="button" onClick={() => setAdding(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void save()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الإضافة…" : "أضف العضو"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="member-name">
                الاسم
              </label>
              <input
                id="member-name"
                className="input"
                aria-invalid={fieldErrors.name !== undefined}
                value={name}
                onChange={(event) => setName(event.target.value)}
              />
              {fieldErrors.name === undefined ? null : (
                <p className="mt-1 text-[11px] leading-4 text-[#a3432c]">{fieldErrors.name}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="member-email">
                البريد
              </label>
              <input
                id="member-email"
                dir="ltr"
                className="input"
                aria-invalid={fieldErrors.email !== undefined}
                value={email}
                onChange={(event) => setEmail(event.target.value)}
              />
              {fieldErrors.email === undefined ? null : (
                <p className="mt-1 text-[11px] leading-4 text-[#a3432c]">{fieldErrors.email}</p>
              )}
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="member-phone">
                الهاتف (اختياري)
              </label>
              <input
                id="member-phone"
                dir="ltr"
                inputMode="tel"
                placeholder="01012345678"
                className="input"
                aria-invalid={fieldErrors.phone !== undefined}
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
              />
              {fieldErrors.phone === undefined ? (
                <p className="mt-1 text-[11px] leading-4 text-[#9aa59f]">اكتبه كما تكتبه عادةً، مثل 01012345678.</p>
              ) : (
                <p className="mt-1 text-[11px] leading-4 text-[#a3432c]">{fieldErrors.phone}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="member-password">
                كلمة مرور مؤقتة (إن لم يكن له حساب)
              </label>
              <input
                id="member-password"
                type="password"
                dir="ltr"
                placeholder="12 حرفًا على الأقل"
                className="input"
                aria-invalid={fieldErrors.password !== undefined}
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
              {fieldErrors.password === undefined ? null : (
                <p className="mt-1 text-[11px] leading-4 text-[#a3432c]">{fieldErrors.password}</p>
              )}
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="member-post">
                البوست
              </label>
              <select
                id="member-post"
                className="input"
                value={post}
                onChange={(event) => {
                  const chosen = POSTS.find((one) => one.key === event.target.value) ?? POSTS[0];
                  setPost(chosen.key);
                  setGrants(chosen.grants);
                }}
              >
                {POSTS.map((one) => (
                  <option key={one.key} value={one.key}>
                    {one.label}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="label" htmlFor="member-branch">
                الفرع (اختياري)
              </label>
              <select id="member-branch" className="input" value={branch} onChange={(event) => setBranch(event.target.value)}>
                <option value="">كل الفروع</option>
                {branches.map((one) => (
                  <option key={one.id} value={one.id}>
                    {one.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div>
            <span className="label">الصلاحيات</span>
            <div className="flex flex-wrap gap-1.5">
              {CAPABILITIES.map((cap) => (
                <button
                  key={cap.key}
                  type="button"
                  onClick={() => setGrants((was) => toggle(was, cap.key))}
                  className={
                    grants.includes(cap.key)
                      ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                      : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
                  }
                >
                  {cap.label}
                </button>
              ))}
            </div>
          </div>
        </div>
      </Modal>

      {/* The member's own panel: who they are, the job they hold, what that job lets them
          open, and the switch that stops them. The row opens it; nothing on the row does
          anything else. */}
      <Modal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={`إعدادات ${editing?.name ?? ""}`}
        subtitle="الوظيفة والصلاحيات. لا تُمنح صلاحية أوسع من صلاحياتك أنت."
        footer={
          <>
            <div className="me-auto flex flex-wrap items-center gap-2">
              {editing === null ? null : (
                <>
                  <button
                    type="button"
                    disabled={busy || resetBusy}
                    onClick={() => void resetPassword(editing)}
                    className="btn btn-soft btn-sm"
                  >
                    <KeyRound size={12} />
                    {resetBusy ? "جارٍ التعيين…" : "إعادة تعيين كلمة المرور"}
                  </button>
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() => {
                      const member = editing;
                      setEditing(null);
                      void toggleStatus(member);
                    }}
                    className="btn btn-soft btn-sm"
                  >
                    <UserMinus size={12} />
                    {editing.status === "active" ? "إيقاف العضو" : "إعادة التفعيل"}
                  </button>
                </>
              )}
            </div>
            <button type="button" onClick={() => setEditing(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void saveEdit()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الحفظ…" : "احفظ"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div className="flex items-center gap-3 rounded-xl bg-[#f5f8f5] p-3">
            <Avatar name={editing?.name ?? ""} size={40} photoUrl={proxied(editing?.photoUrl ?? null)} />
            <div className="min-w-0">
              <p className="truncate text-[13px] font-bold text-[#0b2321]">{editing?.name}</p>
              <p className="truncate text-[11px] text-[#8b9690]" dir="ltr">
                {editing?.email}
              </p>
            </div>
          </div>
          <div>
            <label className="label" htmlFor="edit-post">
              الوظيفة
            </label>
            <select
              id="edit-post"
              className="input"
              value={editPost}
              onChange={(event) => {
                const chosen = POSTS.find((one) => one.key === event.target.value) ?? POSTS[0];
                setEditPost(chosen.key);
                setEditGrants(chosen.grants);
              }}
            >
              {POSTS.map((one) => (
                <option key={one.key} value={one.key}>
                  {one.label}
                </option>
              ))}
            </select>
          </div>
          <div>
            <span className="label">الصلاحيات</span>
            <div className="flex flex-wrap gap-1.5">
              {CAPABILITIES.map((cap) => (
                <button
                  key={cap.key}
                  type="button"
                  onClick={() => setEditGrants((was) => toggle(was, cap.key))}
                  className={
                    editGrants.includes(cap.key)
                      ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                      : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
                  }
                >
                  {cap.label}
                </button>
              ))}
            </div>
          </div>
        </div>
      </Modal>

      {/* The one time the temporary password is readable: the manager who asked for it
          copies it and hands it over. The server keeps only its hash, and the account is
          held on its first sign-in until the person replaces it. */}
      <Modal
        open={resetResult !== null}
        onClose={() => setResetResult(null)}
        title="كلمة مرور مؤقتة"
        subtitle="اعرضها على العضو الآن. لن يستطيع أحد عرضها مرة أخرى، وسيُطلب منه تغييرها عند أول دخول."
        footer={
          <>
            <button
              type="button"
              onClick={() => {
                if (resetResult === null) return;
                void navigator.clipboard?.writeText(resetResult.password).then(() => setCopied(true)).catch(() => undefined);
              }}
              className="btn btn-soft btn-sm"
            >
              <Copy size={12} />
              {copied ? "نُسخت" : "انسخ"}
            </button>
            <button type="button" onClick={() => setResetResult(null)} className="btn btn-primary btn-sm">
              تم
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <p className="text-[13px] text-[#5c6a64]">
            كلمة المرور المؤقتة لـ <span className="font-bold text-[#0b2321]">{resetResult?.name}</span>:
          </p>
          <p dir="ltr" className="select-all rounded-xl border border-[#e6ebe6] bg-[#f7faf7] px-4 py-3 text-center font-mono text-[16px] font-bold tracking-wide text-[#0b2321]">
            {resetResult?.password}
          </p>
          <p className="rounded-xl bg-[#fdf8ee] px-3 py-2 text-[11.5px] leading-5 text-[#8a6a1f]">
            لا تحفظها في رسالة أو ملف. الحساب يطلب كلمة جديدة عند أول تسجيل دخول.
          </p>
        </div>
      </Modal>
    </div>
  );
}
