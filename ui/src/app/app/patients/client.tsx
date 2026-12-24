"use client";

import { ChevronLeft, Download, Phone, Users } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { Avatar, Figures, ListToolbar, PageHeader, SearchInput } from "@/components/ui";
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

      <Figures
        items={[
          { label: "مرضى المركز", value: total },
          { label: "زيارات مسجّلة", value: patients.reduce((sum, row) => sum + row.visits, 0) },
        ]}
      />
      {state === "error" ? (
        <p className="mb-3 text-[11.5px] font-semibold text-[#a03c28]">تعذّر تحميل القائمة.</p>
      ) : null}

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم أو رقم هاتف…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            القائمة
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${patients.length} معروض`}
            </span>
          </h2>
        </ListToolbar>

        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>المريض</th>
                <th className="hidden sm:table-cell">الهاتف</th>
                <th>الزيارات</th>
                <th aria-label="فتح الملف" />
              </tr>
            </thead>
            <tbody>
              {patients.map((patient) => (
                <tr key={patient.id}>
                  <td>
                    <Link href={`/app/patients/${patient.id}`} className="flex items-center gap-2.5">
                      <Avatar name={patient.name} size={28} />
                      <span className="truncate text-[12.5px] font-semibold text-[var(--ink)]">{patient.name}</span>
                    </Link>
                  </td>
                  <td className="hidden sm:table-cell">
                    {patient.phone === "" ? (
                      <span className="text-[11.5px] text-[var(--muted)]">غير مسجل</span>
                    ) : (
                      <span dir="ltr" className="text-[12px] text-[#3d4a45]">{patient.phone}</span>
                    )}
                  </td>
                  <td className="text-[12px] text-[#3d4a45]">{patient.visits}</td>
                  <td className="text-end">
                    {/* The row is already the link: this is the quiet affordance on the
                        end of it, not a second primary action per patient. */}
                    <Link
                      href={`/app/patients/${patient.id}`}
                      className="inline-flex items-center gap-1 text-[11.5px] font-medium text-[var(--muted)] transition hover:text-[var(--brand)] hover:underline"
                    >
                      الملف <ChevronLeft size={13} />
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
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
