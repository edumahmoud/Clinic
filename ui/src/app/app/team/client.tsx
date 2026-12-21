"use client";

import {
  Check,
  ChevronDown,
  LockKeyhole,
  Mail,
  Phone,
  Plus,
  ShieldCheck,
  UserCheck,
  UserX,
  Users,
} from "lucide-react";
import { useState } from "react";
import { Avatar, Modal, PageHeader, ReadOnlyBanner, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { branches, team } from "@/lib/data";
import { CAPABILITY_LABEL, ROLE_LABEL, canManageStaff } from "@/lib/permissions";
import type { Capability } from "@/lib/types";

const FILTERS = [
  { id: "all", label: "الكل" },
  { id: "provider_supervisor", label: "مدير المركز" },
  { id: "doctor", label: "أطباء" },
  { id: "booking_employee", label: "استقبال" },
  { id: "accountant", label: "محاسب" },
];

const ROLE_TONE: Record<string, "green" | "sky" | "coral" | "violet" | "gray"> = {
  provider_supervisor: "green",
  doctor: "coral",
  booking_employee: "sky",
  accountant: "violet",
};

export default function TeamPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState("all");
  const [addOpen, setAddOpen] = useState(false);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [role, setRole] = useState("doctor");
  const [caps, setCaps] = useState<Capability[]>(["clinical"]);

  if (!profile) return null;

  const canEdit = canManageStaff(profile);
  const readOnly = !canEdit;

  const filtered = filter === "all" ? team : team.filter((member) => member.role === filter);

  const toggleCap = (cap: Capability) => {
    setCaps((current) => (current.includes(cap) ? current.filter((item) => item !== cap) : [...current, cap]));
  };

  const invite = () => {
    if (!name.trim() || !email.trim()) {
      toast("بيانات ناقصة", "أدخل الاسم والبريد.", "warning");
      return;
    }
    toast("تمت دعوة العضو", `${name} · ${ROLE_LABEL[role as keyof typeof ROLE_LABEL]} · ${caps.length} صلاحية`);
    setAddOpen(false);
    setName("");
    setEmail("");
    setCaps(["clinical"]);
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="فريق العمل"
        title="الأعضاء والصلاحيات"
        subtitle="عضوية واحدة، وعدة أدوار — كل منح يحمل نطاق فرع، وينتهي بانتهاء العضوية."
        actions={
          <button type="button" onClick={() => setAddOpen(true)} className="btn btn-primary" disabled={!canEdit}>
            <Plus size={16} /> عضو جديد
          </button>
        }
      />

      {readOnly ? <ReadOnlyBanner text="وصول قراءة فقط — إدارة الأعضاء والصلاحيات تحتاج صلاحية staff." /> : null}

      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
            <Users size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">{team.length}</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">عضو في المركز</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
            <UserCheck size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">{team.filter((member) => member.status === "active").length}</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">عضوية نشطة</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#fcece8] text-[#dd6a56]">
            <ShieldCheck size={19} />
          </span>
          <div>
            <p className="text-[23px] font-bold leading-none text-[#0b2321]">1</p>
            <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مدير مركز محمي</p>
          </div>
        </div>
      </div>

      <div className="mb-4 flex flex-wrap gap-2">
        {FILTERS.map((item) => (
          <button
            key={item.id}
            type="button"
            onClick={() => setFilter(item.id)}
            className={`rounded-full px-4 py-2 text-[12.5px] font-semibold transition ${
              filter === item.id ? "bg-[#0e5e57] text-white" : "border border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
            }`}
          >
            {item.label}
            <span className="ms-1.5 text-[10.5px] opacity-70">
              {item.id === "all" ? team.length : team.filter((member) => member.role === item.id).length}
            </span>
          </button>
        ))}
      </div>

      <div className="panel overflow-hidden">
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>العضو</th>
                <th>الدور</th>
                <th>الصلاحيات</th>
                <th>النطاق</th>
                <th>الحالة</th>
                <th>آخر حضور</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {filtered.map((member) => {
                const branch = branches.find((item) => item.id === member.branchId);
                return (
                  <tr key={member.id}>
                    <td>
                      <div className="flex items-center gap-2.5">
                        <Avatar
                          name={member.name}
                          color={member.role === "doctor" ? "#dd6a56" : member.role === "accountant" ? "#6656c9" : member.role === "booking_employee" ? "#3a7fc1" : "#0e5e57"}
                          size={34}
                        />
                        <div>
                          <p className="text-[12.5px] font-bold text-[#26332e]">{member.name}</p>
                          <p className="mt-0.5 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                            <Mail size={10} /> {member.email}
                          </p>
                        </div>
                      </div>
                    </td>
                    <td>
                      <ToneBadge tone={ROLE_TONE[member.role]}>{ROLE_LABEL[member.role]}</ToneBadge>
                    </td>
                    <td>
                      <div className="flex max-w-[300px] flex-wrap gap-1">
                        {member.capabilities.length === 0 ? (
                          <span className="text-[10.5px] text-[#9aa59f]">لا صلاحيات إضافية</span>
                        ) : (
                          member.capabilities.map((cap) => (
                            <span key={cap} className="chip chip-gray">
                              {CAPABILITY_LABEL[cap]}
                            </span>
                          ))
                        )}
                      </div>
                    </td>
                    <td className="text-[11.5px] text-[#66736d]">{branch?.short ?? "كل الفروع"}</td>
                    <td>
                      <span className={`badge ${member.status === "active" ? "badge-green" : "badge-gray"}`}>
                        {member.status === "active" ? "نشط" : "معلّق"}
                      </span>
                    </td>
                    <td className="text-[11px] text-[#8b9690]">{member.lastSeen}</td>
                    <td>
                      {canEdit ? (
                        <button
                          type="button"
                          onClick={() => toast("تعديل العضو", `${member.name} — الأدوار والصلاحيات.`, "info")}
                          className="btn btn-ghost btn-sm"
                        >
                          تعديل
                        </button>
                      ) : (
                        <span className="text-[10.5px] text-[#9aa59f]">قراءة</span>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-2">
        <section className="panel p-5">
          <h2 className="text-[15px] font-bold text-[#0b2321]">قواعد لا تُخترق</h2>
          <div className="mt-3 space-y-2.5 text-[11.5px] leading-5 text-[#66736d]">
            <p>• لا أحد يمنح نفسه دورًا أو صلاحية — حتى المشرف.</p>
            <p>• آخر مشرف في المركز لا يُعلّق ولا يُسحب منه الدور.</p>
            <p>• صلاحية على فرع لا تنفذ على فرع آخر، والرابط لا يعلّي الطلب.</p>
            <p>• المحاسب دور قراءة: لا يرى أزرار التحصيل ولا تغيير الحالة.</p>
          </div>
        </section>

        <section className="panel p-5">
          <h2 className="text-[15px] font-bold text-[#0b2321]">تغطية الصلاحيات</h2>
          <div className="mt-3 grid grid-cols-2 gap-2">
            {(["finance", "collection", "clinical", "staff", "reports", "operations"] as Capability[]).map((cap) => {
              const count = team.filter((member) => member.capabilities.includes(cap)).length;
              return (
                <div key={cap} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2">
                  <span className="text-[11.5px] font-semibold text-[#4c5b55]">{CAPABILITY_LABEL[cap]}</span>
                  <span className="text-[11px] font-bold text-[#0e5e57]">{count}</span>
                </div>
              );
            })}
          </div>
        </section>
      </div>

      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title="دعوة عضو جديد"
        subtitle="سيربط العضو بالمركز، وتُحدّد أدواره وصلاحياته لاحقًا."
        footer={
          <>
            <button type="button" onClick={() => setAddOpen(false)} className="btn btn-ghost">
              إلغاء
            </button>
            <button type="button" onClick={invite} className="btn btn-primary">
              إرسال الدعوة
            </button>
          </>
        }
      >
        <div className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="label">الاسم</label>
              <input value={name} onChange={(event) => setName(event.target.value)} className="input" placeholder="اسم العضو" />
            </div>
            <div>
              <label className="label">البريد</label>
              <input value={email} onChange={(event) => setEmail(event.target.value)} className="input" placeholder="name@clinic.eg" />
            </div>
          </div>
          <div>
            <label className="label">الدور</label>
            <select value={role} onChange={(event) => setRole(event.target.value)} className="select">
              <option value="provider_supervisor">مدير مركز</option>
              <option value="doctor">طبيب</option>
              <option value="booking_employee">موظف استقبال</option>
              <option value="accountant">محاسب</option>
            </select>
          </div>
          <div>
            <p className="mb-2 text-[12px] font-bold text-[#26332e]">الصلاحيات الإضافية</p>
            <div className="grid grid-cols-2 gap-2">
              {(["finance", "collection", "clinical", "staff", "reports", "operations"] as Capability[]).map((cap) => {
                const active = caps.includes(cap);
                return (
                  <button
                    key={cap}
                    type="button"
                    onClick={() => toggleCap(cap)}
                    className={`flex items-center gap-2 rounded-xl border px-3 py-2 text-[11.5px] font-semibold transition ${
                      active ? "border-[#0e5e57] bg-[#eef7f3] text-[#0b5b52]" : "border-[#e6ebe6] text-[#66736d]"
                    }`}
                  >
                    <span className={`grid size-4 place-items-center rounded border ${active ? "border-[#0e5e57] bg-[#0e5e57]" : "border-[#d5ddd7]"}`}>
                      {active ? <Check size={10} strokeWidth={3} className="text-white" /> : null}
                    </span>
                    {CAPABILITY_LABEL[cap]}
                  </button>
                );
              })}
            </div>
          </div>
          <div className="flex items-start gap-2 rounded-xl border border-[#e6ebe6] bg-[#fafbf9] p-3 text-[11px] leading-5 text-[#77837d]">
            <LockKeyhole size={14} className="mt-0.5 shrink-0 text-[#c98a24]" />
            العضو سيستلم كلمة مرور مؤقتة، ويُحبس على شاشة تغييرها حتى يختار كلمة خاصة به.
          </div>
        </div>
      </Modal>
    </div>
  );
}
