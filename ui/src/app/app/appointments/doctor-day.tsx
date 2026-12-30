"use client";

import { Clock3, FileText, Play, RefreshCw } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { PageHeader, StatusBadge } from "@/components/ui";
import { DataNotice } from "@/components/data-notice";
import { send } from "@/lib/centre";
import { dayLabel, time12 } from "@/lib/format";
import { shiftDay, todayInBranch } from "@/lib/days";
import { useDoctorDay, type DoctorRow } from "@/lib/visits";

/**
 * The doctor's own day, as rows.
 *
 * The doctor reads their own visits and nothing else: the rows come from
 * `GET /me/doctor/appointments`, which filters on the doctor's own profile. The start
 * action goes to the doctor's own route too, so a doctor starts a visit without holding
 * the desk's capability - the server decides, from the visit itself, that this is theirs.
 *
 * The day is a plain table: a doctor reads down the list through the morning, and a
 * calendar column per doctor answers a question this reader never asks.
 */
export default function DoctorDay() {
  const [anchor, setAnchor] = useState(() => todayInBranch());
  const isToday = anchor === todayInBranch();
  const { rows, state, error, reload } = useDoctorDay(anchor, isToday);
  const router = useRouter();
  const [busy, setBusy] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);

  const start = async (row: DoctorRow): Promise<void> => {
    setBusy(row.id);
    setFailure(null);

    try {
      // The doctor's own route, and its own answer. A refusal is shown as it came: there
      // is no second path to fall back to, because the desk's route is not theirs.
      await send(`me/doctor/appointments/${row.id}/confirm`, "POST", { action: "start" });
      reload();
      // The visit has begun, so the reason the doctor pressed the button is the note he
      // is about to write: the record opens on this visit, not on the first row of a
      // list he then has to find it in.
      // The visit's own day travels with it: the record reads that day's visits, and a
      // start that dropped the day landed the doctor on whichever row today had.
      router.push(`/app/records?visit=${encodeURIComponent(row.id)}&date=${encodeURIComponent(row.date)}`);
    } catch (problem) {
      setFailure(problem instanceof Error ? problem.message : "تعذر بدء الزيارة");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="space-y-4">
      <PageHeader
        title="مواعيدي"
        subtitle={`${dayLabel(anchor)} · ${rows.length} موعدًا`}
        actions={
          <div className="flex items-center gap-2">
            <button type="button" className="btn btn-ghost" onClick={() => setAnchor(shiftDay(anchor, -1))}>
              اليوم السابق
            </button>
            <button
              type="button"
              className="btn btn-ghost"
              onClick={() => setAnchor(todayInBranch())}
              disabled={isToday}
            >
              اليوم
            </button>
            <button type="button" className="btn btn-ghost" onClick={() => setAnchor(shiftDay(anchor, 1))}>
              اليوم التالي
            </button>
            <button type="button" className="btn btn-ghost" onClick={reload}>
              <RefreshCw size={15} /> تحديث
            </button>
          </div>
        }
      />

      <DataNotice state={state} staleSince={null} onRetry={reload} what="مواعيدي" />

      {failure !== null ? (
        <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] text-[var(--alert)]" role="alert">
          {failure}
        </p>
      ) : null}

      {state === "error" ? null : rows.length === 0 ? (
        <p className="px-3 py-6 text-center text-[12px] text-[var(--muted)]">لا مواعيد لك في هذا اليوم.</p>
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
              {rows.map((row) => (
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
                    <div className="flex items-center gap-1.5">
                      {/* Any of the doctor's own visits opens, whatever its day: the row
                          carries the day so the record can read that day's visits and find
                          it, instead of falling back to whichever row today had. */}
                      <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={() => router.push(`/app/records?visit=${encodeURIComponent(row.id)}&date=${encodeURIComponent(row.date)}`)}
                      >
                        <FileText size={14} /> فتح الزيارة
                      </button>
                      {row.canStart ? (
                        <button
                          type="button"
                          className="btn btn-primary btn-sm"
                          disabled={busy === row.id}
                          onClick={() => void start(row)}
                        >
                          <Play size={14} /> بدء الزيارة
                        </button>
                      ) : null}
                    </div>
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
