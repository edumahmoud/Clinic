"use client";

import Link from "next/link";
import { InitialsAvatar } from "@/components/initials-avatar";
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
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <h1 className="text-[20px] font-semibold text-[var(--ink)]">المرضى</h1>
        <div className="flex items-baseline gap-4">
          <p className="text-[12px] text-[var(--muted)] tabular-nums">
            {state === "loading" ? "جارٍ التحميل" : `${total} مريض · ${visits} زيارة`}
          </p>
          <button
            type="button"
            onClick={exportCsv}
            disabled={patients.length === 0}
            className="rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:border-[var(--line-soft)] hover:bg-[var(--wash)] disabled:opacity-40"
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
          className="h-9 w-[260px] rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2.5 text-[14px] text-[var(--ink-soft)] placeholder:text-[var(--muted-light)] focus:border-[var(--brand)] focus:outline-none"
        />
        {query === "" ? null : (
          <button
            type="button"
            onClick={() => setQuery("")}
            className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--brand)]"
          >
            مسح
          </button>
        )}
        {state === "error" ? <p className="text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل القائمة.</p> : null}
      </div>

      {state !== "loading" && patients.length === 0 ? (
        <p className="mt-3 border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">
          {query.trim() === "" ? "لا مرضى في هذا المركز بعد. يُسجَّل المريض من مكتب الاستقبال." : "لا نتائج لهذا البحث."}
        </p>
      ) : (
        <ul className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
          {patients.map((patient) => (
            <li key={patient.id}>
              <Link
                href={`/app/patients/${patient.id}`}
                className="flex h-full w-full items-start gap-3 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-3 py-3 text-start transition-colors hover:border-[var(--ink)] focus-visible:border-[var(--ink)] focus-visible:outline-none"
              >
                <InitialsAvatar name={patient.name} photoUrl={null} size={40} />
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[14px] font-semibold text-[var(--ink)]">{patient.name}</span>
                  <span className="mt-0.5 block truncate text-[12px] text-[var(--muted)]">
                    {patient.phone === "" ? "—" : <span dir="ltr">{patient.phone}</span>}
                  </span>
                  <span className="mt-1 block text-[12px] text-[var(--muted)]">
                    {patient.visits === 0 ? "لا زيارات بعد" : `${patient.visits} ${patient.visits === 1 ? "زيارة" : "زيارات"}`}
                  </span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
