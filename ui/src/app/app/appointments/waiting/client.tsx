"use client";

import { Clock3, Play, RefreshCw } from "lucide-react";
import { useState } from "react";
import { Modal, PageHeader, StatusBadge } from "@/components/ui";
import { VisitRecord } from "@/components/visit-record";
import { DataNotice } from "@/components/data-notice";
import { useSession } from "@/components/session";
import { send } from "@/lib/centre";
import { dayLabel, time12 } from "@/lib/format";
import { todayInBranch } from "@/lib/days";
import { QUEUE_ACTION_LABEL, queueAction } from "@/lib/queue-action";
import { useDoctorDay, useTodayVisits } from "@/lib/visits";
import type { AppointmentStatus } from "@/lib/types";

/**
 * The patients in the clinic now.
 *
 * The visits that have arrived and are waiting to begin, and nothing else. The start
 * action is here because this is where the person is - the day list answers "what is my
 * day", this one answers "who is outside my door".
 *
 * Two reads answer it, and which one depends on who is asking. A doctor's own queue comes
 * from `GET /me/doctor/appointments`, which filters on their own profile, and the start
 * goes to the doctor's own route. The desk, the phone line and the manager have no doctor
 * profile, so that route answers them 403 - it did, on this very screen - and they read
 * the same day from the provider's list, which is the data their role may see.
 */

/** One row of the queue, whichever read answered it. */
interface QueueRow {
  id: string;
  time: string;
  patientName: string;
  serviceName: string;
  status: AppointmentStatus;
  canStart: boolean;
  /** The doctor's read of the ledger: the obligation's own state. */
  paymentState: string | null;
  /** The desk's read of it: what is still owed, or null when nothing was priced. */
  dueMinor: number | null;
}

export default function Waiting() {
  const { profile } = useSession();

  return (profile?.doctorProfileId ?? null) === null ? <CentreQueue /> : <OwnQueue />;
}

/** The doctor's own queue: their own read, and the start that is theirs to make. */
function OwnQueue() {
  const { providerId, branchId, profile } = useSession();
  const day = todayInBranch();
  const { rows, state, error, reload } = useDoctorDay(day, true);
  // The start opens the visit's own session sheet in place - the note, the files, the
  // prescription and the orders - instead of sending the doctor to the records screen.
  // The sheet is the same component the records screen draws, so there is one
  // implementation of the note and whatever is saved there is the patient's record.
  const today = useTodayVisits(providerId, branchId);
  const [open, setOpen] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);

  const queue: QueueRow[] = rows
    .filter((row) => row.status === "checked_in")
    .map((row) => ({
      id: row.id,
      time: row.time,
      patientName: row.patientName,
      serviceName: row.serviceName,
      status: row.status,
      canStart: row.canStart,
      paymentState: row.paymentState,
      dueMinor: null,
    }));

  const start = async (row: QueueRow): Promise<void> => {
    setBusy(row.id);
    setFailure(null);

    try {
      await send(`me/doctor/appointments/${row.id}/confirm`, "POST", { action: "start" });
      reload();
      today.reload();
      setOpen(row.id);
    } catch (problem) {
      setFailure(problem instanceof Error ? problem.message : "تعذر بدء الزيارة");
    } finally {
      setBusy(null);
    }
  };

  const sheetVisit = open === null ? undefined : today.visits.find((visit) => visit.id === open);

  return (
    <>
      <Queue day={day} queue={queue} state={state} error={error} reload={reload} busy={busy} failure={failure} onStart={start} />

      {open === null ? null : (
        <Modal open onClose={() => setOpen(null)} title="جلسة الزيارة" width="max-w-[900px]">
          <VisitRecord
            visit={sheetVisit}
            providerId={providerId}
            doctorProfileId={profile?.doctorProfileId ?? null}
            onEnded={() => {
              reload();
              today.reload();
            }}
          />
        </Modal>
      )}
    </>
  );
}

/** The centre's queue: the day the desk may read, with no start the API would refuse. */
function CentreQueue() {
  const { providerId, branchId } = useSession();
  const day = todayInBranch();
  const { visits, state, error, reload } = useTodayVisits(providerId, branchId);

  const queue: QueueRow[] = visits
    .filter((visit) => visit.status === "checked_in")
    .map((visit) => ({
      id: visit.id,
      time: visit.time,
      patientName: visit.patientName,
      serviceName: visit.serviceName,
      status: visit.status,
      // The API's own answer, so a member it would let start sees the button and the
      // rest see the dash: the screen never decides this for itself.
      canStart: visit.can.start === true,
      paymentState: null,
      dueMinor: visit.dueMinor,
    }));

  return <Queue day={day} queue={queue} state={state} error={error} reload={reload} busy={null} failure={null} />;
}

function Queue({
  day,
  queue,
  state,
  error,
  reload,
  busy,
  failure,
  onStart,
}: {
  day: string;
  queue: QueueRow[];
  state: "idle" | "loading" | "ready" | "stale" | "error" | "no-provider";
  error: string | null;
  reload: () => void;
  busy: string | null;
  failure: string | null;
  onStart?: (row: QueueRow) => Promise<void>;
}) {
  return (
    <div className="space-y-4">
      <PageHeader
        title="في الانتظار"
        subtitle={`${dayLabel(day)} · ${queue.length} في الانتظار`}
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
      ) : queue.length === 0 ? (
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
              {queue.map((row) => {
                const action = queueAction(row);
                return (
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
                    {action === "start" && onStart !== undefined ? (
                      <button
                        type="button"
                        className="btn btn-primary btn-sm"
                        disabled={busy === row.id}
                        onClick={() => void onStart(row)}
                      >
                        <Play size={14} /> {QUEUE_ACTION_LABEL.start}
                      </button>
                    ) : action === "awaiting_payment" ? (
                      // The visit is here and the money is not: the button the API would
                      // refuse is replaced by the reason it is not offered, in the same
                      // column, so the row does not read as "nothing to do".
                      <span className="whitespace-nowrap text-[12px] text-[var(--muted)]">
                        {QUEUE_ACTION_LABEL.awaiting_payment}
                      </span>
                    ) : (
                      <span className="text-[12px] text-[var(--muted)]">{QUEUE_ACTION_LABEL.none}</span>
                    )}
                  </td>
                </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
