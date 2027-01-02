"use client";

import { POST_LABEL } from "@/lib/permissions";

import { Copy, KeyRound, UserMinus, UserPlus, Users } from "lucide-react";
import { useState } from "react";
import { Modal, SearchInput } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { useMarketCatalogue } from "@/lib/centre";
import { useTeam, type Member } from "@/lib/reports";
import { counted, MEMBER_COUNT } from "@/lib/format";
import { InitialsAvatar } from "@/components/initials-avatar";
import { PhotoView } from "@/components/photo-view";
import { normalisePhone } from "@/lib/phone";
import { fieldErrorsFrom, refusalMessage } from "@/lib/validation";
import { addMember, CAPABILITIES, removeMember, resetMemberPassword, setMemberBranches, setMemberStatus, updateMember, type Capability } from "@/lib/team";
import { POST_LABEL as POST_WORDS, type PostLabelMap } from "@/lib/permissions";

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

/**
 * The post a member was hired into, always first: it is the column's question and the
 * one the filter beside it asks. A doctor's specialty follows it, because a specialty
 * alone leaves the column holding two different kinds of fact.
 */
const postLabel = (member: Member): string => {
  const post = (POST_WORDS as PostLabelMap)[member.post] ?? ROLE_LABEL[member.roles[0] ?? ""] ?? "—";

  const specialty = member.specialty;

  return specialty === null || specialty === undefined || specialty === "" ? post : `${post} · ${specialty}`;
};

