"use client";

import { Mail, ShieldCheck, Stethoscope, Users } from "lucide-react";
import { useState } from "react";
import { Avatar, ListToolbar, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useTeam } from "@/lib/reports";

const ROLE_LABEL: Record<string, string> = {
  provider_supervisor: "مدير المركز",
  doctor: "طبيب",
  booking_employee: "استقبال",
  accountant: "محاسب",
};

/**
 * The centre's team.
 *
 * The API answers who is a member, their job, their roles and the capabilities they hold,
 * so this screen shows those and nothing else. Inviting somebody is a write this screen
 * does not do yet, and a button that only said "invited" would be worse than no button.
 */
export default function TeamPage() {
  const { providerId } = useSession();
  const [query, setQuery] = useState("");
  const { members, state, forbidden } = useTeam(providerId);

  const needle = query.trim();
  const shown = needle === "" ? members : members.filter((member) => `${member.name} ${member.email} ${member.jobTitle ?? ""}`.includes(needle));

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الفريق"
        title="فريق المركز"
        subtitle="من يعمل هنا، وبأي دور — والصلاحيات المعروضة هي ما منحه الخادم لهذا العضو."
      />

      <div className="mb-4 panel flex items-center gap-3 p-4">
        <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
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

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم أو بريد…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            الأعضاء
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${shown.length} معروض`}
            </span>
          </h2>
        </ListToolbar>

        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
          {shown.map((member) => (
            <div key={member.membershipId} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
              <div className="flex items-start gap-3">
                <Avatar name={member.name} color="#0e5e57" size={42} />
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-1.5">
                    <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{member.name}</p>
                    {member.status !== "active" ? <ToneBadge tone="amber">موقوف</ToneBadge> : null}
                  </div>
                  <p className="mt-0.5 flex items-center gap-1 text-[11px] text-[#8b9690]">
                    <Stethoscope size={10} /> {member.jobTitle ?? member.specialty ?? "—"}
                  </p>
                  <p className="mt-1 flex items-center gap-1 text-[10.5px] text-[#77837d]">
                    <Mail size={10} /> <span dir="ltr">{member.email}</span>
                  </p>
                </div>
              </div>
              <div className="mt-3 flex flex-wrap items-center gap-1.5 border-t border-[#eef2ee] pt-2.5">
                {member.roles.map((role) => (
                  <span key={role} className="rounded-md bg-[#eef6f2] px-1.5 py-0.5 text-[10px] font-bold text-[#0e5e57]">
                    {ROLE_LABEL[role] ?? role}
                  </span>
                ))}
                {member.capabilities.length > 0 ? (
                  <span className="flex items-center gap-1 text-[10px] font-semibold text-[#8b9690]">
                    <ShieldCheck size={10} /> {member.capabilities.length} صلاحية
                  </span>
                ) : null}
              </div>
            </div>
          ))}
        </div>

        {shown.length === 0 && state !== "loading" ? (
          <p className="py-10 text-center text-[13px] text-[#8b9690]">لا أعضاء مطابقون.</p>
        ) : null}
      </div>
    </div>
  );
}
