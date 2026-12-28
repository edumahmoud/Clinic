"use client";

import { Clock3, Play, RefreshCw } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { PageHeader, StatusBadge } from "@/components/ui";
import { DataNotice } from "@/components/data-notice";
import { send } from "@/lib/centre";
import { dayLabel, time12 } from "@/lib/format";
import { todayInBranch } from "@/lib/days";
import { useDoctorDay, type DoctorRow } from "@/lib/visits";

/**
 * The patients in the clinic now.
 *
 * A doctor's second screen: the visits that have arrived and are waiting to begin, and
 * nothing else. The start action is here because this is where the person is - the day
 * list answers "what is my day", this one answers "who is outside my door".
 *
 * The rows are the doctor's own: they come from `GET /me/doctor/appointments`, which
 * filters on the doctor's own profile, and the start goes to the doctor's own route, so
 * the server decides from the visit itself that this is theirs.
 */
export default function Waiting() {
  const day = todayInBranch();
  const { rows, state, error, reload } = useDoctorDay(day, true);
  const router = useRouter();
  const [busy, setBusy] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);

  // A visit is waiting when the desk has checked the patient in and nobody has started
  // it yet. That is the one status this screen holds.
  const waiting = rows.filter((row) => row.status === "checked_in");

  const start = async (row: DoctorRow): Promise<void> => {
    setBusy(row.id);
    setFailure(null);

    try {
      await send(`me/doctor/appointments/${row.id}/confirm`, "POST", { action: "start" });
      reload();
      router.push(`/app/records?visit=${encodeURIComponent(row.id)}`);
    } catch (problem) {
      setFailure(problem instanceof Error ? problem.message : "تعذر بدء الزيارة");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="space-y-4">
      <PageHeader
        title="في الانتظار"
        subtitle={`${dayLabel(day)} · ${waiting.length} في الانتظار`}
        actions={
          <button type="button" className="btn btn-ghost" onClick={reload}>
            <RefreshCw size={15} /> تحديث
          </button>
        }
      />

      <DataNotice state={state} staleSince={null} onRetry={reload} what="في الانتظار" />

      {failure !== null ? (
        <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] text-[var(--alert)]" role="alert">
          {failure}
        </p>
      ) : null}

      {state === "error" ? (
        <p className="px-3 py-6 text-center text-[12px] text-[var(--muted)]">{error ?? "تعذر قراءة المنتظرين."}</p>
      ) : waiting.length === 0 ? (
        <p className="px-3 py-6 text-center text-[12px] text-[var(--muted)]">لا أحد في الانتظار الآن.</p>
      ) : (
        <div className="overflow-x-auto border-y border-[var(--line)]">
          <table className="w-full text-start text-[13px]">
            <thead>
              <tr className="border-b border-[var(--line)] text-[12px] text-[var(--muted)]">
                <th className="px-3 py-2 text-start font-semibold">الوقت</th>
                <th className="px-3 py-2 text-start font-semibold">المريض</th>
                <th className="px-3 py-2 text-start font-semibold">الخدمة</th>
                <th className="px-3 py-2 text-start font-semibold">الحالة</th>
                <th className="px-3 py-2 text-start font-semibold">الإجراء</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--line-soft)]">
              {waiting.map((row) => (
                <tr key={row.id} className="hover:bg-[var(--wash)]">
                  <td className="whitespace-nowrap px-3 py-2.5 tabular-nums text-[var(--ink)]">
                    <span className="inline-flex items-center gap-1">
                      <Clock3 size={13} className="text-[var(--muted)]" />
                      {time12(row.time)}
                    </span>
                  </td>
                  <td className="px-3 py-2.5 text-[var(--ink)]">{row.patientName}</td>
                  <td className="px-3 py-2.5 text-[var(--ink-soft)]">{row.serviceName}</td>
                  <td className="px-3 py-2.5">
                    <StatusBadge status={row.status} />
                  </td>
                  <td className="px-3 py-2.5">
                    {row.canStart ? (
                      <button
                        type="button"
                        className="btn btn-primary btn-sm"
                        disabled={busy === row.id}
                        onClick={() => void start(row)}
                      >
                        <Play size={14} /> بدء الزيارة
                      </button>
                    ) : (
                      <span className="text-[12px] text-[var(--muted)]">—</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