/** The posts a manager hires for, each with the grants the post usually carries. */
const POSTS: { key: string; label: string; role: string; preset: string; grants: Capability[] }[] = [
  // A second administrator is a role the API accepts and the screen offers: a centre with
  // one supervisor has nobody to cover them, and promoting afterwards was the only way.
  {
    key: "supervisor",
    label: "مدير المركز",
    role: "provider_supervisor",
    preset: "",
    grants: ["booking", "collection", "clinical", "finance", "operations", "reports", "staff"],
  },
  // The chips mirror the API's own post defaults, so the screen and the seed cannot
  // disagree: the door books, arrives and takes money; the phone line only books.
  { key: "reception", label: "استقبال", role: "booking_employee", preset: "reception", grants: ["booking", "operations", "collection"] },
  // The phones take the calls: the queue itself is the `calls` grant, and it is the
  // screen this post works from. Booking alone leaves them with no front door at all.
  { key: "call_center", label: "كول سنتر", role: "booking_employee", preset: "call_center", grants: ["booking", "calls"] },
  { key: "doctor", label: "طبيب", role: "doctor", preset: "doctor", grants: ["clinical"] },
  { key: "accountant", label: "محاسب", role: "accountant", preset: "accountant", grants: ["finance", "collection", "reports"] },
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
  const { providerId, profile } = useSession();
  const { toast } = useToast();
  const [query, setQuery] = useState("");
  const { members, state, forbidden, reload } = useTeam(providerId);
  const { branches } = useMarketCatalogue(providerId);

  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<Member | null>(null);
  // The owner may grant any capability in his own centre; everyone else may not grant
  // more than they hold. The sheet says which of the two it is.
  const isOwner = profile !== null && profile.roles.includes("provider_supervisor");
  const [busy, setBusy] = useState<string | null>(null);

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
        setRolesError("تعذّر الحفظ. تغيير صلاحيات الأدوار لمدير المركز.");

        return;
      }

      toast("حُفظت صلاحيات الوظيفة", (POST_WORDS as PostLabelMap)[post] ?? ROLE_LABEL[(post ?? "") as keyof typeof ROLE_LABEL] ?? "الوظيفة", "success");
      reload();
    } finally {
      setRolesBusy(false);
    }
  };

  const [editPost, setEditPost] = useState("reception");
  const [editPhone, setEditPhone] = useState("");
  const [editPhoneError, setEditPhoneError] = useState<string | null>(null);
  const [editRefusal, setEditRefusal] = useState<string | null>(null);
  const [editGrants, setEditGrants] = useState<Capability[]>([]);
  // Which branches the member works on. Empty is the whole centre, by the API's own
  // rule, so the screen says «كل الفروع» in words rather than leaving it invisible.
  const [editBranches, setEditBranches] = useState<string[]>([]);
  const [branchesBusy, setBranchesBusy] = useState(false);
  const [roleFilter, setRoleFilter] = useState("all");

  // A temporary password the API answers once. It is shown until the panel is closed and
  // never fetched again: the route hashes on write and has no read that returns it.
  const [resetResult, setResetResult] = useState<{ name: string; password: string } | null>(null);
  const [resetBusy, setResetBusy] = useState(false);
  // Removal is the one action on this screen that cannot be undone by clicking again, so
  // it asks twice: the first click arms the button, the second one removes the member.
  const [removeArmed, setRemoveArmed] = useState<string | null>(null);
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

  // A member's branches are their own route: the roles and the capabilities stay as they
  // are, and only their reach changes. An empty list is the whole centre.
  const saveBranches = async (): Promise<void> => {
    if (providerId === null || editing === null) return;

    setBranchesBusy(true);
    try {
      await setMemberBranches(providerId, editing.membershipId, editBranches);
      toast(
        "حُفظت الفروع",
        editBranches.length === 0 ? `${editing.name} · كل الفروع` : `${editing.name} · ${editBranches.length} فرع`,
        "success",
      );
      reload();
    } catch {
      toast("لم تُحفظ الفروع", "تعذّر حفظ فروع العضو. راجع صلاحيتك على إدارة الفريق.", "warning");
    } finally {
      setBranchesBusy(false);
    }
  };

  const openEdit = (member: Member) => {
    setEditPhone(member.phone ?? "");
    setEditPhoneError(null);
    setEditRefusal(null);
    setEditPost(member.post);
    setEditGrants(member.capabilities.filter((one): one is Capability => CAPABILITIES.some((cap) => cap.key === one)));
    setEditBranches(member.branchIds);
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

    if (password !== "" && password.length < 8) {
      toast("كلمة المرور قصيرة", "كلمة المرور المؤقتة ٨ أحرف على الأقل.", "warning");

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
    setBusy("save");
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
      setBusy(null);
    }
  };

  const saveEdit = async () => {
    if (providerId === null || editing === null) return;

    setBusy("saveEdit");
    try {
      const chosen = POSTS.find((one) => one.key === editPost) ?? POSTS[0];
      const typed = editPhone.trim();
      const number = typed === "" ? { value: "" } : normalisePhone(typed);

      if ("error" in number) {
        setEditPhoneError(number.error);
        return;
      }

      const moved = number.value !== "" && number.value !== (editing.phone ?? "");

      setEditPhoneError(null);
      setEditRefusal(null);

      // The branch choice is part of this form, so this button saves it. It used to be a
      // second button in the same dialog, and a manager who ticked «كل الفروع» and pressed
      // «حفظ الإعدادات» was told the settings were saved while the reach had not moved.
      const branchesMoved =
        editBranches.length !== editing.branchIds.length ||
        editBranches.some((id) => !editing.branchIds.includes(id));

      await updateMember(providerId, editing.membershipId, {
        role: chosen.role,
        post: chosen.key,
        capabilities: editGrants,
        ...(moved ? { phone: number.value } : {}),
      });

      if (branchesMoved) {
        await setMemberBranches(providerId, editing.membershipId, editBranches);
      }
      const reach = editBranches.length === 0 ? "كل الفروع" : `${editBranches.length} فرع`;

      toast(
        moved ? "حُفظت الإعدادات، وتغيّر رقم الدخول" : "حُفظت الإعدادات",
        moved
          ? `${editing.name} · ${reach} · يسجّل الدخول بالرقم الجديد من الآن`
          : `${editing.name} · ${chosen.label} · ${reach}`,
        "success",
      );
      setEditing(null);
      reload();
    } catch (error) {
      // A number another account holds is a 409 with a sentence, not a field error: the
      // manager has to decide whether the number is wrong or the person already has an
      // account, so it is shown where he can read it and act on it.
      const said = refusalMessage(error);
      if (said !== null) {
        setEditRefusal(said);
        return;
      }
      toast("لم تُحفظ", "تعذّر الحفظ. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const resetPassword = async (member: Member) => {
    if (providerId === null) return;

    setResetBusy(true);
    try {
      const answer = await resetMemberPassword(providerId, member.membershipId);
      const password = answer.temporary_password;

      if (typeof password !== "string" || password === "") {
        toast("لم تتغيّر كلمة المرور", "لم تُنشأ كلمة مرور مؤقتة. حاول تاني.", "warning");

        return;
      }

      setCopied(false);
      setResetResult({ name: member.name, password });
      toast("أُعيد تعيين كلمة المرور", `${member.name} سيغيّرها عند أول دخول.`, "success");
    } catch (error) {
      toast("لم تتغيّر كلمة المرور", refusalMessage(error) ?? "تعذّرت إعادة التعيين.", "warning");
    } finally {
      setResetBusy(false);
    }
  };

  const remove = async (member: Member) => {
    if (providerId === null) return;

    setBusy("remove");
    try {
      await removeMember(providerId, member.membershipId);
      toast("خرج من الفريق", `${member.name} — شغله باقي باسمه، ومكالماته رجعت للقائمة.`, "success");
      setEditing(null);
      setRemoveArmed(null);
      reload();
    } catch {
      toast("لم يتغيّر", "تعذّرت الإزالة. لا يمكن ترك المركز بلا مدير.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const toggleStatus = async (member: Member) => {
    if (providerId === null) return;

    setBusy("toggleStatus");
    try {
      await setMemberStatus(providerId, member.membershipId, member.status === "active" ? "suspend" : "activate");
      toast(member.status === "active" ? "أُوقف العضو" : "أُعيد تفعيل العضو", member.name, "success");
      reload();
    } catch {
      toast("لم يتغيّر", "تعذّر التغيير. لا يمكن ترك المركز بلا مدير.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      {/* Who works here, what they do, how to reach them: one ruled list, the same
          shape as every other list in the console. The panel behind a row holds the
          member's settings, permissions and the switch that stops them. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">فريق المركز</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل" : counted(members.length, MEMBER_COUNT)}
          </span>
        </div>
        <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
          <UserPlus size={14} />
          أضف عضوًا
        </button>
      </header>

      {state === "error" ? (
        <p className="mt-3 text-[12px] font-semibold text-[var(--alert)]">
          {forbidden ? "قائمة الفريق تُعرض لمدير المركز فقط." : "تعذّر تحميل الفريق."}
        </p>
      ) : null}

      <div className="mt-3 mb-3 flex flex-wrap items-center gap-2">
        <SearchInput value={query} onChange={setQuery} placeholder="ابحث بالاسم أو البريد…" className="w-full sm:w-[240px]" />
        <select
          aria-label="تصفية بالوظيفة"
          value={roleFilter}
          onChange={(event) => setRoleFilter(event.target.value)}
          className="rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2 py-1.5 text-[12px] text-[var(--muted-strong)]"
        >
          <option value="all">كل الوظائف</option>
          {postsPresent.map((key) => (
            <option key={key} value={key}>
              {(POST_WORDS as PostLabelMap)[key]}
            </option>
          ))}
        </select>
        <span className="ms-auto" />
        {/* What a job may open is a rule about the centre, not a second way to add
            someone: it stays ink and sits at the end of the row. */}
        <button
          type="button"
          onClick={() => void openRoles()}
          className="text-[12px] font-semibold text-[var(--ink)] underline-offset-4 hover:underline"
        >
          صلاحيات الوظائف
        </button>
      </div>

      {state === "loading" ? (
        <p className="border-b border-[var(--line-soft)] py-8 text-[14px] text-[var(--muted)]">جارٍ التحميل…</p>
      ) : shown.length === 0 ? (
        <p className="border-b border-[var(--line-soft)] py-8 text-[14px] text-[var(--muted)]">لا أعضاء بهذا البحث.</p>
      ) : (
        <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
          {shown.map((member) => (
            <li key={member.membershipId}>
              {/* Two controls in one card, and neither inside the other: the row opens
                  the member's panel and the face opens the picture. A button inside a
                  button is not a card with two controls - the browser splits the markup
                  and the face ends up drawn over the row that opened behind it. The row's
                  own control is stretched over the card, and the face sits above it. */}
              <div className="relative flex h-full w-full items-start gap-3 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-3 py-3 transition-colors hover:border-[var(--ink)] focus-within:border-[var(--ink)]">
                <button
                  type="button"
                  onClick={() => openEdit(member)}
                  className="absolute inset-0 rounded-[6px] focus-visible:outline-none"
                  aria-label={`بيانات ${member.name}`}
                />
                <span className="relative z-[1]">
                  {member.photoUrl === null ? (
                    <InitialsAvatar name={member.name} photoUrl={null} size={40} />
                  ) : (
                    <PhotoView name={member.name} photoUrl={member.photoUrl} size={40}>
                      <InitialsAvatar name={member.name} photoUrl={member.photoUrl} size={40} />
                    </PhotoView>
                  )}
                </span>
                <span className="pointer-events-none min-w-0 flex-1">
                  <span className="flex items-baseline gap-2">
                    <span className="min-w-0 truncate text-[14px] font-semibold text-[var(--ink)]">{member.name}</span>
                    {/* The row says which not-active it is: a member the centre hired and
                        has not activated yet is not a suspended one, and the manager acts
                        differently on each. */}
                    {member.status === "active" ? null : (
                      <span className="shrink-0 text-[12px] font-semibold text-[var(--alert)]">
                        {member.status === "invited" ? "بانتظار التفعيل" : member.status === "revoked" ? "ملغي" : "موقوف"}
                      </span>
                    )}
                  </span>
                  <span className="mt-0.5 block truncate text-[12px] text-[var(--muted-strong)]">{postLabel(member)}</span>
                  <span className="mt-1 block truncate text-[12px] text-[var(--muted)]">
                    <span dir="ltr">{member.phone ?? "—"}</span>
                  </span>
                  <span className="block truncate text-[12px] text-[var(--muted)]">
                    <span dir="ltr">{member.email}</span>
                  </span>
                  {/* Where the person works is part of the row: a manager reading the team
                      should not have to open each member to learn who covers which branch. */}
                  <span className="mt-1 block truncate text-[12px] text-[var(--muted-strong)]">
                    {member.branchIds.length === 0
                      ? "كل الفروع"
                      : branches
                          .filter((one) => member.branchIds.includes(one.id))
                          .map((one) => one.name)
                          .join(" · ")}
                  </span>
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}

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
          <p className="py-6 text-center text-[12px] text-[var(--muted)]">{rolesError ?? "جارٍ التحميل…"}</p>
        ) : (
          <div className="grid gap-3">
            {rolesError === null ? null : (
              <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] text-[var(--alert)]">{rolesError}</p>
            )}
            {Object.entries(roleDefaults).map(([post, caps]) => (
              <div key={post} className="input">
                <div className="mb-2 flex items-center justify-between gap-2">
                  <p className="text-[12px] font-bold text-[var(--ink-soft)]">{(POST_WORDS as PostLabelMap)[post] ?? ROLE_LABEL[post as keyof typeof ROLE_LABEL] ?? "وظيفة أخرى"}</p>
                  <button
                    type="button"
                    disabled={rolesBusy}
                    onClick={() => void saveRole(post)}
                    className="rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[12px] font-semibold text-white disabled:opacity-50"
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
                            ? "rounded-[6px] border border-[var(--ink)] bg-[var(--ink)] px-3 py-1.5 text-[12px] font-semibold text-white"
                            : "rounded-[6px] border border-[var(--line-strong)] bg-[var(--surface)] px-3 py-1.5 text-[12px] font-normal text-[var(--muted)] hover:border-[var(--ink)]"
                        }
                      >
                        {cap.label}
                      </button>
                    );
                  })}
                </div>
                {post === "supervisor" ? (
                  <p className="mt-1.5 text-[12px] text-[var(--muted)]">مدير المركز يملك كل الصلاحيات بحكم دوره.</p>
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
            <button type="button" disabled={busy === "save"} onClick={() => void save()} className="btn btn-primary btn-sm">
              {busy === "save" ? "جارٍ الإضافة…" : "أضف العضو"}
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
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.name}</p>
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
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.email}</p>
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
                <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">اكتبه كما تكتبه عادةً، مثل 01012345678.</p>
              ) : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.phone}</p>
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
                placeholder="8 أحرف على الأقل"
                className="input"
                aria-invalid={fieldErrors.password !== undefined}
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
              {fieldErrors.password === undefined ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.password}</p>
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
                      ? "rounded-[6px] border border-[var(--ink)] bg-[var(--ink)] px-3 py-1.5 text-[12px] font-semibold text-white"
                      : "rounded-[6px] border border-[var(--line-strong)] bg-[var(--surface)] px-3 py-1.5 text-[12px] font-normal text-[var(--muted)] hover:border-[var(--ink)]"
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
        onClose={() => { setEditing(null); setRemoveArmed(null); }}
        title={`إعدادات ${editing?.name ?? ""}`}
        subtitle={
          isOwner
            ? "الوظيفة والصلاحيات. أنت مدير المركز، فتمنح أي صلاحية فيه."
            : "الوظيفة والصلاحيات. لا تُمنح صلاحية أوسع من صلاحياتك أنت."
        }
        footer={
          <>
            <div className="me-auto flex flex-wrap items-center gap-2">
              {editing === null ? null : (
                <>
                  <button
                    type="button"
                    disabled={busy === "resetPassword" || resetBusy}
                    onClick={() => void resetPassword(editing)}
                    className="btn btn-soft btn-sm"
                  >
                    <KeyRound size={12} />
                    {resetBusy ? "جارٍ التعيين…" : "إعادة تعيين كلمة المرور"}
                  </button>
                  <button
                    type="button"
                    disabled={busy === "toggleStatus"}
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
                  <button
                    type="button"
                    disabled={busy === "saveEdit" || editing.status === "revoked"}
                    onClick={() => {
                      if (removeArmed !== editing.membershipId) {
                        setRemoveArmed(editing.membershipId);
                        return;
                      }
                      void remove(editing);
                    }}
                    className={removeArmed === editing.membershipId ? "btn btn-danger btn-sm" : "btn btn-soft btn-sm"}
                  >
                    <UserMinus size={12} />
                    {removeArmed === editing.membershipId ? "تأكيد الإزالة من الفريق" : "إزالة من الفريق"}
                  </button>
                </>
              )}
            </div>
            <button type="button" onClick={() => setEditing(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy === "saveEdit"} onClick={() => void saveEdit()} className="btn btn-primary btn-sm">
              {busy === "saveEdit" ? "جارٍ الحفظ…" : "احفظ"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          {removeArmed !== null && removeArmed === editing?.membershipId ? (
            <p className="text-[12px] leading-6 text-[var(--muted)]">
              الإزالة تغلق عليه المركز: لن يراه ولن يدخله، وتُسحب صلاحياته، وتعود المكالمات التي بيده إلى القائمة. ويبقى عملُه السابق باسمه.
            </p>
          ) : null}
          <div className="border-b border-[var(--line-soft)] pb-2">
            <p className="truncate text-[14px] font-semibold text-[var(--ink)]">{editing?.name}</p>
            <p className="truncate text-[12px] text-[var(--muted)]" dir="ltr">
              {editing?.email}
            </p>
          </div>
          <div className="border-b border-[var(--line-soft)] pb-3">
            <p className="mb-1 text-[12px] font-semibold text-[var(--ink)]">الفروع التي يعمل عليها</p>
            <p className="mb-2 text-[12px] leading-5 text-[var(--muted)]">
              الاستقبال والكول سنتر يعملان على الفروع المختارة فقط — الحجز والحضور والتحصيل كلها تُقاس على
              الفرع. بلا اختيار يعني كل فروع المركز، بما فيها ما يُفتح بعد اليوم.
            </p>
            <label className="mb-1 flex items-center gap-2 text-[13px] text-[var(--ink)]">
              <input
                type="checkbox"
                checked={editBranches.length === 0}
                onChange={(event) => setEditBranches(event.target.checked ? [] : branches.map((one) => one.id))}
              />
              كل الفروع
            </label>
            {editBranches.length === 0
              ? null
              : branches.map((one) => (
                  <label key={one.id} className="mb-1 flex items-center gap-2 text-[13px] text-[var(--ink)]">
                    <input
                      type="checkbox"
                      checked={editBranches.includes(one.id)}
                      onChange={(event) =>
                        setEditBranches((current) =>
                          event.target.checked ? [...current, one.id] : current.filter((id) => id !== one.id),
                        )
                      }
                    />
                    {one.name}
                  </label>
                ))}
            <button
              type="button"
              disabled={branchesBusy}
              onClick={() => void saveBranches()}
              className="btn btn-soft btn-sm mt-2"
            >
              {branchesBusy ? "جارٍ الحفظ…" : "احفظ الفروع"}
            </button>
          </div>
          <div>
            <label className="label" htmlFor="edit-phone">
              الموبايل
            </label>
            <input
              id="edit-phone"
              className="input"
              dir="ltr"
              inputMode="tel"
              value={editPhone}
              onBlur={() => {
                const typed = editPhone.trim();

                if (typed === "") return;

                const number = normalisePhone(typed);

                // The manager types 01009988776; the account is kept as +201009988776.
                // The field shows what will actually be saved, so the two never disagree.
                if ("value" in number && number.value !== "") setEditPhone(number.value);
              }}
              onChange={(event) => {
                setEditPhone(event.target.value);
                setEditPhoneError(null);
                setEditRefusal(null);
              }}
              placeholder="+201234567890"
            />
            {editPhoneError === null ? null : (
              <p className="mt-1 text-[12px] font-semibold text-[var(--alert)]">{editPhoneError}</p>
            )}
            <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">
              يسجّل الدخول بهذا الرقم من الآن، والرقم القديم يتوقف فورًا.
            </p>
            {editRefusal === null ? null : (
              <p className="mt-2 border-s-2 border-[var(--alert)] ps-2 text-[12px] leading-5 font-semibold text-[var(--alert)]">
                {editRefusal}
              </p>
            )}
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
                      ? "rounded-[6px] border border-[var(--ink)] bg-[var(--ink)] px-3 py-1.5 text-[12px] font-semibold text-white"
                      : "rounded-[6px] border border-[var(--line-strong)] bg-[var(--surface)] px-3 py-1.5 text-[12px] font-normal text-[var(--muted)] hover:border-[var(--ink)]"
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
          <p className="text-[14px] text-[var(--muted)]">
            كلمة المرور المؤقتة لـ <span className="font-bold text-[var(--ink)]">{resetResult?.name}</span>:
          </p>
          <p dir="ltr" className="input">
            {resetResult?.password}
          </p>
          <p className="rounded-xl bg-[var(--amber-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--amber)]">
            لا تحفظها في رسالة أو ملف. الحساب يطلب كلمة جديدة عند أول تسجيل دخول.
          </p>
        </div>
      </Modal>
    </div>
  );
}
