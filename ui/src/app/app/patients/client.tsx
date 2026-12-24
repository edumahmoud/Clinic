"use client";

import Link from "next/link";
import { InitialsAvatar } from "@/components/initials-avatar";
import { useState } from "react";
import { useSession } from "@/components/session";
import { useProviderPatients } from "@/lib/visits";
import { hasPatientDirectory } from "@/lib/permissions";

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
  const { providerId, profile } = useSession();
  const [query, setQuery] = useState("");
  // The API gives the whole directory to the supervisor, `operations` and `booking`, and
  // to nobody else. Reception's reach is one phone number, so the screen stops offering a
  // name search it cannot serve and does not ask for the list until a number is typed.
  const directory = profile !== null && hasPatientDirectory(profile);
  const { patients, total, state, refusal } = useProviderPatients(providerId, query, !directory);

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
            {!directory
              ? "بحث برقم الموبايل"
              : state === "loading"
                ? "جارٍ التحميل"
                : `${total} مريض · ${visits} زيارة`}
          </p>
          {directory ? (
            /* Export belongs to the directory. The desk never holds a list - its reach is
               one number, and a sheet of the whole centre is the list it was not given -
               so the control goes with the list rather than sitting there disabled. */
            <button
              type="button"
              onClick={exportCsv}
              disabled={patients.length === 0}
              className="rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:border-[var(--line-soft)] hover:bg-[var(--wash)] disabled:opacity-40"
            >
              تصدير
            </button>
          ) : null}
        </div>
      </header>

      <div className="mt-4 flex flex-wrap items-center gap-2">
        <input
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          inputMode={directory ? undefined : "tel"}
          placeholder={directory ? "اسم أو رقم هاتف" : "رقم الموبايل (٨ أرقام على الأقل)"}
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
        {state === "error" ? (
          <p className="text-[12px] font-semibold text-[var(--alert)]">
            {refusal === "403" && !directory
              ? "هذه ليست قائمتك: اكتب رقم الموبايل الذي معك، من ٨ أرقام، ليظهر صاحبه."
              : refusal === "403"
                ? "غير مسموح لك بفتح قائمة المرضى."
                : "تعذّر تحميل القائمة."}
          </p>
        ) : null}
      </div>

      {state === "ready" && patients.length === 0 ? (
        <p className="mt-3 border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">
          {!directory
            ? "لا مريض بهذا الرقم."
            : query.trim() === ""
              ? "لا مرضى في هذا المركز بعد. يُسجَّل المريض من مكتب الاستقبال."
              : "لا نتائج لهذا البحث."}
        </p>
      ) : (
        /* One surface with rules between the rows, like every other list in the
           console: a directory of people is a list, and a grid of bordered cards made
           eight names look like eight things to act on. */
        <ul className="mt-3 border-t border-[var(--line-soft)]">
          {patients.map((patient) => (
            <li key={patient.id}>
              <Link
                href={`/app/patients/${patient.id}`}
                className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] px-1 py-2 transition-colors hover:bg-[var(--wash)] focus-visible:outline-none"
              >
                <InitialsAvatar name={patient.name} photoUrl={patient.photoUrl} size={28} />
                <span className="min-w-0 flex-1 truncate text-[15px] font-semibold text-[var(--ink)]">{patient.name}</span>
                <span className="w-[150px] shrink-0 text-[12px] tabular-nums text-[var(--muted)]" dir="ltr">
                  {patient.phone === "" ? "—" : patient.phone}
                </span>
                <span className="w-[86px] shrink-0 text-end text-[12px] text-[var(--muted)]">
                  {patient.visits === 0 ? "لا زيارات بعد" : `${patient.visits} ${patient.visits === 1 ? "زيارة" : "زيارات"}`}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
