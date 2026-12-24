"use client";

import Link from "next/link";
import { useState } from "react";
import { useSession } from "@/components/session";
import { useProviderPatients } from "@/lib/visits";

/**
 * The centre's patients.
 *
 * The reference screen for the console's visual system: one flat plane, rules instead of
 * cards, a four-step type scale, 44px rows, tabular numbers, and colour only where it
 * carries state. The API answers who the patients are and how many visits each has here,
 * so that is what the screen shows; a balance or a diagnosis is not on that answer, and
 * a screen that guessed one would be inventing a number the desk would act on.
 */
export default function PatientsPage() {
  const { providerId } = useSession();
  const [query, setQuery] = useState("");
  const { patients, total, state } = useProviderPatients(providerId, query);

  const visits = patients.reduce((sum, row) => sum + row.visits, 0);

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
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[#e3e7e4] pb-3">
        <h1 className="text-[20px] font-semibold text-[#101815]">المرضى</h1>
        <div className="flex items-baseline gap-4">
          <p className="text-[12px] text-[#6b7772] tabular-nums">
            {state === "loading" ? "جارٍ التحميل" : `${total} مريض · ${visits} زيارة`}
          </p>
          <button
            type="button"
            onClick={exportCsv}
            disabled={patients.length === 0}
            className="rounded-[4px] border border-[#dfe4e1] px-2.5 py-1 text-[12px] font-semibold text-[#3a4642] hover:border-[#c8d0cc] hover:bg-[#f7f8f7] disabled:opacity-40"
          >
            تصدير
          </button>
        </div>
      </header>

      <div className="mt-4 flex flex-wrap items-center gap-2">
        <input
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder="اسم أو رقم هاتف"
          className="h-9 w-[260px] rounded-[4px] border border-[#dfe4e1] bg-white px-2.5 text-[13px] text-[#1c2521] placeholder:text-[#9aa49f] focus:border-[#c9452f] focus:outline-none"
        />
        {query === "" ? null : (
          <button
            type="button"
            onClick={() => setQuery("")}
            className="text-[12px] font-semibold text-[#6b7772] hover:text-[#c9452f]"
          >
            مسح
          </button>
        )}
        {state === "error" ? <p className="text-[12px] font-semibold text-[#a3432c]">تعذّر تحميل القائمة.</p> : null}
      </div>

      {state !== "loading" && patients.length === 0 ? (
        <p className="mt-3 border-b border-[#eef1ef] py-6 text-[13px] text-[#6b7772]">
          {query.trim() === "" ? "لا مرضى في هذا المركز بعد. يُسجَّل المريض من مكتب الاستقبال." : "لا نتائج لهذا البحث."}
        </p>
      ) : (
        <table className="mt-3 w-full border-collapse text-start">
          <thead>
            <tr className="border-b border-[#e3e7e4] text-[12px] font-normal text-[#6b7772]">
              <th className="h-9 pe-3 text-start font-normal">المريض</th>
              <th className="hidden h-9 w-[170px] pe-3 text-start font-normal sm:table-cell">الهاتف</th>
              <th className="h-9 w-[90px] pe-3 text-end font-normal">الزيارات</th>
              <th className="h-9 w-[64px]" />
            </tr>
          </thead>
          <tbody>
            {patients.map((patient) => (
              <tr key={patient.id} className="h-11 border-b border-[#eef1ef] hover:bg-[#fafbfa]">
                <td className="pe-3">
                  <Link href={`/app/patients/${patient.id}`} className="text-[13px] text-[#101815] hover:text-[#c9452f]">
                    {patient.name}
                  </Link>
                </td>
                <td className="hidden pe-3 sm:table-cell">
                  {patient.phone === "" ? (
                    <span className="text-[12px] text-[#9aa49f]">غير مسجل</span>
                  ) : (
                    <span dir="ltr" className="text-[12px] text-[#6b7772] tabular-nums">
                      {patient.phone}
                    </span>
                  )}
                </td>
                <td className="pe-3 text-end text-[13px] text-[#1c2521] tabular-nums">{patient.visits}</td>
                <td className="text-end">
                  <Link
                    href={`/app/patients/${patient.id}`}
                    className="text-[12px] font-semibold text-[#6b7772] hover:text-[#c9452f]"
                  >
                    الملف
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </div>
  );
}
