"use client";

import { Check, ChevronLeft, ChevronRight, Inbox, ListChecks, PhoneCall, PhoneOff, UserRound, X } from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState, type ReactElement } from "react";
import { DataNotice } from "@/components/data-notice";
import { Empty, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { DayGrid } from "@/components/day-grid";
import { DayPicker } from "@/components/day-picker";
import { AppointmentDrawer } from "@/components/appointment-drawer";
import { canTransition } from "@/lib/permissions";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { cancelBooking, claimCall, confirmBooking } from "@/lib/centre";
import { dayLabel, money, time12 } from "@/lib/format";
import { worksCalls } from "@/lib/permissions";
import { callsCopy } from "@/lib/calls-copy";
import { shiftDay, todayInBranch } from "@/lib/days";
import { useCallWorklist, type Visit } from "@/lib/visits";
import { decideMove, moveTimes, useMoveRequests } from "@/lib/reschedule";
import {
  bookingHref,
  cancelFollowUp,
  claimFollowUp,
  telHref,
  useFollowUps,
  type FollowUp,
} from "@/lib/follow-ups";

const CONFIRMATION_LABEL: Record<Visit["confirmation"], string> = {
  booked: "لم يُتصل بعد",
  confirmed: "مؤكد",
  // A person at the desk, not a call: the queue says so rather than calling it a call.
  confirmed_in_person: "مؤكد في المركز",
  not_confirmed: "لم يتم التأكيد",
  cancelled: "ملغي",
};

const CONFIRMATION_TONE: Record<Visit["confirmation"], "gray" | "green" | "amber" | "coral"> = {
  booked: "gray",
  confirmed: "green",
  confirmed_in_person: "green",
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
  // The patients waiting on an answer about a new time. Answering is this screen's own
  // work: approving moves the visit and tells the patient the new time; rejecting leaves
  // their original time standing and says so.
  const moves = useMoveRequests(providerId, branchId);
  const [moving, setMoving] = useState<string | null>(null);

  const answerMove = async (requestId: string, decision: "approve" | "reject") => {
    if (providerId === null) return;

    setMoving(requestId);
    try {
      await decideMove(providerId, requestId, decision);
      toast(
        decision === "approve" ? "اتغيّر الموعد" : "مرفوض",
        decision === "approve" ? "الزيارة اتنقلت والمريض هيوصله الموعد الجديد." : "ميعاد المريض الأصلي زي ما هو.",
        "success",
      );
      moves.reload();
      reload();
    } catch {
      toast("لم يتغيّر", "تعذّر تنفيذ القرار. جرّب تاني.", "warning");
    } finally {
      setMoving(null);
    }
  };

  // The doctor's follow-up days, as the phone line works them: the doctor decided the day
  // inside his visit and it is not a booking, so somebody here has to ring the patient and
  // make the visit. The row stays until it is booked or dropped with a reason.
  const followUps = useFollowUps(providerId, branchId, "open");
  const [followUpBusy, setFollowUpBusy] = useState<string | null>(null);
  const [cancelling, setCancelling] = useState<string | null>(null);
  const [cancelReason, setCancelReason] = useState("");

  const dropFollowUp = async (id: string) => {
    if (providerId === null) return;

    // «تمام الالغاء بسبب»: the API refuses a cancellation with no reason, so the screen
    // asks for one before it sends anything.
    if (cancelReason.trim() === "") {
      toast("السبب مطلوب", "اكتب ليه المتابعة اتلغت.", "warning");

      return;
    }

    setFollowUpBusy(id);
    try {
      await cancelFollowUp(providerId, id, cancelReason.trim());
      toast("اتلغت", "المتابعة خرجت من الطابور والسبب محفوظ عليها.", "success");
      setCancelling(null);
      setCancelReason("");
      followUps.reload();
    } catch {
      toast("لم تتغيّر", "تعذّر إلغاء المتابعة. جرّب تاني.", "warning");
    } finally {
      setFollowUpBusy(null);
    }
  };
  // Two people read this screen on two different days. The call centre calls the people
  // coming next, so it opens on tomorrow; the desk works the day it is standing in, so
  // it opens on today - the day the visit actually happens. Neither is stored until the
  // person moves the day themselves, so the right one is chosen the moment the session
  // says who is looking.
  const today = todayInBranch();
  // One day at a time, and it opens on today: the queue used to stack every day that
  // still owed a call under the last one, which buried today's work under next month's.
  // The control is the one the appointments board already uses, so the two screens move
  // between days the same way.
  const [pickedDay, setPickedDay] = useState<string | null>(null);
  const day = pickedDay ?? today;
  const [busy, setBusy] = useState<string | null>(null);
  // The filter over one list: everything, the calls nobody holds, or one employee's load.
  // The screen opens on the calls nobody holds: that is the work waiting, and it is the
  // one list everybody on the phone line shares. «الكل» is gone - it was the same list
  // with the claimed rows left in, which is what the employee chips already answer.
  const [holder, setHolder] = useState<string>("free");
  const [selected, setSelected] = useState<Visit | null>(null);

  // The capabilities the list names are the API's own strings; the profile holds the
  // same set, so the check is a membership test rather than a typed capability call.
  const mayAct = profile !== null && worksCalls(profile);

  // Reception reads this screen and does not work it: no claim, no confirm, no buttons.
  // What it reads is the same list as the phone line's, because a booking waiting for a
  // call is waiting for it whoever is looking - narrowing the list by who opened the
  // screen is how a manager came to see an empty «تأكيد الحجز» while his own bookings
  // sat in it. Confirmed visits belong to «المواعيد المؤكدة», not here.
  const receptionView = !mayAct;

  const copy = callsCopy(receptionView);
  // The worklist is not a day: a call owed is owed whatever day the visit falls on. The
  // list is read by state - still waiting for the call - oldest first, and it empties as
  // the calls are made.
  const { visits, state, reload } = useCallWorklist(providerId, branchId);

  // A link can open the screen on one tab (`?tab=mine`), which is how a manager points an
  // employee at his own list.
  useEffect(() => {
    const wanted = new URLSearchParams(window.location.search).get("holder");

    if (wanted === "free" || wanted === "mine") setHolder(wanted);
    // A link that named «الكل» opens the manager on it; anybody else is opened on the
    // pool, because the chip they were linked to is not one their screen carries.
    if (wanted === "all" && manager) setHolder("all");
  }, []);

  // What this employee can see at all: the shared pool and his own calls. A row a
  // colleague claimed is not his to read, not his to count, and not his to act on.
  const visible = useMemo(() => {
    // The desk reads its own branch: a receptionist does not need to know which
    // patients the branch across town is expecting. A member who works the whole
    // centre picks the branch from the header, and picks one before reading this.
    const inBranch = (visit: Visit): boolean => branchId === "" || visit.branchId === branchId;

    // One list for everyone who may open the screen. The capability decides what a
    // reader may do to a row, never which rows exist: a booking still waiting for its
    // call is on this screen, and a confirmed one is on «المواعيد المؤكدة».
    return visits.filter(inBranch);
  }, [visits, receptionView, branchId]);

  const queue = visible.filter((visit) => !visit.hasOwner);
  const mine = visible.filter((visit) => visit.claimedByMe);

  // Whose calls the filters may name. A per-employee filter is the manager's: on the
  // phone line the three that matter are the pool, everything this employee may see, and
  // their own, and a chip carrying a colleague's name would offer a load they cannot read
  // - the API refuses that question outright. The manager reads every load, so the names
  // are his to sort by. The holder's name stays on every row either way: that is what
  // stops two people calling the same patient.
  const manager = profile !== null && profile.roles.includes("provider_supervisor");

  // The employees who actually hold a call in this list, by name, with their count: the
  // filters are made from the list rather than from the team, so no chip can be empty.
  const holders = useMemo(() => {
    if (!manager) return [];

    const byHolder = new Map<string, { id: string; name: string; count: number }>();

    for (const visit of visible) {
      if (!visit.hasOwner || visit.ownerName === "") continue;

      const current = byHolder.get(visit.ownerName);
      byHolder.set(visit.ownerName, {
        id: visit.ownerName,
        name: visit.ownerName,
        count: (current?.count ?? 0) + 1,
      });
    }

    // The manager's own calls are «قائمتي», not a second chip with his name on it.
    return [...byHolder.values()]
      .filter((entry) => entry.name !== (profile?.name ?? ""))
      .sort((left, right) => right.count - left.count);
  }, [visible, manager, profile]);

  // The chips speak for the day on screen. A number that counts the whole backlog over a
  // list drawn for one day is a number the reader cannot reconcile with the rows under it:
  // «بلا مستلم 2» above an empty day is not a backlog he can reach from here, it is a
  // claim about this list that this list does not support. So a chip counts this day's
  // rows, follow-ups included, and nothing else.
  const dayVisits = useMemo(() => visible.filter((visit) => visit.date === day), [visible, day]);
  const followUpsOfDay = useMemo(
    () => followUps.followUps.filter((entry) => entry.dueOn === day),
    [followUps, day],
  );

  // One question per chip, asked of the day's rows: the pool, my own, or one employee's.
  const countFor = (key: string): number => {
    const holdsVisit = (visit: Visit): boolean => {
      if (key === "all") return true;
      if (key === "free") return !visit.hasOwner;
      if (key === "mine") return visit.claimedByMe;

      return visit.ownerName === key;
    };

    const holdsFollowUp = (entry: FollowUp): boolean => {
      if (key === "all") return true;
      if (key === "free") return entry.claimedByUserId === null;
      if (key === "mine") return entry.claimedByMe;

      return entry.claimedByName === key;
    };

    return dayVisits.filter(holdsVisit).length + followUpsOfDay.filter(holdsFollowUp).length;
  };

  // The chips themselves: the three the screen always carries, then a name per employee
  // who holds something in this list. The set comes from the whole list, not from the day,
  // so a name does not appear and vanish as the reader walks the calendar; its number is
  // the day's, so it reads 0 on a day that employee holds nothing.
  const chips = [
    ...(manager ? [{ key: "all", label: "الكل" }] : []),
    { key: "free", label: "بلا مستلم" },
    { key: "mine", label: "قائمتي" },
    ...holders.map((entry) => ({ key: entry.id, label: entry.name })),
  ].map((entry) => ({ ...entry, count: countFor(entry.key) }));

  const rowsOfDay = (
    holder === "all"
      ? visible
      : holder === "mine"
        ? mine
        : holder === "free"
          ? queue
          : visible.filter((visit) => visit.ownerName === holder)
  ).filter((visit) => visit.date === day);

  // A call owed is owed for a day, and the queue now holds days other than this one: the
  // reader's timetable is drawn per day, so a booking for January is never laid on this
  // morning's grid as if it were happening now.
  const dayGroups = useMemo(() => {
    const byDay = new Map<string, Visit[]>();

    for (const visit of rowsOfDay) {
      const held = byDay.get(visit.date);

      if (held === undefined) byDay.set(visit.date, [visit]);
      else held.push(visit);
    }

    // The days run oldest first and the calls inside a day run by the clock: the desk
    // works the list from the top, so the next person to ring is the next row down.
    return [...byDay.entries()]
      .sort((left, right) => left[0].localeCompare(right[0]))
      .map(([date, visits]) => ({
        date,
        visits: [...visits].sort((left, right) => left.time.localeCompare(right.time)),
      }));
  }, [rowsOfDay]);

  // A follow-up is owed for a day, so it belongs to that day's view and to no other, and
  // it answers the same chips the bookings do: the pool, my list, or one employee's.
  const dayFollowUps = followUps.followUps
    .filter((entry) => entry.dueOn === day)
    .filter((entry) => {
      const mine = entry.claimedByMe;

      if (holder === "all") return true;
      if (holder === "mine") return mine;
      if (holder === "free") return entry.claimedByUserId === null;

      return entry.claimedByName === holder;
    });

  // One queue, two kinds of row. A follow-up is a booking request the doctor made at the
  // end of a visit: it arrives here like any other row, carries a «متابعة» tag, and leaves
  // the queue as a visit or as a cancellation. Nothing about it is worked differently.
  const queueGroups = useMemo(() => {
    type QueueRow =
      | { kind: "visit"; date: string; time: string; visit: Visit }
      | { kind: "followUp"; date: string; time: string; followUp: FollowUp };

    const merged: QueueRow[] = [
      ...rowsOfDay.map((visit) => ({ kind: "visit" as const, date: visit.date, time: visit.time, visit })),
      ...dayFollowUps.map((followUp) => ({
        kind: "followUp" as const,
        // A follow-up is owed for a day, not a time: it opens its day.
        date: followUp.dueOn,
        time: "00:00",
        followUp,
      })),
    ].sort((left, right) => `${left.date} ${left.time}`.localeCompare(`${right.date} ${right.time}`));

    const byDay = new Map<string, QueueRow[]>();

    for (const row of merged) {
      const held = byDay.get(row.date);

      if (held === undefined) byDay.set(row.date, [row]);
      else held.push(row);
    }

    return [...byDay.entries()]
      .sort((left, right) => left[0].localeCompare(right[0]))
      .map(([date, entries]) => ({ date, entries }));
  }, [rowsOfDay, dayFollowUps]);

  // A follow-up row: the same list, the same day headings, the same first stage a fresh
  // booking shows. The tag is the only thing that says where it came from - the doctor set
  // the day at the end of a visit, and from here on it is worked like any other row.
  const takeFollowUp = async (followUp: FollowUp): Promise<void> => {
    if (providerId === null) return;

    setFollowUpBusy(followUp.id);
    try {
      await claimFollowUp(providerId, followUp.id);
      toast("تم استلام المتابعة", `${followUp.patientName} — بقت في قائمتك`, "success");
      // The row just taken is the one being worked next: the screen moves to the list it
      // landed on, so it does not vanish from under the person who took it.
      setHolder("mine");
      followUps.reload();
    } catch {
      toast("لم تُستلم", "سبقك موظف آخر إلى هذه المتابعة. حُدِّثت القائمة.", "warning");
      followUps.reload();
    } finally {
      setFollowUpBusy(null);
    }
  };

  const followUpRow = (followUp: FollowUp): ReactElement => {
    const phone = telHref(followUp.patientPhone);
    const heldByOther = followUp.claimedByUserId !== null && !followUp.claimedByMe;

    return (
      <div key={followUp.id} className="flex min-h-11 flex-wrap items-center gap-3 border-b border-[var(--line-soft)] py-1.5">
        {/* The hour column, and why this row has none: a follow-up is owed for a day, not
            a time, so it opens the day. The row sorts on 00:00 (`queueGroups`) and this is
            the reader being told what that means - it is a fact about the clock, not about
            the call, which is why the stage («لم يُتصل بعد») stays in its own column. */}
        <span className="w-[72px] shrink-0 whitespace-nowrap text-[12px] leading-4 text-[var(--muted)]">بلا وقت</span>
        <span className="min-w-0 flex-1">
          <span className="flex min-w-0 items-center gap-1.5">
            <span className="truncate text-[14px] font-semibold text-[var(--ink)]">{followUp.patientName}</span>
            <span className="shrink-0 rounded-[3px] bg-[var(--wash)] px-1 py-px text-[11px] font-semibold text-[var(--muted-strong)]">
              متابعة
            </span>
          </span>
          <span className="block truncate text-[12px] text-[var(--muted)]">
            {phone === null ? null : (
              <a href={phone} dir="ltr" className="tabular-nums text-[var(--brand)] hover:underline">
                {followUp.patientPhone}
              </a>
            )}
            {phone === null ? "" : " · "}د. {followUp.doctorName}
          </span>
          {followUp.note === null ? null : (
            <span className="block truncate text-[12px] text-[var(--muted-light)]">{followUp.note}</span>
          )}
        </span>
        {/* The queue's own first stage, in the queue's own words: the word a booking
            nobody has rung yet carries. The tag above is what says it is a follow-up. */}
        <span className="hidden w-[96px] shrink-0 text-[12px] text-[var(--muted)] sm:block">
          {CONFIRMATION_LABEL.booked}
        </span>
        {/* Who holds the row: the same fact the booking rows above carry, in the same
            words. A follow-up nobody has taken is in the pool like any other call. */}
        <span className={`hidden w-[112px] shrink-0 truncate text-[12px] sm:block ${followUp.claimedByMe ? "font-semibold text-[var(--ink)]" : "text-[var(--muted)]"}`}>
          {followUp.claimedByMe ? "في قائمتك" : heldByOther ? followUp.claimedByName || "موظف آخر" : "متاحة"}
        </span>
        <span className="flex w-[188px] shrink-0 items-center justify-end gap-2.5">
          {heldByOther ? (
            <span className="truncate text-[12px] text-[var(--muted)]">مع {followUp.claimedByName || "موظف آخر"}</span>
          ) : !followUp.claimedByMe ? (
            // The queue's own answer, exactly as it is for a booking: استلام first.
            <button
              type="button"
              disabled={followUpBusy === followUp.id}
              onClick={() => void takeFollowUp(followUp)}
              className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
            >
              استلام
            </button>
          ) : (
            <>
              {/* Confirming a follow-up is the ordinary booking flow: the employee picks
                  the time with the patient on the call, and the visit it makes answers
                  this row. */}
              <Link
                href={bookingHref(followUp)}
                className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
              >
                تأكيد
              </Link>
              <button
                type="button"
                disabled={followUpBusy === followUp.id}
                onClick={() => {
                  setCancelling(cancelling === followUp.id ? null : followUp.id);
                  setCancelReason("");
                }}
                className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
              >
                إلغاء
              </button>
            </>
          )}
        </span>
        {cancelling !== followUp.id ? null : (
          <div className="flex w-full flex-wrap items-center gap-2 pb-1">
            <input
              value={cancelReason}
              onChange={(event) => setCancelReason(event.target.value)}
              placeholder="ليه المتابعة اتلغت؟"
              className="min-h-9 min-w-48 flex-1 border border-[var(--line)] bg-[var(--surface)] px-2 text-[13px] text-[var(--ink)]"
            />
            <button
              type="button"
              disabled={followUpBusy === followUp.id}
              onClick={() => void dropFollowUp(followUp.id)}
              className="text-[12px] font-semibold text-[var(--coral)] hover:underline disabled:opacity-50"
            >
              تأكيد الإلغاء
            </button>
          </div>
        )}
      </div>
    );
  };

  const take = async (visit: Visit) => {
    if (providerId === null) return;

    setBusy(visit.id);
    try {
      await claimCall(providerId, visit.id);
      toast("تم استلام المكالمة", `${visit.patientName} · ${visit.ref} — بقت في قائمتك`, "success");
      // The call just taken is the one being worked next: the screen moves to the list it
      // landed on, so the row does not vanish from under the person who took it.
      setHolder("mine");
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
          what === "confirmed" ? "تم التأكيد" : "أُلغي الحجز — لم يرد",
          what === "confirmed"
            ? `${visit.patientName} · ${visit.ref}`
            : `${visit.patientName} · ${visit.ref} — الوقت رجع للمنصة`,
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

  const empty = "لا حجوزات بانتظار المكالمة الآن: كل ما كان في القائمة اتصل به أحدهم.";

  return (
    <div className="page-enter">
      <PageHeader title={copy.title} />

      {/* This screen polls while it is open, so it is the one that can go stale under
          someone's hands: the queue it is reading was true at the time printed below. */}
      <DataNotice state={state} onRetry={reload} what="مكالمات التأكيد" />

      {/* A patient asking for another time is work for this desk, not for a screen of its
          own: it sits above the calls, and it disappears when nobody is waiting. The visit
          has not moved while it is here - «موافق» is what moves it. */}
      {moves.requests.length === 0 ? null : (
        <section className="mb-5 border border-[var(--line)] bg-[var(--surface)] px-3 py-2">
          <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-[13px] font-semibold text-[var(--ink)]">طلبات تغيير الموعد</h2>
            <span className="text-[12px] text-[var(--muted)]">الزيارة ما اتحركتش لحد ما توافق</span>
          </div>
          {moves.requests.map((request) => {
            const times = moveTimes(request);

            return (
              <div key={request.id} className="flex min-h-11 flex-wrap items-center gap-3 border-t border-[var(--line-soft)] py-1.5">
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[14px] font-semibold text-[var(--ink)]">{request.patientName}</span>
                  <span className="block truncate text-[12px] text-[var(--muted)]" dir="ltr">
                    {request.patientPhone ?? ""}
                    {request.reference === null ? "" : ` · ${request.reference}`}
                  </span>
                </span>
                <span className="text-[12px] text-[var(--muted)]">
                  من <span className="tabular-nums text-[var(--ink)]" dir="ltr">{times.from}</span> إلى{" "}
                  <span className="tabular-nums text-[var(--ink)]" dir="ltr">{times.to}</span>
                </span>
                <span className="ms-auto flex items-center gap-3">
                  <button
                    type="button"
                    disabled={moving === request.id}
                    onClick={() => void answerMove(request.id, "approve")}
                    className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--brand)] hover:underline disabled:opacity-50"
                  >
                    <Check size={12} /> موافق
                  </button>
                  <button
                    type="button"
                    disabled={moving === request.id}
                    onClick={() => void answerMove(request.id, "reject")}
                    className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-50"
                  >
                    <X size={12} /> مرفوض
                  </button>
                </span>
              </div>
            );
          })}
        </section>
      )}

      {/* The day sits above the lists, not inside one of them: it is the same day for
          «بلا مستلم» and for «قائمتي», and a control under the tabs reads as belonging to
          whichever tab is open. It stays put while a long day scrolls. */}
      <div className="sticky top-[53px] z-20 mb-3 flex flex-wrap items-center gap-2 border-b border-[var(--line)] bg-[var(--bg)] py-2">
        <button
          type="button"
          onClick={() => setPickedDay(shiftDay(day, -1))}
          aria-label="اليوم السابق"
          className="rounded-[4px] border border-[var(--line-strong)] px-2 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
        >
          ‹
        </button>
        <p className="text-[14px] font-semibold tabular-nums text-[var(--ink)]">{dayLabel(day)}</p>
        <button
          type="button"
          onClick={() => setPickedDay(shiftDay(day, 1))}
          aria-label="اليوم التالي"
          className="rounded-[4px] border border-[var(--line-strong)] px-2 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
        >
          ›
        </button>
        {day === today ? null : (
          <button
            type="button"
            onClick={() => setPickedDay(null)}
            className="rounded-[4px] px-2 py-1 text-[12px] font-semibold text-[var(--brand)] hover:bg-[var(--wash)]"
          >
            اليوم
          </button>
        )}
        <span className="text-[12px] text-[var(--muted)] tabular-nums">
          {rowsOfDay.length + dayFollowUps.length === 1 ? "صف واحد" : `${rowsOfDay.length + dayFollowUps.length} صفوف`}
        </span>
        <span className="ms-auto">
          <DayPicker day={day} onChange={setPickedDay} />
        </span>
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-5 border-b border-[var(--line)]">
        {/* One list, told apart by who holds the call: the free queue, everyone, and a
            chip per employee who actually holds something - a filter that offers ten
            names and empties the screen for nine of them is noise. «الكل» is the
            manager's: it keeps the calls colleagues already hold, and seeing who is
            calling whom is his question; the phone line works the pool and its own. */}
        {chips.map((entry) => (
          <button
            key={entry.key}
            type="button"
            onClick={() => setHolder(entry.key)}
            aria-pressed={holder === entry.key}
            className={
              holder === entry.key
                ? "inline-flex items-center gap-1.5 border-b-2 border-[var(--brand)] pb-2 text-[14px] font-semibold text-[var(--ink)]"
                : "inline-flex items-center gap-1.5 pb-2 text-[14px] text-[var(--muted)] hover:text-[var(--ink)]"
            }
          >
            {entry.label}
            <span className="tabular-nums text-[12px]">{entry.count}</span>
          </button>
        ))}
        {state === "error" ? <span className="ms-auto text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل القائمة</span> : null}
      </div>


      {rowsOfDay.length === 0 && dayFollowUps.length === 0 ? (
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
        // The desk reads the day as a timetable: it wants to see where the gaps are. One
        // grid per day, oldest first, each under its own day, because the queue carries
        // every booking still waiting for its call and not only today's.
        <div className="space-y-6">
          {dayGroups.map((group) => (
            <section key={group.date}>
              <DayGrid doctors={[]} visits={group.visits} timezone="Africa/Cairo" now={-1} onVisit={(visit) => setSelected(visit)} />
            </section>
          ))}
        </div>
      ) : (
        // The phone line reads a list of calls, in the order they will be made, with the
        // three answers it can give on the row itself: opening a sheet to find out that a
        // call was already taken is one click the caller does not have.
        <div>
          <div className="hidden items-center gap-3 border-b border-[var(--line)] pb-1.5 text-[12px] text-[var(--muted)] sm:flex">
            <span className="w-[72px] shrink-0">الوقت</span>
            <span className="min-w-0 flex-1">المريض</span>
            <span className="w-[96px] shrink-0">الحالة</span>
            <span className="w-[112px] shrink-0">المكالمة</span>
            <span className="w-[188px] shrink-0 text-end">إجراء</span>
          </div>
          {queueGroups.map((group) => (
            <section key={group.date}>
              {/* The day is the section: every booking under its own heading, with how
                  many calls it holds, so a reader knows where one day ends and the next
                  begins without reading the dates off every row. A day with nothing in
                  it is not drawn at all - the list is built from the rows. */}
              {group.entries.map((entry) => {
                if (entry.kind === "followUp") return followUpRow(entry.followUp);
                const visit = entry.visit;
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
                    <span className="w-[72px] shrink-0 whitespace-nowrap text-[14px] font-semibold tabular-nums text-[var(--ink)]">
                      {time12(visit.time)}
                      {/* A call owed for another day says which day: the worklist is not a
                          day, and two rows reading «٠٩:٠٠» for today and tomorrow are the
                          same row to a person reading quickly. */}
                      {visit.date === today ? null : (
                        <span className="block text-[11px] font-normal text-[var(--muted)]">{dayLabel(visit.date)}</span>
                      )}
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
                      ) : holder !== "mine" ? (
                        // The queue's own answer is one button: استلام. The three decisions
                        // belong to the employee holding the call, and he holds it in
                        // «قائمتي» - a row that could be confirmed from «الكل» is a call
                        // answered without ever being taken.
                        !visit.hasOwner ? (
                          <button
                            type="button"
                            onClick={() => void take(visit)}
                            disabled={busy === visit.id}
                            className="whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                          >
                            استلام
                          </button>
                        ) : (
                          <span className="text-[12px] text-[var(--muted)]">في قائمتك</span>
                        )
                      ) : (
                        <>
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
            </section>
          ))}
        </div>
      )}

      {selected === null ? null : (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onMove={reload}
          providerId={providerId}
          readOnly={profile === null ? true : !canTransition(profile)}
          offersCheckIn={false}
        />
      )}
    </div>
  );
}
