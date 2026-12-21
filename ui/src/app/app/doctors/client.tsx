"use client";

import { CalendarDays, Stethoscope } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { Avatar, EmptyState, ListToolbar, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue } from "@/lib/centre";
import { money } from "@/lib/format";

/**
 * The doctors who work here.
 *
 * The list is the centre's own catalogue: the doctors the API names for this provider,
 * with how many services each one offers and at what price. The catalogue answers a
 * doctor's name and id only - it carries no speciality, licence or picture - so this
 * screen shows none of them rather than a placeholder that looks like data.
 */
export default function DoctorsPage() {
  const { providerId } = useSession();
  const { data, state, forbidden } = useCatalogue(providerId);
  const [query, setQuery] = useState("");

  const needle = query.trim();
  const rows = data.doctors.map((doctor) => {
    const offerings = data.offerings.filter((offering) => offering.doctorId === doctor.id);
    const prices = offerings.map((offering) => offering.priceMinor);
    const services = new Set(offerings.map((offering) => offering.serviceId));
    const branches = new Set(offerings.map((offering) => offering.branchId).filter((id): id is string => id !== null));

    return {
      ...doctor,
      services: services.size,
      branches: branches.size,
      from: prices.length === 0 ? null : Math.min(...prices),
      currency: offerings[0]?.currency ?? "EGP",
    };
  });
  const shown = needle === "" ? rows : rows.filter((row) => row.name.includes(needle));

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الأطباء"
        title="أطباء المركز"
        subtitle="من يعمل هنا، وكم خدمة يقدّمها، وأقل سعر يبدأ منه."
      />

      <div className="mb-4 panel flex flex-wrap items-center gap-3 p-4">
        <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
          <Stethoscope size={19} />
        </span>
        <div>
          <p className="text-[23px] font-bold leading-none text-[#0b2321]">{rows.length}</p>
          <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">طبيب في المركز</p>
        </div>
        {state === "error" ? (
          <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">
            {forbidden ? "قائمة الأطباء تُعرض لمن يعمل في المركز." : "تعذّر تحميل الأطباء"}
          </span>
        ) : null}
      </div>

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم الطبيب…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            القائمة
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${shown.length} معروض`}
            </span>
          </h2>
        </ListToolbar>

        {shown.length === 0 && state === "ready" ? (
          <EmptyState
            icon={<Stethoscope size={20} />}
            title="لا أطباء في القائمة"
            body="لم يرجع الكتالوج أي طبيب لهذا المركز. إضافة الأطباء من تطبيق المركز."
          />
        ) : (
          <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
            {shown.map((doctor) => (
              <div key={doctor.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="flex items-start gap-3">
                  <Avatar name={doctor.name} color="#0e5e57" size={42} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{doctor.name}</p>
                    <p className="mt-0.5 text-[11.5px] text-[#77837d]">
                      {doctor.services === 0 ? "لا خدمة مسجّلة" : `${doctor.services} خدمة`}
                      {doctor.branches > 0 ? ` · ${doctor.branches} فرع` : ""}
                    </p>
                  </div>
                  {doctor.from === null ? null : (
                    <ToneBadge tone="green">من {money(doctor.from, doctor.currency)}</ToneBadge>
                  )}
                </div>
                <div className="mt-3 flex items-center justify-between border-t border-[#eef2ee] pt-2.5">
                  <span className="truncate text-[11px] text-[#8b9690]">
                    {doctor.specialty ?? "بلا تخصص مسجّل"}
                    {doctor.license === null ? "" : ` · ترخيص ${doctor.license}`}
                  </span>
                  <Link
                    href={`/app/schedule?doctor=${doctor.id}`}
                    className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[#0e5e57] hover:bg-[#f0f5f1]"
                  >
                    <CalendarDays size={13} />
                    أسبوعه
                  </Link>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
