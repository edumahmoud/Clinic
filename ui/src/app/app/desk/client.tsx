"use client";

import {
  CalendarClock,
  CalendarPlus,
  Check,
  Wallet,
  Clock3,
  DoorOpen,
  FileText,
  Printer,
  Search,
  Stethoscope,
  UserCheck,
  X,
} from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { Avatar, Empty, Figures, PageHeader, SearchInput, StatusBadge, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { proxied } from "@/lib/url";
import { useRouter } from "next/navigation";
import { branchName, useSession } from "@/components/session";
import { DayGrid } from "@/components/day-grid";
import { AppointmentDrawer } from "@/components/appointment-drawer";
import { canTransition } from "@/lib/permissions";
import { RecordMoney } from "@/components/money";
import { canCollectMoney } from "@/lib/permissions";
import { centreMark, money, time12, todayLabel } from "@/lib/format";
import type { AppointmentStatus } from "@/lib/types";
import { transition, useDayVisits, type Visit } from "@/lib/visits";
import { todayInBranch } from "@/lib/days";

// «مؤكد» is the one chip that speaks about the call, not about the day: it asks whether
// a person rang the patient, which is the confirmation state. The rest ask where the
// visit stands, which is the status. Reading «مؤكد» off the status is how a desk ends up
// telling a patient their visit was confirmed when nobody has picked up the phone.
const FILTERS: { id: "all" | AppointmentStatus; label: string; confirmation?: "confirmed" }[] = [
  { id: "all", label: "الكل" },
  { id: "confirmed", label: "مؤكد", confirmation: "confirmed" },
  { id: "checked_in", label: "في الانتظار" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "زيارة مكتملة" },
];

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

export default function DeskPage() {
  const { profile, branchId, providerId, providerName } = useSession();
  const router = useRouter();
  const [selected, setSelected] = useState<Visit | null>(null);
  const { branding } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState<"all" | AppointmentStatus>("all");
  const [query, setQuery] = useState("");
  const [collecting, setCollecting] = useState<string | null>(null);

  // A link can open the desk on one visit's collection (`?collect=<id>`): the phone line
  // or the manager sends it to the desk, and the desk lands on the money it must take.
  useEffect(() => {
    const fromUrl = new URLSearchParams(window.location.search).get("collect");

    if (fromUrl !== null && fromUrl !== "") setCollecting(fromUrl);
  }, []);
  const [method, setMethod] = useState<"cash" | "visa" | "wallet" | "instapay">("cash");

  // The queue is worked from this screen all morning, so it keeps itself current: once a
  // minute while the tab is visible, and never in the background.
  const { visits, state: visitsState, staleSince, reload: reloadVisits } = useDayVisits(
    providerId,
    todayInBranch(),
    branchId ?? "",
    true,
  );

  // The desk works one branch at a time: the API narrows a member's branch-scoped grant
  // to the branch they may act in, and this keeps the list to that branch's day.
  const scoped = useMemo(
    () =>
      (branchId === "" ? visits : visits.filter((item) => item.branchId === branchId)).sort((a, b) =>
        a.time.localeCompare(b.time),
      ),
    [visits, branchId],
  );

  // A link may name a visit the desk's own day does not hold (another branch, another day):
  // the sheet opens only for a visit this desk can see, never on a guessed row.
  // The sheet takes the payment through `POST payments`, which the API answers for
  // `collection` as well as `finance`; the refund and the price inside it are the
  // finance-only parts, and the sheet itself hides those from a collection-only member.
  const collectVisit =
    collecting === null || profile === null || !canCollectMoney(profile) ? undefined : scoped.find((item) => item.id === collecting);

  if (!profile) return null;

  const counts = {
    waiting: scoped.filter((item) => item.status === "checked_in").length,
    active: scoped.filter((item) => item.status === "in_progress").length,
    done: scoped.filter((item) => item.status === "completed").length,
    approvals: scoped.filter((item) => item.status === "pending_approval").length,
  };

  // The queue is the desk's work, not the day's archive: a visit that has ended is gone,
  // and one the doctor has started has left the queue for the room. The API's status is
  // the only thing consulted - nothing here infers a state from a clock.
  const ACTIVE: AppointmentStatus[] = ["confirmed", "checked_in"];
  const asked = FILTERS.find((entry) => entry.id === filter);

  const filtered = scoped.filter((item) => {
    if (asked?.confirmation !== undefined) {
      if (item.confirmation !== asked.confirmation) return false;
    } else if (filter === "all") {
      if (!ACTIVE.includes(item.status)) return false;
    } else if (item.status !== filter) return false;
    const haystack = `${item.patientName} ${item.ref} ${item.patientPhone}`;
    const needle = query.trim();

    return needle === "" || haystack.includes(needle);
  });

  // With the doctor is not the desk's to act on, and not something to hide either: his
  // point was that a patient who has gone in must not vanish without trace.
  const withDoctor = scoped.filter((item) => item.status === "in_progress");
  const waitingNow = scoped.filter((item) => item.status === "checked_in");
  const approvals = scoped.filter((item) => item.status === "pending_approval");

  const [busyVisit, setBusyVisit] = useState<string | null>(null);

  // The desk moves a visit only when the API says it moved. Arriving a patient is the
  // desk's own work; starting and finishing belong to the visit's doctor, so a refusal
  // here is the server's rule, not a broken screen.
  const move = async (item: Visit, action: "check-in" | "start" | "complete") => {
    if (providerId === null) return;

    setBusyVisit(item.id);
    const answer = await transition(providerId, item.id, action);
    setBusyVisit(null);

    if (!answer.ok) {
      toast(
        "لم تُسجَّل الخطوة",
        answer.message ??
          (answer.status === 403 ? "هذا الإجراء ليس من صلاحيتك على هذه الزيارة." : "تعذّر الانتقال."),
        "warning",
      );

      return;
    }

    toast(
      action === "check-in" ? "تم تسجيل الحضور" : action === "start" ? "بدأت الزيارة" : "اكتملت الزيارة",
      `${item.patientName} · ${item.ref} · ${time12(item.time)}`,
    );
    reloadVisits();
  };

  // The scope the person chose, not the branch of whichever visit came back first: with
  // «كل الفروع» chosen the day is the whole centre, and a header naming one branch would
  // tell him he is looking at something he is not.
  const scopeLabel = branchId === "" ? "كل الفروع" : branchName(branchId) || "الفرع";

  return (
    <div className="page-enter">
      {/* On paper the sheet carries the centre's own head: its logo, its name, the day and
          the branch, because a printed queue with no institution on it is a loose page. */}
      <div className="mb-4 hidden items-center gap-3 border-b border-[var(--line-soft)] pb-3 print:flex">
        {branding.logoUrl === null ? (
          <span className="grid size-11 place-items-center rounded-xl border border-[var(--line-soft)] text-[14px] font-bold text-[var(--ink)]">
            {centreMark(branding.name)}
          </span>
        ) : (
          <img src={branding.logoUrl ?? ""} alt={branding.name ?? ""} className="size-11 rounded-xl object-contain" />
        )}
        <div>
          <p className="text-[15px] font-bold text-[var(--ink)]">{branding.name ?? ""}</p>
          <p className="text-[12px] text-[var(--muted)]">
            {todayLabel()} · {scopeLabel}
          </p>
        </div>
      </div>
      <PageHeader
        eyebrow="مكتب الاستقبال"
        title={`مواعيد اليوم (${scopeLabel})`}
        subtitle={
          // The count in the subtitle is a claim about the day too: with the read failed it
          // is not printed, or the header would carry the same zero the body refused.
          visitsState === "error" ? todayLabel() : `${todayLabel()} · ${scoped.length} موعدًا في ${scopeLabel}`
        }
        actions={
          <>
            {/* The wall screen: the same day, read by the room rather than by the desk,
                and with no patient names on it. It opens on its own page because that is
                where it lives - outside the console's shell. */}
            <a href="/queue" target="_blank" rel="noreferrer" className="btn btn-ghost">
              شاشة الانتظار
            </a>
            <button type="button" onClick={() => window.print()} className="btn btn-ghost">
              <Printer size={16} /> طباعة
            </button>
          </>
        }
      />

      {/* The queue is the list, so the list's health is printed above it: a desk that is
          reading a stale queue must be told so before it calls the next patient in. */}
      <DataNotice state={visitsState} staleSince={staleSince} onRetry={reloadVisits} what="طابور اليوم" />

      {/* The queue's own numbers are claims about today. With the read failed they are
          not drawn at all: a zero would be believed, and it would be wrong. */}
      {visitsState === "error" ? null : (
        <>
      <p className="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-[12px] text-[var(--muted)]">
        <span className="tabular-nums">
          <span className="font-semibold text-[var(--ink)]">{counts.waiting}</span> في الانتظار
        </span>
        <span className="tabular-nums">
          <span className="font-semibold text-[var(--ink)]">{counts.active}</span> في العيادة
        </span>
        <span className="tabular-nums">
          <span className="font-semibold text-[var(--ink)]">{counts.done}</span> زيارات مكتملة
        </span>
      </p>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="order-2 xl:order-1 xl:col-span-8">
          <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 className="text-[15px] font-semibold text-[var(--ink)]">اليوم</h2>
            <p className="text-[12px] text-[var(--muted)] tabular-nums">{scoped.length} موعد</p>
          </div>
          <DayGrid
            doctors={[]}
            visits={scoped}
            timezone="Africa/Cairo"
            now={nowMinutes()}
            onEmpty={(doctorId, minutes) => {
              const hour = String(Math.floor(minutes / 60)).padStart(2, "0");
              const minute = String(minutes % 60).padStart(2, "0");

              router.push(`/app/book?doctor=${doctorId}&time=${hour}:${minute}`);
            }}
            onVisit={(visit) => setSelected(visit)}
          />
        </section>

        <div className="order-1 flex flex-col gap-4 xl:order-2 xl:col-span-4">
          {/* The room is its own block, not a third row of the queue: the panel below
              counts what it holds, and a patient with the doctor is no longer in it. */}
          {withDoctor.length > 0 ? (
            <section className="border-t border-[var(--line)]">
              <div className="flex items-baseline gap-2 border-b border-[var(--line)] px-3 py-2">
                <h2 className="text-[14px] font-semibold text-[var(--ink)]">عند الدكتور</h2>
                <p className="text-[12px] text-[var(--muted)]">ليس في القائمة</p>
              </div>
              <div className="divide-y divide-[var(--line-soft)]">
                {withDoctor.map((item) => (
                  <div key={item.id} className="flex min-h-11 items-center gap-2 px-3">
                    <span aria-hidden className="size-1.5 shrink-0 rounded-full bg-[var(--brand)]" />
                    <span className="min-w-0 flex-1 truncate text-[12px] text-[var(--ink)]">{item.patientName}</span>
                    <span className="shrink-0 text-[12px] text-[var(--muted)]">{item.doctorName}</span>
                  </div>
                ))}
              </div>
            </section>
          ) : null}

          <section className="border-t border-[var(--line)]">
            <div className="flex items-baseline gap-2 border-b border-[var(--line)] px-3 py-2">
              <h2 className="text-[14px] font-semibold text-[var(--ink)]">القائمة الآن</h2>
              <p className="text-[12px] text-[var(--muted)] tabular-nums">{waitingNow.length}</p>
            </div>

            {waitingNow.length === 0 ? (
              <p className="px-3 py-3 text-[12px] text-[var(--muted)]">لا أحد في الانتظار الآن.</p>
            ) : (
              <div className="divide-y divide-[var(--line-soft)]">
                {waitingNow.map((item) => {
                  const live = item.status === "in_progress";

                  return (
                    <button
                      key={item.id}
                      type="button"
                      onClick={() => setSelected(item)}
                      className="flex w-full items-center gap-2.5 px-3 py-2.5 text-start hover:bg-[var(--wash)]"
                    >
                      <span
                        aria-hidden
                        className={`size-1.5 shrink-0 rounded-full ${live ? "bg-[var(--brand)]" : "bg-[var(--wash)]"}`}
                      />
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-[12px] font-semibold text-[var(--ink)]">{item.patientName}</span>
                        <span className="block truncate text-[12px] text-[var(--muted)]">
                          {item.doctorName} · {time12(item.time)}
                        </span>
                      </span>
                      <span className={`shrink-0 text-[12px] font-semibold ${live ? "text-[var(--brand)]" : "text-[var(--muted)]"}`}>
                        {live ? "في العيادة" : "في الانتظار"}
                      </span>
                    </button>
                  );
                })}
              </div>
            )}
          </section>

          {approvals.length > 0 ? (
            <section className="panel p-5">
              <div className="mb-3 flex items-center justify-between">
                <h2 className="text-[16.5px] font-bold text-[var(--ink)]">طلبات الموافقة</h2>
                <ToneBadge tone="amber">{approvals.length}</ToneBadge>
              </div>
              <div className="space-y-2">
                {approvals.map((item) => (
                  <div key={item.id} className="rounded-xl border border-[var(--amber-line)] bg-[#fffdf8] p-3">
                    <div className="flex items-center gap-2.5">
                      <Avatar name={item.patientName} size={32} />
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-[12px] font-bold text-[var(--ink-soft)]">{item.patientName}</p>
                        <p className="truncate text-[12px] text-[var(--muted)]">{item.doctorName} · {time12(item.time)}</p>
                      </div>
                      {item.hasObligation ? (
                        <span className="text-[12px] font-bold text-[var(--ink)]">{money(item.amountMinor)}</span>
                      ) : null}
                    </div>
                    <p className="mt-2 text-[12px] leading-5 text-[var(--muted)]">
                      الموافقة اليدوية لم تعد في المنتج: هذه الصفوف قديمة وتحتاج مراجعة من الاستقبال.
                    </p>
                  </div>
                ))}
              </div>
            </section>
          ) : null}

        </div>
      </div>
        </>
      )}

      {collectVisit ? (
        <RecordMoney
          visit={collectVisit}
          providerId={providerId ?? ""}
          onClose={() => setCollecting(null)}
          onDone={() => {
            setCollecting(null);
            reloadVisits();
          }}
        />
      ) : null}
      {selected === null ? null : (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onMove={reloadVisits}
          providerId={providerId}
          readOnly={!canTransition(profile)}
        />
      )}
    </div>
  );
}
