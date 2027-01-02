"use client";

import {
  CalendarDays,
  Check,
  Clock3,
  Download,
  Eye,
  MapPin,
  Phone,
  Stethoscope,
  User2,
  UserCheck,
  X,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { createPortal } from "react-dom";
import { Avatar, ListToolbar, PageHeader, SearchInput, StatusBadge, Tabs } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue, useCentre } from "@/lib/centre";
import { DayGrid } from "@/components/day-grid";
import { DayPicker } from "@/components/day-picker";
import DoctorDay from "./doctor-day";
import { AppointmentDrawer } from "@/components/appointment-drawer";

import { canTransition } from "@/lib/permissions";
import { dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { DataNotice } from "@/components/data-notice";
import { transition, useDayVisits, useWeekVisits, type Visit } from "@/lib/visits";
import { shiftDay, startOfWeek, todayInBranch } from "@/lib/days";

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

/**
 * The centre's confirmed diary, in the order the screen draws it.
 *
 * A visit still waiting for its call is work, and its work lives in «تأكيد الحجز». The
 * moment a visit is confirmed it leaves that list and appears here, on its own day. The
 * day and the week both read through this one rule, so the counters above the grid and
 * the blocks inside it can never disagree.
 */
const confirmedAtBranch = (list: Visit[], branchId: string): Visit[] =>
  list
    .filter((item) => branchId === "" || item.branchId === branchId)
    // Confirmed either way: a call, or the person standing at the desk. Both are a
    // confirmed diary entry; only the record of how says which one it was.
    .filter((item) => item.confirmation === "confirmed" || item.confirmation === "confirmed_in_person");

function CentreAppointments() {
  const { profile, branchId, providerId } = useSession();
  const catalogue = useCatalogue(providerId);
  const router = useRouter();
  const [confirmation, setConfirmation] = useState("all");
  const [range, setRange] = useState<"day" | "week">("day");
  // The day the board is showing. It starts at today and it is the manager's to move: a
  // board that can only show today cannot look at the visit somebody booked for next
  // week, and an empty screen then reads as a broken one rather than as a quiet day.
  const [anchor, setAnchor] = useState(() => todayInBranch());
  const isToday = anchor === todayInBranch();
  // The week is one read: the appointments endpoint already answers a from/to range. It
  // is the centre's week, Saturday to Friday, whichever day the desk is looking at: a
  // week that began on whatever day was open moved its columns whenever the day moved.
  const weekStart = startOfWeek(anchor);
  const weekRead = useWeekVisits(providerId, weekStart, branchId ?? "");
  const weekDays = useMemo(
    () =>
      Array.from({ length: 7 }, (_, index) => {
        const key = shiftDay(weekStart, index);
        const label = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { weekday: "short", day: "numeric" }).format(
          new Date(`${key}T12:00:00Z`),
        );

        return { key, label };
      }),
    [weekStart],
  );
  // The door's hours, not the doctor's week: the branch's own week wins where it is set,
  // and the centre's week is the fallback, the same pair the API reads before it lets a
  // booking through.
  const { centre } = useCentre(providerId);
  const hours = centre?.branches.find((branch) => branch.id === (branchId ?? ""))?.hours ?? centre?.hours ?? null;
  const [shownDoctors, setShownDoctors] = useState<string[]>([]);
  const [filter, setFilter] = useState("all");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<Visit | null>(null);
  // The day is worked from this screen all morning, so it keeps itself current: once a
  // minute while the tab is visible, and never in the background.
  const { visits, state: visitsState, staleSince, reload: reloadVisits } = useDayVisits(
    providerId,
    anchor,
    branchId ?? "",
    // A day that is not today does not change while it is watched, so it does not poll.
    isToday,
  );

  // The API narrows a doctor to their own visits; the desk's branch is the filter this
  // screen still applies itself.
  // The calendar is the centre's confirmed diary: a visit still waiting for its call is
  // work, and its work lives in «تأكيد الحجز». The moment a visit is confirmed it leaves
  // that list and appears here, on its own day.
  const scoped = useMemo(() => confirmedAtBranch(visits, branchId ?? ""), [visits, branchId]);
  // The week reads through the same rule as the day. Its counters are the grid's own rows,
  // so «الكل 0» can never sit above a week that has visits in it.
  const weekScoped = useMemo(() => confirmedAtBranch(weekRead.visits, branchId ?? ""), [weekRead.visits, branchId]);
  const shown = range === "week" ? weekScoped : scoped;
  const shownState = range === "week" ? weekRead.state : visitsState;

  if (!profile) return null;

  const filtered = shown.filter((item) => {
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
        eyebrow="المواعيد"
        title="المواعيد المؤكدة"
        actions={
          <>
            <button type="button" onClick={() => exportCsv(filtered)} className="btn btn-ghost">
              <Download size={16} /> تصدير
            </button>
          </>
        }
      />

      {/* The list is not the day until the read has answered: a failed read, a stale list
          and "no centre yet" each say so here, above the grid they would otherwise fill
          with zeros. */}
      <DataNotice
        state={shownState}
        staleSince={range === "week" ? null : staleSince}
        onRetry={range === "week" ? weekRead.reload : reloadVisits}
        what={range === "week" ? "مواعيد هذا الأسبوع" : isToday ? "زيارات اليوم" : "زيارات هذا اليوم"}
      />

      {/* A failed read is not a day with nothing booked. The counts, the tabs and the
          grid are the day's own claims, so none of them is drawn until the day is read:
          the notice above and its retry are the whole screen. */}
      {shownState === "error" ? null : (
        <>
      {/* Which day this is, said out loud: the screen is read all morning, and a board
          that does not name its day is a board somebody misreads once a week. */}
      <div className="mb-3 flex flex-wrap items-center gap-2 border-b border-[var(--line)] pb-2">
        <button
          type="button"
          onClick={() => setAnchor(shiftDay(anchor, range === "week" ? -7 : -1))}
          aria-label="اليوم السابق"
          className="rounded-[4px] border border-[var(--line-strong)] px-2 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
        >
          ‹
        </button>
        <p className="text-[14px] font-semibold tabular-nums text-[var(--ink)]">{dayLabel(anchor)}</p>
        <button
          type="button"
          onClick={() => setAnchor(shiftDay(anchor, range === "week" ? 7 : 1))}
          aria-label="اليوم التالي"
          className="rounded-[4px] border border-[var(--line-strong)] px-2 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
        >
          ›
        </button>
        {isToday ? null : (
          <button
            type="button"
            onClick={() => setAnchor(todayInBranch())}
            className="rounded-[4px] px-2 py-1 text-[12px] font-semibold text-[var(--brand)] hover:bg-[var(--wash)]"
          >
            اليوم
          </button>
        )}
        <span className="ms-auto">
          <DayPicker day={anchor} onChange={setAnchor} />
        </span>
      </div>

      {/* The day, and the question the day does not answer by itself: which of these
          visits is still waiting for a call. The filter is the call centre's queue read
          on the same screen, not a second list of its own. */}
      <div className="mb-3 flex flex-wrap items-center gap-2 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-center gap-1">
          {[
            { id: "all", label: "الكل", count: shown.length },
            { id: "booked", label: "بانتظار مكالمة", count: shown.filter((visit) => visit.confirmation === "booked").length },
            { id: "confirmed", label: "مؤكد", count: shown.filter((visit) => visit.confirmation === "confirmed").length },
            {
              id: "confirmed_in_person",
              label: "مؤكد في المركز",
              count: shown.filter((visit) => visit.confirmation === "confirmed_in_person").length,
            },
            { id: "not_confirmed", label: "لم يرد", count: shown.filter((visit) => visit.confirmation === "not_confirmed").length },
          ].map((entry) => (
            <button
              key={entry.id}
              type="button"
              onClick={() => setConfirmation(entry.id)}
              aria-pressed={confirmation === entry.id}
              className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold tabular-nums ${
                confirmation === entry.id
                  ? "bg-[var(--line-soft)] text-[var(--ink)]"
                  : "text-[var(--muted-strong)] hover:bg-[var(--wash)]"
              }`}
            >
              {entry.label} {entry.count}
            </button>
          ))}
        </div>

        <div className="ms-auto flex flex-wrap items-center gap-1.5">
          {catalogue.data.doctors.length > 4 ? (
            <details className="relative">
              <summary className="cursor-pointer list-none rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)]">
                الأطباء {shownDoctors.length}/{catalogue.data.doctors.length}
              </summary>
              <div className="absolute end-0 z-20 mt-1 max-h-[280px] w-[220px] overflow-y-auto rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] p-1.5 shadow-[0_12px_28px_-12px_rgba(16,24,21,.25)]">
                {catalogue.data.doctors.map((doctor) => (
                  <label key={doctor.id} className="flex cursor-pointer items-center gap-2 px-1.5 py-1 text-[12px] text-[var(--ink-soft)]">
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
              range === entry.id ? "bg-[var(--line-soft)] text-[var(--ink)]" : "text-[var(--muted-strong)] hover:bg-[var(--wash)]"
            }`}
          >
            {entry.label}
          </button>
        ))}
        <p className="ms-auto text-[12px] text-[var(--muted)] tabular-nums">
          {range === "week" ? `${weekScoped.length} موعد هذا الأسبوع` : ""}
        </p>
      </div>

      <DayGrid
        days={range === "week" ? weekDays : undefined}
        axisDays={range === "week" ? weekDays.map((day) => day.key) : [anchor]}
        hours={hours}
        doctors={catalogue.data.doctors
          .filter((doctor) => shownDoctors.length === 0 || shownDoctors.includes(doctor.id))
          .map((doctor) => ({ id: doctor.id, name: doctor.name }))}
        visits={shown.filter((visit) => confirmation === "all" || visit.confirmation === confirmation)}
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

/**
 * The screen the role actually works from.
 *
 * A doctor reads their own day through the doctor's own endpoint; everyone else reads
 * the centre's day exactly as before. The two are separate components so neither one's
 * reads run for the other: a hook cannot be skipped, and a doctor's screen that still
 * fetched the centre's list would be the bug this replaced.
 */
export default function AppointmentsPage() {
  const { profile } = useSession();

  return profile?.id === "doctor" ? <DoctorDay /> : <CentreAppointments />;
}
