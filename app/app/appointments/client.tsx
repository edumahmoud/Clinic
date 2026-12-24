"use client";

import {
  CalendarDays,
  Check,
  Clock3,
  Eye,
  MapPin,
  Phone,
  Plus,
  Stethoscope,
  User2,
  UserCheck,
  X,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { APPOINTMENT_COUNT, counted } from "@/lib/format";
import { SCREEN_NAMES } from "@/lib/permissions";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { createPortal } from "react-dom";
import { Avatar, ListToolbar, PageHeader, SearchInput, StatusBadge, Tabs } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue } from "@/lib/centre";
import { DayGrid } from "@/components/day-grid";
import { AppointmentDrawer } from "@/components/appointment-drawer";

import { canTransition } from "@/lib/permissions";
import { dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { DataNotice } from "@/components/data-notice";
import { transition, useDayVisits, useWeekVisits, type Visit } from "@/lib/visits";
import { shiftDay, todayInBranch } from "@/lib/days";

const exportCsv = (rows: Visit[]): void => {
  const header = ["المرجع", "المريض", "الموبايل", "الطبيب", "الخدمة", "الوقت", "الحالة", "السعر", "المستحق"];
  const cell = (value: string): string => `"${value.replace(/"/g, '""')}"`;
  const lines = [
    header.map(cell).join(","),
    ...rows.map((row) =>
      [
        row.ref,
        row.patientName,
        row.patientPhone,
        row.doctorName,
        row.serviceName,
        row.time,
        row.status,
        String(row.amountMinor / 100),
        row.dueMinor === null ? "يُحدد لاحقاً" : String(row.dueMinor / 100),
      ]
        .map((value) => cell(value))
        .join(","),
    ),
  ];
  const blob = new Blob([`\uFEFF${lines.join("\n")}`], { type: "text/csv;charset=utf-8" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `appointments-${new Date().toISOString().slice(0, 10)}.csv`;
  link.click();
  URL.revokeObjectURL(url);
};

const nowMinutes = (): number => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(new Date());
  const [hour, minute] = parts.split(":").map(Number);

  return hour * 60 + minute;
};

const FILTERS = [
  { id: "all", label: "الكل" },
  { id: "upcoming", label: "قادمة" },
  { id: "checked_in", label: "حاضر" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "مكتملة" },
];

export default function AppointmentsPage() {
  const { profile, branchId, providerId } = useSession();
  const catalogue = useCatalogue(providerId);
  const router = useRouter();
  const [confirmation, setConfirmation] = useState("all");
  const [range, setRange] = useState<"day" | "week">("day");
  // The week is one read: the appointments endpoint already answers a from/to range.
  const weekStart = todayInBranch();
  const weekRead = useWeekVisits(providerId, weekStart, branchId ?? "");
  const [shownDoctors, setShownDoctors] = useState<string[]>([]);
  const [filter, setFilter] = useState("all");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<Visit | null>(null);
  // The day is worked from this screen all morning, so it keeps itself current: once a
  // minute while the tab is visible, and never in the background.
  const { visits, state: visitsState, staleSince, reload: reloadVisits } = useDayVisits(
    providerId,
    todayInBranch(),
    branchId ?? "",
    true,
  );

  // The API narrows a doctor to their own visits; the desk's branch is the filter this
  // screen still applies itself.
  const scoped = useMemo(
    () => (branchId === "" ? visits : visits.filter((item) => item.branchId === branchId)),
    [visits, branchId],
  );

  if (!profile) return null;

  const filtered = scoped.filter((item) => {
    if (filter === "upcoming") {
      if (item.status !== "confirmed") return false;
    } else if (filter !== "all" && item.status !== filter) return false;
    const needle = query.trim();

    return needle === "" || `${item.patientName} ${item.ref} ${item.patientPhone}`.includes(needle);
  });

  // The counts live on the tabs, where they are also the filter. The same four numbers in a
  // strip above them was the same sentence said twice on one screen.

  return (
    <div className="page-enter">
      <PageHeader
        title={SCREEN_NAMES.appointments}
        actions={
          <>
            {/* The schedule's action is booking a patient; export is a utility, so it is
                a quiet word beside it. */}
            <button type="button" onClick={() => exportCsv(filtered)} className="text-[12px] font-semibold text-[#3a4642] hover:underline">
              تصدير
            </button>
            <Link href="/app/book" className="btn btn-primary btn-sm">
              <Plus size={14} /> حجز موعد
            </Link>
          </>
        }
      />

      {/* The list is not the day until the read has answered: a failed read, a stale list
          and "no centre yet" each say so here, above the grid they would otherwise fill
          with zeros. */}
      <DataNotice state={visitsState} staleSince={staleSince} onRetry={reloadVisits} what="زيارات اليوم" />

      {/* A failed read is not a day with nothing booked. The counts, the tabs and the
          grid are the day's own claims, so none of them is drawn until the day is read:
          the notice above and its retry are the whole screen. */}
      {visitsState === "error" ? null : (
        <>
      {/* The day, and the question the day does not answer by itself: which of these
          visits is still waiting for a call. The filter is the call centre's queue read
          on the same screen, not a second list of its own. */}
      <div className="mb-3 flex flex-wrap items-center gap-2 border-b border-[#e3e7e4] pb-3">
        <div className="flex flex-wrap items-center gap-1">
          {[
            { id: "all", label: "الكل", count: visits.length },
            { id: "booked", label: "بانتظار مكالمة", count: visits.filter((visit) => visit.confirmation === "booked").length },
            { id: "confirmed", label: "مؤكد", count: visits.filter((visit) => visit.confirmation === "confirmed").length },
            { id: "not_confirmed", label: "لم يرد", count: visits.filter((visit) => visit.confirmation === "not_confirmed").length },
          ].map((entry) => (
            <button
              key={entry.id}
              type="button"
              onClick={() => setConfirmation(entry.id)}
              aria-pressed={confirmation === entry.id}
              // A selected filter is not a live state and not the screen's action: coral
              // is spent on one thing, and this is not it.
              className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold tabular-nums ${
                confirmation === entry.id ? "bg-[#101815] text-white" : "text-[#3a4642] hover:bg-[#f2f4f3]"
              }`}
            >
              {entry.label} {entry.count}
            </button>
          ))}
        </div>

        <div className="ms-auto flex flex-wrap items-center gap-1.5">
          {catalogue.data.doctors.length > 4 ? (
            <details className="relative">
              <summary className="cursor-pointer list-none rounded-[4px] border border-[#dfe4e1] px-2.5 py-1 text-[12px] font-semibold text-[#3a4642]">
                الأطباء {shownDoctors.length}/{catalogue.data.doctors.length}
              </summary>
              <div className="absolute end-0 z-20 mt-1 max-h-[280px] w-[220px] overflow-y-auto rounded-[4px] border border-[#dfe4e1] bg-white p-1.5 shadow-[0_12px_28px_-12px_rgba(16,24,21,.25)]">
                {catalogue.data.doctors.map((doctor) => (
                  <label key={doctor.id} className="flex cursor-pointer items-center gap-2 px-1.5 py-1 text-[12px] text-[#1c2521]">
                    <input
                      type="checkbox"
                      checked={shownDoctors.includes(doctor.id)}
                      onChange={(event) =>
                        setShownDoctors((current) =>
                          event.target.checked
                            ? [...current, doctor.id]
                            : current.filter((one) => one !== doctor.id),
                        )
                      }
                    />
                    <span className="truncate">{doctor.name}</span>
                  </label>
                ))}
              </div>
            </details>
          ) : null}
        </div>
      </div>

      <div className="mb-3 flex items-center gap-1">
        {[
          { id: "day" as const, label: "يوم" },
          { id: "week" as const, label: "أسبوع" },
        ].map((entry) => (
          <button
            key={entry.id}
            type="button"
            onClick={() => setRange(entry.id)}
            aria-pressed={range === entry.id}
            className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold ${
              range === entry.id ? "bg-[#101815] text-white" : "text-[#3a4642] hover:bg-[#f2f4f3]"
            }`}
          >
            {entry.label}
          </button>
        ))}
        <p className="ms-auto text-[12px] text-[#6b7772] tabular-nums">
          {range === "week" ? `${counted(weekRead.visits.length, APPOINTMENT_COUNT)} هذا الأسبوع` : ""}
        </p>
      </div>

      <DayGrid
        days={
          range === "week"
            ? Array.from({ length: 7 }, (_, index) => {
                const key = shiftDay(weekStart, index);
                const label = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { weekday: "short", day: "numeric" }).format(
                  new Date(`${key}T12:00:00Z`),
                );

                return { key, label };
              })
            : undefined
        }
        doctors={catalogue.data.doctors
          .filter((doctor) => shownDoctors.length === 0 || shownDoctors.includes(doctor.id))
          .map((doctor) => ({ id: doctor.id, name: doctor.name }))}
        visits={(range === "week" ? weekRead.visits : visits).filter(
          (visit) => confirmation === "all" || visit.confirmation === confirmation,
        )}
        timezone="Africa/Cairo"
        now={nowMinutes()}
        onEmpty={(doctorId, minutes) => {
          const hour = String(Math.floor(minutes / 60)).padStart(2, "0");
          const minute = String(minutes % 60).padStart(2, "0");
          router.push(`/app/book?doctor=${doctorId}&time=${hour}:${minute}`);
        }}
        onVisit={(visit) => setSelected(visit)}
      />
        </>
      )}

      {selected ? (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onMove={reloadVisits}
          providerId={providerId}
          readOnly={!canTransition(profile)}
        />
      ) : null}
    </div>
  );
}

/** What the call centre recorded, said in the desk's own words. */
