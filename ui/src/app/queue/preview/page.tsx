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
    doctorName: over.doctorName ?? "طبيب ١",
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

/** A mark to look at: a drawn one, so this page carries no file and no network. */
const LOGO =
  "data:image/svg+xml;utf8," +
  encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="10" fill="#2f6455"/><path d="M60 22c14 0 24 10 24 24 0 16-9 24-9 38 0 8-5 14-11 14s-8-5-9-12c-1-5-3-7-6-7s-5 2-6 7c-1 7-3 12-9 12s-11-6-11-14c0-14 13-22 13-38 0-14 10-24 24-24z" fill="#ffffff"/></svg>`,
  );

const ROWS: Visit[] = [
  row({ id: "1", ref: "A-0004", status: "in_progress", startedAt: new Date().toISOString(), checkedInAt: new Date().toISOString(), doctorName: "طبيب ١", serviceName: "حشو" }),
  row({ id: "2", ref: "K-0011", status: "checked_in", time: "12:30 م", checkedInAt: new Date(Date.now() - 9 * 60000).toISOString(), doctorName: "طبيب ٢", serviceName: "كشف" }),
  row({ id: "3", ref: "T-0007", status: "checked_in", time: "12:45 م", checkedInAt: new Date(Date.now() - 5 * 60000).toISOString(), doctorName: "طبيب ١", serviceName: "تنظيف وتبييض" }),
  row({ id: "4", ref: "A-0005", status: "confirmed", time: "01:00 م", doctorName: "طبيب ٢", serviceName: "حشو" }),
];

export default function QueuePreviewPage() {
  const now = useClock();

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[var(--surface)]">
      <QueueView
        rows={ROWS}
        state="ready"
        staleSince={null}
        branding={{ name: "عيادة إتقان", colour: "#2f6455", logoUrl: LOGO }}
        now={now}
      />
    </div>
  );
}
