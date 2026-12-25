"use client";

import { Check, ChevronLeft, ChevronRight, Inbox, ListChecks, PhoneCall, PhoneOff, UserRound, X } from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { Empty, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { DayGrid } from "@/components/day-grid";
import { AppointmentDrawer } from "@/components/appointment-drawer";
import { canTransition } from "@/lib/permissions";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { cancelBooking, claimCall, confirmBooking } from "@/lib/centre";
import { dayLabel, money, time12 } from "@/lib/format";
import { worksCalls } from "@/lib/permissions";
import { callsCopy } from "@/lib/calls-copy";
import { shiftDay, todayInBranch } from "@/lib/days";
import { useDayVisits, type Visit } from "@/lib/visits";

const CONFIRMATION_LABEL: Record<Visit["confirmation"], string> = {
  booked: "لم يُتصل بعد",
  confirmed: "مؤكد",
  not_confirmed: "لم يتم التأكيد",
  cancelled: "ملغي",
};

const CONFIRMATION_TONE: Record<Visit["confirmation"], "gray" | "green" | "amber" | "coral"> = {
  booked: "gray",
  confirmed: "green",
  not_confirmed: "amber",
  cancelled: "coral",
};

type TabKey = "queue" | "all" | "mine";

/**
 * The day's calls.
 *
 * From 00:00 in the branch's own time, the day's bookings are the list, and each one is
 * a call: confirm, not confirmed, or cancel. Confirming and not-confirming record the
 * call and leave the slot exactly as it is; cancelling is the booking route's own cancel,
 * so the slot goes back to the platform the same way the patient's cancellation does.
 *
 * A call centre has more than one employee on the phones, so the day is three tabs:
 * **طلبات الحجز**, the shared queue of bookings nobody has taken; **كل الطلبات**, every
 * booking this employee may see with its state; and **قائمتي**, the calls he claimed. A
 * call is taken with استلام, and from that moment it leaves the shared queue for everyone
 * and belongs to one employee alone: a row a colleague claimed is never shown and never
 * counted, in any tab.
 */
export default function CallsPage() {
  const { providerId, profile, branchId } = useSession();
  const { toast } = useToast();
  // Two people read this screen on two different days. The call centre calls the people
  // coming next, so it opens on tomorrow; the desk works the day it is standing in, so
  // it opens on today - the day the visit actually happens. Neither is stored until the
  // person moves the day themselves, so the right one is chosen the moment the session
  // says who is looking.
  const today = todayInBranch();
  const [pickedDay, setPickedDay] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [tab, setTab] = useState<TabKey>("queue");
  const [selected, setSelected] = useState<Visit | null>(null);

  // The capabilities the list names are the API's own strings; the profile holds the
  // same set, so the check is a membership test rather than a typed capability call.
  const mayAct = profile !== null && worksCalls(profile);

  // Reception reads this screen and does not work it: one list, today's confirmed visits,
  // with the unconfirmed ones marked beside their state. It never sees the shared queue,
  // never sees an unclaimed visit, and has no button to press.
  const receptionView = !mayAct;

  const copy = callsCopy(receptionView);
  // The desk reads one day and one day only: the one it is standing in. Nothing on its
  // screen can move it, so nothing in the navigation state decides it either.
  const day = receptionView ? today : (pickedDay ?? shiftDay(today, 1));
  const setDay = setPickedDay;
  const { visits, state, staleSince, reload } = useDayVisits(providerId, day, branchId, true);

  // A link can open the screen on one tab (`?tab=mine`), which is how a manager points an
  // employee at his own list.
  useEffect(() => {
    const wanted = new URLSearchParams(window.location.search).get("tab");

    if (wanted === "queue" || wanted === "all" || wanted === "mine") setTab(wanted);
  }, []);

  // What this employee can see at all: the shared pool and his own calls. A row a
  // colleague claimed is not his to read, not his to count, and not his to act on.
  const visible = useMemo(() => {
    // The desk reads its own branch: a receptionist does not need to know which
    // patients the branch across town is expecting. A member who works the whole
    // centre picks the branch from the header, and picks one before reading this.
    const inBranch = (visit: Visit): boolean => branchId === "" || visit.branchId === branchId;

    return receptionView
      ? visits.filter((visit) => inBranch(visit) && (visit.confirmation === "confirmed" || visit.confirmation === "not_confirmed"))
      : visits.filter(inBranch);
  }, [visits, receptionView, branchId]);

  const queue = visible.filter((visit) => !visit.hasOwner && visit.confirmation === "booked");
  const mine = visible.filter((visit) => visit.claimedByMe);

  const tabs: { key: TabKey; label: string; count: number; icon: React.ReactNode }[] = receptionView
    ? [{ key: "all", label: "مؤكدة اليوم", count: visible.length, icon: <ListChecks size={13} /> }]
    : [
        { key: "queue", label: "طلبات الحجز", count: queue.length, icon: <Inbox size={13} /> },
        { key: "all", label: "كل الطلبات", count: visible.length, icon: <ListChecks size={13} /> },
        { key: "mine", label: "قائمتي", count: mine.length, icon: <UserRound size={13} /> },
      ];

  const rows = receptionView ? visible : tab === "queue" ? queue : tab === "mine" ? mine : visible;

  const take = async (visit: Visit) => {
    if (providerId === null) return;

    setBusy(visit.id);
    try {
      await claimCall(providerId, visit.id);
      toast("تم استلام المكالمة", `${visit.patientName} · ${visit.ref} — بقت في قائمتك`, "success");
      setTab("mine");
      reload();
    } catch {
      toast("لم تُستلم", "سبقك موظف آخر إلى هذا المريض. حُدِّثت القائمة.", "warning");
      reload();
    } finally {
      setBusy(null);
    }
  };

  const answer = async (visit: Visit, what: "confirmed" | "not_confirmed" | "cancel") => {
    if (providerId === null) return;

    setBusy(visit.id);
    try {
      if (what === "cancel") {
        await cancelBooking(visit.id, "أُلغي في مكالمة التأكيد");
        toast("أُلغي الحجز", `${visit.patientName} · ${visit.ref} — الوقت رجع للمنصة`, "success");
      } else {
        await confirmBooking(providerId, visit.id, what);
        toast(
          what === "confirmed" ? "تم التأكيد" : "لم يتم التأكيد",
          what === "confirmed"
            ? `${visit.patientName} · ${visit.ref}`
            : `${visit.patientName} · ${visit.ref} — الوقت يبقى محجوزًا`,
          "success",
        );
      }
      reload();
    } catch {
      toast("لم يُسجَّل", "تعذّر تنفيذ الإجراء. راجع صلاحية الحجز.", "warning");
      reload();
    } finally {
      setBusy(null);
    }
  };

  const empty = receptionView
    ? "لا زيارات مؤكدة في هذا اليوم. القائمة تُبنى من نتيجة المكالمات."
    : tab === "queue"
      ? "لا حجوزات في القائمة الآن: كل ما هو بانتظار الاتصال استلمه أحدهم."
      : tab === "mine"
        ? "لم تستلم أي مكالمة بعد. خُذ واحدة من طلبات الحجز."
        : "لا حجوزات في هذا اليوم داخل نطاقك.";

  return (
    <div className="page-enter">
      <PageHeader title={copy.title} />

      {/* This screen polls while it is open, so it is the one that can go stale under
          someone's hands: the queue it is reading was true at the time printed below. */}
      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="طلبات اليوم" />

      {/* The day being worked. Tomorrow is where the list opens, because a booking
          taken today is usually for tomorrow - but the call centre also chases the
          people who did not answer yesterday, so every day is one press away. The desk
          has no such list to work: its day is the day it is standing in, and nothing on
          its screen moves it. */}
      {receptionView ? (
        branchId === "" ? (
          <p className="mb-3 text-[12px] text-[var(--amber)]">لا فرع محدَّد، فالقائمة لا تعرف أي زيارة تعرض.</p>
        ) : null
      ) : (
      <div className="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2">
        <div className="inline-flex items-center gap-1">
          <button
            type="button"
            onClick={() => setDay(shiftDay(day, -1))}
            className="grid size-7 place-items-center text-[var(--muted)] hover:text-[var(--ink)]"
            aria-label="اليوم السابق"
          >
            <ChevronRight size={15} />
          </button>
          <input
            type="date"
            value={day}
            aria-label="تاريخ اليوم المعروض"
            onChange={(event) => {
              if (event.target.value !== "") setDay(event.target.value);
            }}
            className="bg-transparent px-1 text-[14px] font-semibold tabular-nums text-[var(--ink)] outline-none"
          />
          <button
            type="button"
            onClick={() => setDay(shiftDay(day, 1))}
            className="grid size-7 place-items-center text-[var(--muted)] hover:text-[var(--ink)]"
            aria-label="اليوم التالي"
          >
            <ChevronLeft size={15} />
          </button>
        </div>

        {[
          { key: "yesterday", label: "أمس", value: shiftDay(today, -1) },
          { key: "today", label: "اليوم", value: today },
          { key: "tomorrow", label: "غدًا", value: shiftDay(today, 1) },
        ].map((entry) => (
          <button
            key={entry.key}
            type="button"
            onClick={() => setDay(entry.value)}
            className={
              day === entry.value
                ? "text-[14px] font-semibold text-[var(--ink)] underline decoration-[var(--brand)] decoration-2 underline-offset-[7px]"
                : "text-[14px] text-[var(--muted)] hover:text-[var(--ink)]"
            }
          >
            {entry.label}
          </button>
        ))}

      </div>
      )}

      <div className="mb-4 flex flex-wrap items-center gap-5 border-b border-[var(--line)]">
        {receptionView ? (
          <span className="inline-flex items-center gap-1.5 pb-2 text-[14px] text-[var(--muted)]">
            <ListChecks size={16} />
            مؤكدة اليوم · {dayLabel(day)}
            <span className="tabular-nums font-semibold text-[var(--ink)]">{visible.length}</span>
          </span>
        ) : null}
        {receptionView ? null : tabs.map((entry) => (
          <button
            key={entry.key}
            type="button"
            onClick={() => setTab(entry.key)}
            className={
              tab === entry.key
                ? "inline-flex items-center gap-1.5 border-b-2 border-[var(--brand)] pb-2 text-[14px] font-semibold text-[var(--ink)]"
                : "inline-flex items-center gap-1.5 border-b-2 border-transparent pb-2 text-[14px] text-[var(--muted)] hover:text-[var(--ink)]"
            }
          >
            {entry.icon}
            {entry.label}
            <span
              className={
                tab === entry.key
                  ? "tabular-nums text-[12px] font-semibold"
                  : "tabular-nums text-[12px] text-[var(--muted)]"
              }
            >
              {entry.count}
            </span>
          </button>
        ))}
        {state === "error" ? <span className="ms-auto text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل القائمة</span> : null}
      </div>

      {rows.length === 0 ? (
        <Empty
          icon={<PhoneCall size={13} />}
          title={state === "loading" ? "جارٍ تحميل زيارات اليوم…" : empty}
          action={
            receptionView ? null : (
              <Link href="/app/book" className="text-[12px] font-semibold text-[var(--brand)] hover:underline">
                احجز موعدًا
              </Link>
            )
          }
        />
      ) : receptionView ? (
        // The desk reads the day as a timetable: it wants to see where the gaps are.
        <DayGrid doctors={[]} visits={rows} timezone="Africa/Cairo" now={-1} onVisit={(visit) => setSelected(visit)} />
      ) : (
        // The phone line reads a list of calls, in the order they will be made, with the
        // three answers it can give on the row itself: opening a sheet to find out that a
        // call was already taken is one click the caller does not have.
        <div>
          <div className="hidden items-center gap-3 border-b border-[var(--line)] pb-1.5 text-[12px] text-[var(--muted)] sm:flex">
            <span className="w-[64px] shrink-0">الوقت</span>
            <span className="min-w-0 flex-1">المريض</span>
            <span className="w-[96px] shrink-0">الحالة</span>
            <span className="w-[112px] shrink-0">المكالمة</span>
            <span className="w-[188px] shrink-0 text-end">إجراء</span>
          </div>
          {rows.map((visit) => {
            const heldByOther = visit.hasOwner && !visit.claimedByMe;
            // The row's own answer, not the state: a booking the desk took cannot be
            // confirmed over the phone, and the API says so per row.
            const openCall = visit.confirmation === "booked" && visit.status !== "cancelled";
            const canConfirm = typeof visit.can.confirm_booking === "boolean" ? visit.can.confirm_booking : openCall;
            const canNotConfirmed = typeof visit.can.not_confirmed === "boolean" ? visit.can.not_confirmed : openCall;
            // Two different questions: the flags say whether this person may ever decide
            // this booking, the state says whether it is still waiting for a decision.
            const open = openCall && (canConfirm || canNotConfirmed);

            return (
              <div key={visit.id} className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] py-1.5">
                <span className="w-[64px] shrink-0 whitespace-nowrap text-[14px] font-semibold tabular-nums text-[var(--ink)]">
                  {time12(visit.time)}
                </span>
                <button type="button" onClick={() => setSelected(visit)} className="min-w-0 flex-1 text-start">
                  <span className="block truncate text-[14px] text-[var(--ink)]">{visit.patientName}</span>
                  <span className="mt-0.5 block truncate text-[12px] text-[var(--muted)]">
                    {visit.patientPhone} · {visit.serviceName} · {visit.doctorName}
                  </span>
                </button>
                <span className="hidden w-[96px] shrink-0 text-[12px] text-[var(--muted)] sm:block">
                  {CONFIRMATION_LABEL[visit.confirmation]}
                </span>
                {/* Who holds the call: the fact a shared queue lives or dies by. */}
                <span className={`hidden w-[112px] shrink-0 truncate text-[12px] sm:block ${visit.claimedByMe ? "font-semibold text-[var(--ink)]" : "text-[var(--muted)]"}`}>
                  {visit.claimedByMe ? "في قائمتك" : heldByOther ? visit.ownerName || "موظف آخر" : "متاحة"}
                </span>
                <span className="flex w-[188px] shrink-0 items-center justify-end gap-2.5">
                  {!open ? (
                    <span className="text-[12px] text-[var(--muted)]">—</span>
                  ) : heldByOther ? (
                    <span className="truncate text-[12px] text-[var(--muted)]">مع {visit.ownerName || "موظف آخر"}</span>
                  ) : (
                    <>
                      {!visit.hasOwner ? (
                        <button
                          type="button"
                          onClick={() => void take(visit)}
                          disabled={busy === visit.id}
                          className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                        >
                          استلام
                        </button>
                      ) : null}
                      {canConfirm ? (
                        <button
                          type="button"
                          onClick={() => void answer(visit, "confirmed")}
                          disabled={busy === visit.id}
                          className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                        >
                          مؤكد
                        </button>
                      ) : null}
                      {canNotConfirmed ? (
                        <button
                          type="button"
                          onClick={() => void answer(visit, "not_confirmed")}
                          disabled={busy === visit.id}
                          className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                        >
                          لم يرد
                        </button>
                      ) : null}
                      <button
                        type="button"
                        onClick={() => void answer(visit, "cancel")}
                        disabled={busy === visit.id}
                        className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                      >
                        إلغاء
                      </button>
                    </>
                  )}
                </span>
              </div>
            );
          })}
        </div>
      )}

      {selected === null ? null : (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onMove={reload}
          providerId={providerId}
          readOnly={profile === null ? true : !canTransition(profile)}
        />
      )}
    </div>
  );
}
