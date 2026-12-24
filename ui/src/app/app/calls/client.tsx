"use client";

import { CalendarDays, Check, ChevronLeft, ChevronRight, Inbox, ListChecks, PhoneCall, PhoneOff, UserRound, X } from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { Empty, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { cancelBooking, claimCall, confirmBooking } from "@/lib/centre";
import { dayLabel, money, time12 } from "@/lib/format";
import { CALL_CLAIM_CAPABILITIES } from "@/lib/permissions";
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

  // The capabilities the list names are the API's own strings; the profile holds the
  // same set, so the check is a membership test rather than a typed capability call.
  const mayAct = CALL_CLAIM_CAPABILITIES.some((one) => profile?.capabilities.includes(one) === true);

  // Reception reads this screen and does not work it: one list, today's confirmed visits,
  // with the unconfirmed ones marked beside their state. It never sees the shared queue,
  // never sees an unclaimed visit, and has no button to press.
  const receptionView = !mayAct;

  const copy = callsCopy(receptionView);
  // The desk reads one day and one day only: the one it is standing in. Nothing on its
  // screen can move it, so nothing in the navigation state decides it either.
  const day = receptionView ? today : (pickedDay ?? shiftDay(today, 1));
  const setDay = setPickedDay;
  const { visits, state, reload } = useDayVisits(providerId, day, branchId, true);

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
      : visits.filter((visit) => !visit.hasOwner || visit.claimedByMe);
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
      toast("لم يُسجَّل", "رفض الخادم الإجراء. راجع صلاحية الحجز.", "warning");
      reload();
    } finally {
      setBusy(null);
    }
  };

  const empty = receptionView
    ? "لا زيارات مؤكدة في هذا اليوم. القائمة تُبنى من نتيجة المكالمات."
    : tab === "queue"
      ? "لا حجوزات في الطابور الآن: كل ما هو بانتظار الاتصال استلمه أحدهم."
      : tab === "mine"
        ? "لم تستلم أي مكالمة بعد. خُذ واحدة من طلبات الحجز."
        : "لا حجوزات في هذا اليوم داخل نطاقك.";

  return (
    <div className="page-enter">
      <PageHeader eyebrow={copy.eyebrow} title={copy.title} subtitle={copy.subtitle} />

      {/* The day being worked. Tomorrow is where the list opens, because a booking
          taken today is usually for tomorrow - but the call centre also chases the
          people who did not answer yesterday, so every day is one press away. The desk
          has no such list to work: its day is the day it is standing in, and nothing on
          its screen moves it. */}
      {receptionView ? (
        branchId === "" ? (
          <p className="mb-3 text-[11.5px] font-semibold text-[#b8791a]">اختر فرعًا من الأعلى لعرض زياراته المؤكدة.</p>
        ) : null
      ) : (
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <div className="inline-flex items-center gap-1 rounded-xl border border-[#e6ebe6] bg-white p-1">
          <button
            type="button"
            onClick={() => setDay(shiftDay(day, -1))}
            className="grid size-8 place-items-center rounded-lg text-[#5c6a64] hover:bg-[#f0f4f0]"
            aria-label="اليوم السابق"
          >
            <ChevronRight size={15} />
          </button>
          <span className="flex items-center gap-1.5 px-2 text-[12.5px] font-bold text-[#0b2321]">
            <CalendarDays size={13} className="text-[#8b9690]" />
            {dayLabel(day)}
          </span>
          <button
            type="button"
            onClick={() => setDay(shiftDay(day, 1))}
            className="grid size-8 place-items-center rounded-lg text-[#5c6a64] hover:bg-[#f0f4f0]"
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
                ? "rounded-xl bg-[var(--brand)] px-3 py-2 text-[12px] font-semibold text-white"
                : "rounded-xl border border-[#e6ebe6] bg-white px-3 py-2 text-[12px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
            }
          >
            {entry.label}
          </button>
        ))}

        <label className="inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-2.5 py-1.5 text-[11.5px] font-semibold text-[#5c6a64]">
          تاريخ
          <input
            type="date"
            value={day}
            onChange={(event) => {
              if (event.target.value !== "") setDay(event.target.value);
            }}
            className="bg-transparent text-[11.5px] font-semibold text-[#0b2321] outline-none"
          />
        </label>
      </div>
      )}

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {receptionView ? (
          <span className="inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64]">
            <ListChecks size={13} />
            مؤكدة اليوم · {dayLabel(day)}
            <span className="rounded-md bg-[var(--brand-soft)] px-1.5 text-[11px] font-bold text-[var(--brand)]">{visible.length}</span>
            <span className="text-[10.5px] font-normal text-[#8b9690]">تتحدّث تلقائيًا</span>
          </span>
        ) : null}
        {receptionView ? null : tabs.map((entry) => (
          <button
            key={entry.key}
            type="button"
            onClick={() => setTab(entry.key)}
            className={
              tab === entry.key
                ? "inline-flex items-center gap-1.5 rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white"
                : "inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
            }
          >
            {entry.icon}
            {entry.label}
            <span
              className={
                tab === entry.key
                  ? "rounded-md bg-white/20 px-1.5 text-[11px] font-bold"
                  : "rounded-md bg-[var(--brand-soft)] px-1.5 text-[11px] font-bold text-[var(--brand)]"
              }
            >
              {entry.count}
            </span>
          </button>
        ))}
        {state === "error" ? <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">تعذّر تحميل القائمة</span> : null}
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
      ) : (
      <div className="panel p-3">
        <div className="space-y-2">
            {rows.map((visit) => (
              <div key={visit.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="flex flex-wrap items-center gap-2">
                  <div className="min-w-0 flex-1">
                    <p className="text-[13.5px] font-bold text-[#0b2321] sm:truncate">{visit.patientName}</p>
                    <p className="text-[11px] leading-5 text-[#8b9690] sm:truncate">
                      {visit.serviceName} · {visit.doctorName} · {time12(visit.time)} ·{" "}
                      <span dir="ltr">{visit.patientPhone}</span>
                    </p>
                  </div>
                  <ToneBadge tone="gray">{visit.ref}</ToneBadge>
                  {receptionView ? <StatusBadge status={visit.status} confirmation={visit.confirmation} /> : null}
                  <ToneBadge tone={CONFIRMATION_TONE[visit.confirmation]} dot>
                    {CONFIRMATION_LABEL[visit.confirmation]}
                  </ToneBadge>
                  {/* A price is a price the visit owes: a visit the ledger holds no
                      obligation for has no amount to show, and saying one would invent a
                      charge nobody billed. */}
                  {visit.hasObligation ? (
                    <span className="text-[11.5px] font-bold text-[#77837d]">{money(visit.amountMinor, visit.currency)}</span>
                  ) : (
                    <span className="rounded-md bg-[#f1f4f1] px-1.5 py-0.5 text-[10px] font-semibold text-[#8b9690]">
                      بلا استحقاق
                    </span>
                  )}
                </div>

                <div className="mt-2.5 flex flex-wrap gap-1.5 border-t border-[#eef2ee] pt-2.5">
                  {receptionView ? (
                    <span className="text-[10.5px] text-[#8b9690]">
                      {visit.confirmation === "not_confirmed"
                        ? "لم يتم التأكيد في المكالمة — إن لم يحضر في وقته يُسجَّل عدم حضور عادي."
                        : "مؤكد في المكالمة."}
                    </span>
                  ) : visit.claimedByMe ? (
                    <>
                      <button
                        type="button"
                        disabled={busy === visit.id || visit.confirmation !== "booked"}
                        onClick={() => void answer(visit, "confirmed")}
                        className="inline-flex items-center gap-1 rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-40"
                      >
                        <Check size={11} />
                        تأكيد الحجز
                      </button>
                      <button
                        type="button"
                        disabled={busy === visit.id || visit.confirmation !== "booked"}
                        onClick={() => void answer(visit, "not_confirmed")}
                        className="inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#b8791a] hover:bg-[#fdf8ee] disabled:opacity-40"
                      >
                        <PhoneOff size={11} />
                        لم يتم التأكيد
                      </button>
                      <button
                        type="button"
                        disabled={busy === visit.id || visit.confirmation === "cancelled"}
                        onClick={() => void answer(visit, "cancel")}
                        className="inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee] disabled:opacity-40"
                      >
                        <X size={11} />
                        إلغاء الحجز
                      </button>
                    </>
                  ) : !visit.hasOwner && mayAct ? (
                    <button
                      type="button"
                      disabled={busy === visit.id}
                      onClick={() => void take(visit)}
                      className="inline-flex items-center gap-1 rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-40"
                    >
                      <PhoneCall size={11} />
                      استلام المكالمة
                    </button>
                  ) : (
                    <span className="text-[10.5px] text-[#8b9690]">
                      {visit.hasOwner ? "مستلمة عند موظف آخر" : "تحتاج صلاحية الحجز لاستلام المكالمة"}
                    </span>
                  )}
                </div>
              </div>
            ))}
        </div>
      </div>
      )}
    </div>
  );
}
