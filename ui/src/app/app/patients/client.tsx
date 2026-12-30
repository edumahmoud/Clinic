"use client";

import Link from "next/link";
import { InitialsAvatar } from "@/components/initials-avatar";
import { useState } from "react";
import { Modal } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { createPatient } from "@/lib/centre";
import { normalisePhone } from "@/lib/phone";
import { useProviderPatients, type PatientSort, type PatientVisitFilter } from "@/lib/visits";
import { canAddPatient, hasPatientDirectory, isManager } from "@/lib/permissions";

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
  const { providerId, profile, branchId: sessionBranch } = useSession();
  const [query, setQuery] = useState("");
  // The API gives the whole directory to the supervisor, `operations` and `booking`, and
  // to nobody else. Reception's reach is one phone number, so the screen stops offering a
  // name search it cannot serve and does not ask for the list until a number is typed.
  const directory = profile !== null && hasPatientDirectory(profile);
  // The never-seen rows are the manager's, on the API's own rule. The screen keeps the
  // filter for that list: asking the question the API already answers differently for
  // everybody else would offer a control that changes nothing.
  const manager = profile !== null && isManager(profile);
  const [visitFilter, setVisitFilter] = useState<PatientVisitFilter>("all");
  const [sort, setSort] = useState<PatientSort>("name");
  const { patients, total, state, refusal, reload } = useProviderPatients(
    providerId,
    query,
    !directory,
    manager ? visitFilter : "all",
    sort,
    sessionBranch === "" ? null : sessionBranch,
  );
  const { toast } = useToast();
  const [adding, setAdding] = useState(false);
  const [newName, setNewName] = useState("");
  const [newPhone, setNewPhone] = useState("");
  const [addBusy, setAddBusy] = useState(false);
  const [addFailure, setAddFailure] = useState<string | null>(null);
  const [addNotice, setAddNotice] = useState<string | null>(null);
  const mayAdd = profile !== null && canAddPatient(profile);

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
                : visitFilter === "none"
                  ? `${total} بلا زيارة بعد`
                  : `${total} مريض · ${visits} زيارة`}
          </p>
          {mayAdd ? (
            <button
              type="button"
              onClick={() => {
                setAddFailure(null);
                setAddNotice(null);
                setAdding(true);
              }}
              className="btn btn-primary btn-sm"
            >
              مريض جديد
            </button>
          ) : null}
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
        {manager && directory ? (
          <div className="flex items-center gap-1 border-s border-[var(--line)] ps-2">
            {(
              [
                ["all", "الكل"],
                ["none", "بلا زيارة بعد"],
              ] as [PatientVisitFilter, string][]
            ).map(([value, label]) => (
              <button
                key={value}
                type="button"
                onClick={() => setVisitFilter(value)}
                aria-pressed={visitFilter === value}
                className={
                  visitFilter === value
                    ? "rounded-[4px] bg-[var(--wash)] px-2 py-1 text-[12px] font-semibold text-[var(--ink)]"
                    : "rounded-[4px] px-2 py-1 text-[12px] text-[var(--muted)] hover:text-[var(--ink)]"
                }
              >
                {label}
              </button>
            ))}
            <button
              type="button"
              onClick={() => setSort(sort === "name" ? "recent" : "name")}
              className="rounded-[4px] px-2 py-1 text-[12px] text-[var(--muted)] hover:text-[var(--ink)]"
            >
              {sort === "name" ? "الاسم" : "الأحدث زيارة"}
            </button>
          </div>
        ) : null}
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


      {adding ? (
        <Modal
          open
          onClose={() => setAdding(false)}
          title="مريض جديد"
          subtitle="ملف باسم ورقم. يظهر في القائمة فوراً، ويُعلَّم «بلا زيارة بعد» حتى تُحجز له أول زيارة."
        >
          <div className="space-y-3">
            <label className="block">
              <span className="text-[12px] text-[var(--muted)]">اسم المريض</span>
              <input
                value={newName}
                onChange={(event) => setNewName(event.target.value)}
                className="input mt-1 w-full"
                autoFocus
              />
            </label>
            <label className="block">
              <span className="text-[12px] text-[var(--muted)]">رقم الموبايل</span>
              <input
                value={newPhone}
                onChange={(event) => setNewPhone(event.target.value)}
                className="input mt-1 w-full"
                inputMode="tel"
                placeholder="01xxxxxxxxx"
              />
            </label>
            {addNotice === null ? null : (
              <p className="text-[12px] font-semibold text-[var(--alert)]">{addNotice}</p>
            )}
            {addFailure === null ? null : (
              <p className="text-[12px] font-semibold text-[var(--alert)]">{addFailure}</p>
            )}
            <p className="text-[12px] text-[var(--muted)]">
              الرقم هو ما يربط الملف بحسابه في التطبيق لاحقاً: لو سجّل بنفس الرقم، يفتح ملفه هذا
              بزياراته، لا ملف ثانٍ.
            </p>
          </div>
          <div className="mt-4 flex justify-end gap-2">
            <button type="button" onClick={() => setAdding(false)} className="btn btn-ghost btn-sm">
              إلغاء
            </button>
            <button
              type="button"
              disabled={addBusy}
              onClick={async () => {
                if (providerId === null) return;

                if (newName.trim().length < 2) {
                  setAddFailure("اكتب اسم المريض.");

                  return;
                }

                const number = newPhone.trim() === "" ? { value: "" } : normalisePhone(newPhone);

                if ("error" in number) {
                  setAddFailure(number.error);

                  return;
                }

                setAddBusy(true);
                setAddFailure(null);
                setAddNotice(null);
                try {
                  const answer = await createPatient(providerId, {
                    display_name: newName.trim(),
                    phone: number.value === "" ? null : number.value,
                  });

                  if (answer.requires_link === true) {
                    setAddNotice(
                      "هذا الرقم مسجّل لشخص معروف على المنصة، لكنه ليس من مرضى هذا المركز. تأكيد هويته وربطه خطوة منفصلة من ملف المريض.",
                    );

                    return;
                  }

                  const known = answer.existing === true;
                  const shown = answer.patient?.display_name ?? newName.trim();
                  toast(
                    known ? "الملف موجود بالفعل" : "أُنشئ ملف المريض",
                    known ? `${shown} · نفس الرقم يعطي نفس الملف` : `${shown} · يظهر في القائمة بأول زيارة`,
                    "success",
                  );
                  setAdding(false);
                  setNewName("");
                  setNewPhone("");
                  reload();
                } catch {
                  setAddFailure("تعذّر إنشاء الملف. تأكد أن لك صلاحية الحجز في هذا المركز.");
                } finally {
                  setAddBusy(false);
                }
              }}
              className="btn btn-primary btn-sm"
            >
              أنشئ الملف
            </button>
          </div>
        </Modal>
      ) : null}

      {state === "ready" && patients.length === 0 ? (
        <p className="mt-3 border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">
          {!directory
            ? "لا مريض بهذا الرقم."
            : query.trim() === ""
              ? "لا مرضى في هذا المركز بعد. يُسجَّل المريض من مكتب الاستقبال."
              : visitFilter === "none"
                ? "كل من في القائمة له زيارة واحدة على الأقل."
                : "لا نتائج لهذا البحث."}
        </p>
      ) : (
        /* One surface with rules between the rows, like every other list in the
           console: a directory of people is a list, and a grid of bordered cards made
           eight names look like eight things to act on. */
        <ul className="mt-3 border-t border-[var(--line-soft)]">
          {patients.map((patient) => {
            const row = (
              <>
                <InitialsAvatar name={patient.name} photoUrl={patient.photoUrl} size={28} />
                <span className="min-w-0 flex-1 truncate text-[15px] font-semibold text-[var(--ink)]">{patient.name}</span>
                <span className="w-[150px] shrink-0 text-[12px] tabular-nums text-[var(--muted)]" dir="ltr">
                  {patient.phone === "" ? "—" : patient.phone}
                </span>
                <span className="w-[110px] shrink-0 text-end text-[12px] text-[var(--muted)]">
                  {patient.registeredNoVisit ? (
                    <span className="rounded-[4px] border border-[var(--line-strong)] px-1.5 py-0.5 text-[11px] font-semibold text-[var(--muted-strong)]">
                      بلا زيارة بعد
                    </span>
                  ) : patient.visits === 0 ? (
                    "لا زيارات هنا"
                  ) : (
                    `${patient.visits} ${patient.visits === 1 ? "زيارة" : "زيارات"}`
                  )}
                </span>
              </>
            );

            // A registered person the reader may not open arrives as a name with no
            // address. The row is still drawn, because "no such patient" would be a lie
            // the desk then argues with; it simply leads nowhere.
            return (
              <li key={patient.id ?? `${patient.name}-${patient.phone}`}>
                {patient.id === null ? (
                  <div className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] px-1 py-2">
                    {row}
                  </div>
                ) : (
                  <Link
                    href={`/app/patients/${patient.id}`}
                    className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] px-1 py-2 transition-colors hover:bg-[var(--wash)] focus-visible:outline-none"
                  >
                    {row}
                  </Link>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
