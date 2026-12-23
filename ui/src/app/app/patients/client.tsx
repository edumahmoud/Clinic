"use client";

import { ChevronLeft, Download, Phone, Users } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { Avatar, ListToolbar, PageHeader, SearchInput } from "@/components/ui";
import { useSession } from "@/components/session";
import { useProviderPatients } from "@/lib/visits";

/**
 * The centre's patients.
 *
 * The API answers who they are and how many visits they have here, so that is what this
 * screen shows. A balance and a clinical record are not on that answer, and a screen that
 * guessed them would be inventing a number the desk would act on.
 */
export default function PatientsPage() {
  const { providerId } = useSession();
  const [query, setQuery] = useState("");
  const { patients, total, state } = useProviderPatients(providerId, query);

  const exportCsv = (): void => {
    const cell = (value: string): string => `"${value.replace(/"/g, '""')}"`;
    const lines = [
      ["الاسم", "الهاتف", "عدد الزيارات"].map(cell).join(","),
      ...patients.map((row) => [row.name, row.phone, String(row.visits)].map(cell).join(",")),
    ];
    const blob = new Blob([`\uFEFF${lines.join("\n")}`], { type: "text/csv;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `patients-${new Date().toISOString().slice(0, 10)}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المرضى"
        title="سجل المرضى"
        subtitle="من زار هذا المركز، وكم زيارة له فيه. افتح ملف المريض لترى زياراته وبياناته، والملف الطبي لمن يملك صلاحية clinical."
        actions={
          <button type="button" onClick={exportCsv} className="btn btn-ghost" disabled={patients.length === 0}>
            <Download size={16} /> تصدير
          </button>
        }
      />

      <div className="mb-4 panel flex items-center gap-3 p-4">
        <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
          <Users size={19} />
        </span>
        <div>
          <p className="text-[23px] font-bold leading-none text-[#0b2321]">{total}</p>
          <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">مريض في هذا المركز</p>
        </div>
        {state === "error" ? (
          <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">تعذّر تحميل القائمة</span>
        ) : null}
      </div>

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم أو رقم هاتف…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            القائمة
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${patients.length} معروض`}
            </span>
          </h2>
        </ListToolbar>

        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
          {patients.map((patient) => (
            <Link
              key={patient.id}
              href={`/app/patients/${patient.id}`}
              className="group rounded-2xl border border-[#e6ebe6] bg-white p-3.5 transition hover:border-[#bcd3c8] hover:shadow-[0_18px_32px_-26px_rgba(11,35,33,.55)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--brand)]"
            >
              <div className="flex items-start gap-3">
                <Avatar name={patient.name} color="var(--brand)" size={42} />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{patient.name}</p>
                  <p className="mt-0.5 text-[11px] text-[#8b9690]">{patient.visits} زيارة في هذا المركز</p>
                  {patient.phone !== "" ? (
                    <p className="mt-2 flex items-center gap-2 text-[10.5px] text-[#77837d]">
                      <Phone size={10} /> <span dir="ltr">{patient.phone}</span>
                    </p>
                  ) : null}
                </div>
              </div>
              <div className="mt-3 flex items-center justify-between border-t border-[#f1f4f1] pt-2">
                <span className="text-[10.5px] font-semibold text-[#8b9690]">ملف المريض</span>
                <span className="inline-flex items-center gap-1 text-[11px] font-bold text-[var(--brand)] transition group-hover:gap-2">
                  عرض <ChevronLeft size={13} />
                </span>
              </div>
            </Link>
          ))}
        </div>

        {patients.length === 0 && state !== "loading" ? (
          <p className="py-10 text-center text-[13px] text-[#8b9690]">
            {query.trim() === "" ? "لا مرضى في هذا المركز بعد." : "لا نتائج لهذا البحث."}
          </p>
        ) : null}
      </div>
    </div>
  );
}
