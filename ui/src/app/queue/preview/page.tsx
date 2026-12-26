"use client";

import { QueueView, useClock } from "../view";
import type { Visit } from "@/lib/visits";

/**
 * The same screen with four rows in it, for looking at rather than for the wall.
 *
 * A waiting room is the one thing this deployment cannot show on demand - it is empty
 * until a centre has doctors, services and a day of bookings - so the populated state is
 * drawn here from fixed rows. It is the same component, the same type scale and the same
 * panels as `/queue`; only the data is made up.
 */
const row = (over: Partial<Visit>): Visit =>
  ({
    id: over.id ?? "row",
    ref: over.ref ?? "A-0001",
    patientId: "",
    patientName: "",
    patientPhotoUrl: null,
    patientPhone: "",
    doctorId: "",
    doctorName: over.doctorName ?? "سارة عبد الرحمن",
    serviceId: "",
    serviceName: over.serviceName ?? "حشو",
    branchId: "",
    branchName: "",
    timezone: "Africa/Cairo",
    date: "2026-12-26",
    time: over.time ?? "12:00 م",
    duration: 30,
    status: over.status ?? "confirmed",
    confirmation: "confirmed",
    claimedByMe: false,
    hasOwner: false,
    ownerName: "",
    claimedAt: null,
    needsOutcome: false,
    checkedInAt: over.checkedInAt ?? null,
    startedAt: over.startedAt ?? null,
    can: {},
    amountMinor: 60000,
    dueMinor: 60000,
  }) as Visit;

const ROWS: Visit[] = [
  row({ id: "1", ref: "A-0004", status: "in_progress", startedAt: new Date().toISOString(), checkedInAt: new Date().toISOString(), doctorName: "سارة عبد الرحمن", serviceName: "حشو" }),
  row({ id: "2", ref: "K-0011", status: "checked_in", time: "12:30 م", checkedInAt: new Date(Date.now() - 9 * 60000).toISOString(), doctorName: "كريم منصور", serviceName: "كشف" }),
  row({ id: "3", ref: "T-0007", status: "checked_in", time: "12:45 م", checkedInAt: new Date(Date.now() - 5 * 60000).toISOString(), doctorName: "سارة عبد الرحمن", serviceName: "تنظيف وتبييض" }),
  row({ id: "4", ref: "A-0005", status: "confirmed", time: "01:00 م", doctorName: "كريم منصور", serviceName: "حشو" }),
];

export default function QueuePreviewPage() {
  const now = useClock();

  return (
    <div className="min-h-screen bg-[var(--surface)]">
      <QueueView rows={ROWS} state="ready" staleSince={null} centre="عيادة إتقان" now={now} />
    </div>
  );
}
