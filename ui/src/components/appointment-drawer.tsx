"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { CalendarClock, CalendarDays, Check, Clock3, MapPin, MessageCircle, Phone, Stethoscope, User2, UserCheck, X } from "lucide-react";
import { StatusBadge } from "@/components/ui";
import { InitialsAvatar } from "@/components/initials-avatar";
import { useSession } from "@/components/session";
import { RecordMoney } from "@/components/money";
import { STATUS_LABEL, dayHeading, dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { canCollectMoney } from "@/lib/permissions";
import { transition, useVisitById, type Visit } from "@/lib/visits";
import { BookingRefused, bookSlot, cancelBooking, claimCall, confirmBooking, confirmInPerson, releaseCall, rescheduleVisit, takeOverClaim, useCentre, useMarketCatalogue, useOfferingSlots } from "@/lib/centre";
import { addPlanItem, openPlan, PlanRefused, usePatientPlans, type PlanItem } from "@/lib/plans";
import { whatsappDigits, whatsappLink } from "@/lib/phone";
import { clockWords, confirmationMessage, noShowMessage, rescheduleMessage } from "@/lib/whatsapp.js";
import { refusalMessage } from "@/lib/validation";

/** Why a session could not be booked, in the operator's words. */
const SESSION_REFUSAL: Record<string, string> = {
  already_booked_that_day: "للمريض زيارة في هذا اليوم بالفعل. اختر يومًا آخر.",
  plan_item_full: "هذا البند استوفى عدد جلساته.",
  plan_item_not_for_this_patient: "هذا البند ليس من خطة هذا المريض.",
  service_needs_a_plan: "هذه الخدمة تُحجز كجلسة من خطة فقط.",
  slot_taken: "هذا الوقت محجوز. اختر وقتًا آخر.",
};

/**
 * Why the manager ended a visit the call centre had already confirmed.
 *
 * The four the owner named, and the API keeps the words as the history row's reason. The
 * free text is only for «أخرى»: a list of everything would be a list nobody reads.
 */
const CANCEL_CHOICES: { key: CancelChoice; label: string }[] = [
  { key: "patient", label: "طلب المريض" },
  { key: "doctor", label: "الطبيب" },
  { key: "mistake", label: "خطأ في الحجز" },
  { key: "other", label: "أخرى" },
];

type CancelChoice = "patient" | "doctor" | "mistake" | "other";

const CANCEL_REASONS: Record<Exclude<CancelChoice, "other">, string> = {
  patient: "طلب المريض",
  doctor: "الطبيب",
  mistake: "خطأ في الحجز",
};

const CONFIRMATION: Record<Visit["confirmation"], { label: string; note: string; tone: string }> = {
  booked: { label: "محجوز", note: "لم تُجرَ مكالمة التأكيد بعد.", tone: "#8a6524" },
  confirmed: { label: "مؤكد هاتفيًا", note: "المريض أكد حضوره في المكالمة.", tone: "var(--brand)" },
  confirmed_in_person: {
    label: "مؤكد في المركز",
    note: "سجّل الاستقبال حضوره في المركز. لم تُجرَ مكالمة.",
    tone: "var(--brand)",
  },
  not_confirmed: { label: "لم يتم التأكيد", note: "تمت المكالمة ولم يؤكد المريض حضوره.", tone: "#a8432f" },
  cancelled: { label: "أُلغي هاتفيًا", note: "المريض ألغى الموعد في المكالمة.", tone: "#a8432f" },
};

/** The hour and minute alone: the day is the row's own label above it. */
const hourOnly = (iso: string): string => {
  // A timestamp and a database datetime both reach here, and appending "Z" to one that
  // already carries it made an invalid date.
  const at = new Date(iso.includes("T") ? iso : `${iso.replace(" ", "T")}Z`);

  if (Number.isNaN(at.getTime())) return "";

  return new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(at);
};


/**
 * A slot's own clock, written the way the rest of the screen writes a time.
 *
 * A slot arrives as a timestamp, not as "HH:MM", so handing it straight to time12 read the
 * hours as NaN. The minutes are taken in the branch's own zone first.
 */
const slotTime12 = (iso: string): string => {
  const at = new Date(iso.includes("T") ? iso : `${iso.replace(" ", "T")}Z`);

  if (Number.isNaN(at.getTime())) return "";

  return time12(
    new Intl.DateTimeFormat("en-GB", {
      timeZone: "Africa/Cairo",
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
    }).format(at),
  );
};


/** The width a time needs: four or five characters plus the chip's own padding. */
const CHIP_MIN = 62;

const moveChip = (chosen: boolean): string =>
  `whitespace-nowrap rounded-[6px] border px-2.5 py-1.5 text-[12px] font-semibold transition-colors ${
    chosen
      ? "border-[var(--ink)] bg-[var(--ink)] text-white"
      : "border-[var(--line-strong)] bg-[var(--surface)] text-[var(--ink)] hover:border-[var(--ink)] hover:bg-[var(--wash)]"
  }`;

/** The branch's own clock, to the minute: a time that has gone is not offerable. */
const cairoNow = (): string => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).formatToParts(new Date());
  const get = (type: string): string => parts.find((part) => part.type === type)?.value ?? "00";

  return `${get("year")}-${get("month")}-${get("day")} ${get("hour")}:${get("minute")}`;
};

/** A slot's own minute on the branch's clock.
 *
 * The API writes slots in UTC and the visit's date and time are the branch's, so the two
 * are only comparable after the same conversion: without it the picker offers a time that
 * has already gone and never recognises the visit's own time.
 */
const slotStamp = (startsAt: string): string => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).formatToParts(new Date(startsAt.replace(" ", "T") + "Z"));
  const get = (type: string): string => parts.find((part) => part.type === type)?.value ?? "00";

  return `${get("year")}-${get("month")}-${get("day")} ${get("hour")}:${get("minute")}`;
};

/**
 * The message he sends from his own WhatsApp.
 *
 * Written from the visit itself and nothing else - who, where, which day, what time, which
 * doctor - because that is what the patient is being told. It arrives in the compose box as
 * a draft he can change, so it is short and plain rather than finished prose.
 */
/**
 * The message the owner approved, filled from this visit.
 *
 * `day` is the day line he wrote (weekday, then the date in Arabic numerals) and `hour24`
 * is the visit's own hour in the branch's timezone, because the sentence says the part of
 * the day rather than a clock face.
 */
/** A slot's instant, read as the branch's date and clock: the same shape a visit row has. */
const stampOf = (startsAt: string): { date: string; time: string } => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).formatToParts(new Date(startsAt.replace(" ", "T") + "Z"));
  const get = (type: string): string => parts.find((part) => part.type === type)?.value ?? "00";

  return { date: `${get("year")}-${get("month")}-${get("day")}`, time: `${get("hour")}:${get("minute")}` };
};

const whatsappMessage = (
  visit: Visit,
  centreName: string,
  branchPhone: string,
  movingHere = false,
): string => {
  // The row carries the branch's own date and clock, not a timestamp: the instant is
  // built from them so the weekday and the hour are the branch's, not the browser's.
  const starts = new Date(`${visit.date}T${visit.time.length === 5 ? `${visit.time}:00` : visit.time}`);
  // The message's clock is the console's clock: the same formatter the day list uses, read
  // once here so a half-past visit cannot print as a whole hour.
  const { clock, part } = clockWords(time12(visit.time));
  const hour = Number(
    new Intl.DateTimeFormat("en-GB", { hour: "2-digit", hour12: false, timeZone: visit.timezone }).format(starts),
  );

  // Which sentence this is depends on why the sheet offers to write one: a visit that
  // moved is told it moved, a patient who did not come is told that, and only a plain
  // confirmation reads as a confirmation.
  const write = visit.status === "no_show" ? noShowMessage : movingHere ? rescheduleMessage : confirmationMessage;

  return write({
    patientName: visit.patientName,
    centreName,
    // His line reads «الخميس ٥ فبراير»: the weekday, then the date, with no comma between
    // them - so the parts are joined rather than trusting the locale's punctuation.
    day: new Intl.DateTimeFormat("ar-EG", {
      weekday: "long",
      day: "numeric",
      month: "long",
      timeZone: visit.timezone,
    })
      .formatToParts(starts)
      .filter((part) => part.type !== "literal")
      .map((part) => part.value)
      .join(" "),
    clock,
    part,
    doctorName: visit.doctorName,
    serviceName: visit.serviceName,
    branchName: visit.branchName,
    priceMinor: visit.amountMinor,
    currencyWord: "جنيه",
    reference: visit.ref,
    branchPhone,
  });
};

/**
 * One visit, as a side sheet.
 *
 * It wears the same three bands as every dialog in the app: the reference stays at the
 * top, the actions stay at the bottom, and only the details scroll between them, so a
 * person never scrolls back up to see which visit this is or down to find the button that
 * moves it. Everything here is a field the row already carries - the branch's own date and
 * clock, the end time its duration makes, the confirmation the call centre recorded and
 * who owns that call, and the account the ledger says is open on the visit.
 */
export function AppointmentDrawer({
  appointment: appointmentProp,
  onClose,
  onMove,
  providerId,
  readOnly,
  offersCheckIn = true,
}: {
  appointment: Visit;
  onClose: () => void;
  onMove: () => void;
  providerId: string | null;
  readOnly: boolean;
  /**
   * Whether this surface offers the check-in.
   *
   * The phone line's drawer does not: arriving a patient is the desk's act, done in the
   * building, and a button for it in the middle of the confirmation call is a step the
   * person on the phone cannot take (owner, 2026-12-30).
   */
  offersCheckIn?: boolean;
}) {
  const [mounted, setMounted] = useState(false);
  // The sheet's own copy of the visit, read back from the API after a write. The list
  // behind it is refreshed too, but the sheet is showing a visit, not a row: its header,
  // its times and its log have to come from the visit as it is now, not from the copy
  // that was handed to it when it opened.
  const [reread, setReread] = useState(0);
  const fresh = useVisitById(providerId, reread === 0 ? null : appointmentProp.id, reread);
  const appointment = fresh.visit ?? appointmentProp;
  const rereadVisit = (): void => setReread((value) => value + 1);
  // A log row's own instant, in the visit's branch clock: the sheet says «٣٠ ديسمبر،
  // ١٠:٠٦ ص» and never a UTC time the desk has to convert in their head.
  const historyMoment = (at: string): string => {
    const instant = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(at) ? at : `${at.replace(" ", "T")}Z`);

    if (Number.isNaN(instant.getTime())) return at;

    return new Intl.DateTimeFormat("ar-EG", {
      timeZone: appointmentProp.timezone,
      day: "numeric",
      month: "short",
      hour: "numeric",
      minute: "2-digit",
    }).format(instant);
  };
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [reasonOpen, setReasonOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [calling, setCalling] = useState(false);
  // Giving the call back: the row returns to the queue everyone sees, so the list is
  // reloaded rather than patched here.
  const [releasing, setReleasing] = useState(false);
  // The manager's own cancel: closed until they open it, and its reason chosen there.
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cancelChoice, setCancelChoice] = useState<CancelChoice>("patient");
  const [cancelNote, setCancelNote] = useState("");
  const [cancelling, setCancelling] = useState(false);
  const [released, setReleased] = useState(false);
  // WhatsApp: composed here, opened there, and sent by his own thumb.
  const [waOpen, setWaOpen] = useState(false);
  const [waText, setWaText] = useState("");
  // Moving a visit: the picker is the same availability read the booking screen makes,
  // scoped to this visit's own doctor, service and branch.
  const [moving, setMoving] = useState(false);
  const [newSlotId, setNewSlotId] = useState<string | null>(null);
  const [moveBusy, setMoveBusy] = useState(false);
  const [moveFailure, setMoveFailure] = useState<string | null>(null);
  // Where the visit landed, once it has moved: the sheet stays open on it so the message
  // the patient is owed can be sent from the new time rather than the old one.
  const [movedTo, setMovedTo] = useState<{ date: string; time: string } | null>(null);
  // The plan this patient is on, and the item whose next session is being booked: the
  // doctor chooses a time and the visit is created as a session of that item.
  const [sessionItem, setSessionItem] = useState<PlanItem | null>(null);
  const [sessionBusy, setSessionBusy] = useState(false);
  const [sessionFailure, setSessionFailure] = useState<string | null>(null);
  // Starting the plan, and adding what it will take: the drawer is the only place a plan
  // begins, because it is the only place the doctor is looking at the patient he treated.
  const [planBusy, setPlanBusy] = useState(false);
  const [planFailure, setPlanFailure] = useState<string | null>(null);
  const [addingItem, setAddingItem] = useState(false);
  const [itemServiceId, setItemServiceId] = useState<string | null>(null);
  const [itemSessions, setItemSessions] = useState(1);
  const [itemBusy, setItemBusy] = useState(false);
  const [itemFailure, setItemFailure] = useState<string | null>(null);
  // The drawer itself needs the role: the medical-file link is the doctor's alone, and
  // the parent page's role does not reach inside this component.
  const { profile } = useSession();
  // The treatment plan is clinical work: it is opened and extended by the visit's doctor
  // and by nobody else, and the desk that books the visit is not shown it at all. The
  // patient's page is the desk's own record of the person, not the clinical file.
  const isDoctor = profile !== null && (profile.roles ?? []).includes("doctor");
  // The desk takes the money on the visit in front of it: the sheet opens from here, with
  // the visit's own price already in the box.
  const mayCollect = profile !== null && canCollectMoney(profile);
  const [collecting, setCollecting] = useState(false);
  const showsPlan = profile !== null && profile.post !== "reception";
  // The branch's own number goes on the message: the patient is told where to call, not
  // "the same number", and it is printed the way a local number is written.
  const { centre } = useCentre(providerId);
  const branchPhone = centre?.branches.find((one) => one.id === appointment.branchId)?.phone ?? "";

  const { offerings } = useMarketCatalogue(providerId);
  // The offering is the price of one service with one doctor at one branch; a visit is
  // pinned to the same three, so the picker cannot wander to another doctor.
  const offeringId = useMemo(() => {
    // A visit carries the offering it was booked on, which is exactly the row the
    // availability read wants: the price of that service with that doctor at that branch.
    // The doctor and branch are checked too, so a stale offering id cannot open times for
    // a different person's day.
    const row = offerings.find(
      (one) =>
        one.id === appointment.serviceId &&
        one.doctorId === appointment.doctorId &&
        one.branchId === appointment.branchId,
    );

    return row?.id ?? null;
  }, [offerings, appointment.serviceId, appointment.doctorId, appointment.branchId]);

  // The window the picker reads starts today, not at the visit's own day: a patient who
  // rings to come in earlier is the ordinary call, and a picker that opens on the day
  // they already hold can only push them back. The visit's own day stays inside the
  // window when it is further out than the fortnight.
  const today = useMemo(() => {
    // Today where the centre is, not where the browser is: the branch's own timezone is
    // what decides which times are still to come.
    const parts = new Intl.DateTimeFormat("en-CA", {
      timeZone: appointment.timezone,
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
    }).format(new Date());

    return parts;
  }, [appointment.timezone]);

  const from = today;
  const to = useMemo(() => {
    const start = new Date(`${today}T00:00:00Z`);
    start.setUTCDate(start.getUTCDate() + 13);

    const fortnight = start.toISOString().slice(0, 10);

    return appointment.date > fortnight ? appointment.date : fortnight;
  }, [today, appointment.date]);
  const { slots: moveSlots, state: moveSlotsState } = useOfferingSlots(moving ? offeringId : null, from, to);

  const { plans, reload: reloadPlans } = usePatientPlans(providerId, appointment.patientId ?? null);
  const plan = plans.find((one) => one.status === "active") ?? plans[0] ?? null;
  // The item's own service with this visit's doctor and branch: the offering whose grid
  // the picker reads, so a session cannot be booked on another doctor's day.
  // What an item of the plan can be: the services this visit's doctor sells at this
  // branch. One row per service, so a service priced twice does not appear twice.
  const planServices = useMemo(() => {
    const seen = new Set<string>();
    const rows: { serviceId: string; name: string; priceMinor: number | null }[] = [];

    for (const one of offerings) {
      if (one.doctorId !== appointment.doctorId) continue;
      if (appointment.branchId !== "" && one.branchId !== null && one.branchId !== appointment.branchId) continue;
      if (seen.has(one.serviceId)) continue;
      seen.add(one.serviceId);
      rows.push({ serviceId: one.serviceId, name: one.serviceName, priceMinor: one.priceMinor });
    }

    return rows;
  }, [offerings, appointment.doctorId, appointment.branchId]);

  const chosenService = planServices.find((one) => one.serviceId === itemServiceId) ?? null;

  const refusal = (error: unknown, fallback: string): string => {
    if (!(error instanceof PlanRefused)) return fallback;
    if (error.reason === "plan_not_found") return "الخطة غير موجودة.";
    if (error.reason === "plan_closed") return "الخطة مغلقة.";
    if (error.reason === "service_not_known") return "هذه الخدمة ليست من خدمات المركز.";

    return fallback;
  };

  const startThePlan = async (): Promise<void> => {
    if (providerId === null) return;
    setPlanBusy(true);
    setPlanFailure(null);
    try {
      await openPlan(providerId, appointment.patientId, appointment.doctorId, appointment.branchId);
      reloadPlans();
    } catch (error) {
      setPlanFailure(refusal(error, "تعذّر فتح الخطة."));
    } finally {
      setPlanBusy(false);
    }
  };

  const addTheItem = async (): Promise<void> => {
    if (providerId === null || plan === null || chosenService === null) return;
    setItemBusy(true);
    setItemFailure(null);
    try {
      await addPlanItem(providerId, plan.id, {
        providerServiceId: chosenService.serviceId,
        sessions: itemSessions,
        priceMinor: chosenService.priceMinor,
      });
      setAddingItem(false);
      setItemServiceId(null);
      setItemSessions(1);
      reloadPlans();
    } catch (error) {
      setItemFailure(refusal(error, "تعذّر إضافة البند."));
    } finally {
      setItemBusy(false);
    }
  };

  const sessionOfferingId = useMemo(() => {
    if (sessionItem === null) return null;
    const row = offerings.find(
      (one) =>
        one.serviceId === sessionItem.provider_service_id &&
        one.doctorId === appointment.doctorId &&
        one.branchId === appointment.branchId,
    );

    return row?.id ?? null;
  }, [offerings, sessionItem, appointment.doctorId, appointment.branchId]);
  const { slots: sessionSlots, state: sessionSlotsState } = useOfferingSlots(
    sessionItem === null ? null : sessionOfferingId,
    from,
    to,
  );

  const bookSession = async (slotId: string): Promise<void> => {
    if (providerId === null || sessionItem === null) return;
    setSessionBusy(true);
    setSessionFailure(null);
    try {
      await bookSlot(providerId, slotId, appointment.patientId, sessionItem.id);
      setSessionItem(null);
      // The counter is the API's, so the panel asks again: a session that was booked has
      // to read as one of the three without the operator reopening the visit.
      reloadPlans();
      onMove();
    } catch (error) {
      // The server writes a sentence for a person when it has one; when it sends only the
      // reason, the screen says it in its own words rather than printing the code.
      const spoken = error instanceof BookingRefused ? error.spoken : null;
      const reason = error instanceof BookingRefused ? error.reason : null;
      setSessionFailure(spoken ?? (reason === null ? null : SESSION_REFUSAL[reason] ?? null) ?? "تعذّر حجز الجلسة.");
    } finally {
      setSessionBusy(false);
    }
  };

  // The visit's own time is drawn so the operator can see what they are moving away
  // from, and it is never pressable: moving a visit to the time it already has is not a
  // move. Anything already past is not offered at all.
  const currentStamp = slotStamp(`${appointment.date} ${appointment.time}`);


  const moveDays = useMemo(() => {
    const now = cairoNow();
    const groups: { key: string; label: string; slots: { id: string; startsAt: string }[] }[] = [];

    for (const slot of [...moveSlots].sort((a, b) => a.startsAt.localeCompare(b.startsAt))) {
      const stamp = slotStamp(slot.startsAt);

      if (stamp <= now) continue;

      const key = stamp.slice(0, 10);
      const last = groups[groups.length - 1];

      if (last !== undefined && last.key === key) last.slots.push(slot);
      else groups.push({ key, label: dayHeading(key), slots: [slot] });
    }

    return groups;
  }, [moveSlots, currentStamp]);

  // The columns are the times themselves, in order, taken from every day on offer. A day
  // with no slot at a time leaves that cell empty rather than shifting the row, so a
  // glance down a column compares the same time across days.
  const moveColumns = useMemo(() => {
    const seen = new Set<string>();

    for (const group of moveDays) for (const slot of group.slots) seen.add(hourOnly(slot.startsAt));

    return [...seen].sort();
  }, [moveDays]);



  const move = async (): Promise<void> => {
    if (providerId === null || newSlotId === null) return;

    setMoveBusy(true);
    setMoveFailure(null);
    const answer = await rescheduleVisit(providerId, appointment.id, newSlotId);
    setMoveBusy(false);

    if (!answer.ok) {
      // A slot taken between opening the picker and pressing leaves the visit where it
      // was: the sentence says what happened, and nothing here pretends it moved.
      setMoveFailure(answer.message ?? "تعذّر نقل الموعد. حاول مرة أخرى.");
      return;
    }

    // The message to the patient is written after the move has committed and from the
    // time the visit now holds: a sentence that says «تم تغيير موعدك» and then names the
    // old time is worse than no sentence at all.
    const landed = moveSlots.find((slot) => slot.id === newSlotId) ?? null;
    setMovedTo(landed === null ? null : stampOf(landed.startsAt));
    setWaOpen(true);
    setWaText(
      landed === null
        ? ""
        : whatsappMessage(
            { ...appointment, date: stampOf(landed.startsAt).date, time: stampOf(landed.startsAt).time },
            centre?.nameAr ?? centre?.displayName ?? "",
            branchPhone,
            true,
          ),
    );
    onMove();
    rereadVisit();
  };

  // The sheet belongs to the window: inside a wrapper it would anchor to the wrapper, so
  // it is rendered into the document body. While it is open the page behind it stays put
  // and Escape closes it, exactly like the dialogs it sits beside.
  useEffect(() => setMounted(true), []);

  useEffect(() => {
    const handler = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };

    window.addEventListener("keydown", handler);
    document.body.style.overflow = "hidden";

    return () => {
      window.removeEventListener("keydown", handler);
      document.body.style.overflow = "";
    };
  }, [onClose]);

  const act = async (action: "check-in" | "start" | "complete" | "no-show"): Promise<void> => {
    if (providerId === null) return;

    setBusy(true);
    setFailure(null);
    const answer = await transition(providerId, appointment.id, action, action === "no-show" ? reason : undefined);
    setBusy(false);

    if (!answer.ok) {
      setFailure(answer.message ?? "تعذّر هذا الانتقال.");

      return;
    }

    onMove();
    onClose();
  };

  if (!mounted) return null;

  const confirmation = CONFIRMATION[appointment.confirmation];
  // The call centre's work is not an extra on this sheet: a visit sits محجوز until a
  // person rings and records what happened, and this is where that happens.
  // The capability is the whole answer. A role that used to imply it hid a real
  // permission gap once: the buttons were drawn and the API refused every press.
  const canCall = profile !== null && profile.capabilities.includes("booking");
  // The desk's work, the call centre's work and the doctor's work are three different
  // jobs, and a screen that draws all three for everyone makes the doctor the one person
  // who cannot do their own: starting a visit used to need the operations capability,
  // which a doctor does not hold. Each act is gated on what it belongs to.
  // Arriving a patient and recording a no-show are the desk's: the `operations` grant,
  // and the centre's owner beside it, exactly as the API's own rule answers
  // (`ProviderAccess::mayActOnBranch` lets a supervisor through every capability). A
  // member without it does not get the button on any screen, whatever a row's `can` map
  // says - a call centre that can press check-in is a button that answers 403.
  const canDesk =
    profile !== null &&
    (profile.capabilities.includes("operations") || profile.roles.includes("provider_supervisor"));
  const isOwner = profile !== null && profile.roles.includes("provider_supervisor");
  const isOwnVisit =
    profile !== null &&
    typeof profile.doctorProfileId === "string" &&
    profile.doctorProfileId !== "" &&
    profile.doctorProfileId === appointment.doctorId;
  // The owner may start and finish any visit - a clinic must not be unstartable because
  // one doctor is ill - but never silently: the sheet says whose visit it is.
  // The API already answers "may this person do this" on every row, and its answer is the
  // one that counts - it knows things the console does not, such as a visit that starts
  // only once the ledger says it is paid. The console renders that answer. The capability
  // checks above are the fallback for a row that carries no `can` yet.
  const allow = (action: string, fallback: boolean): boolean =>
    typeof appointment.can[action] === "boolean" ? appointment.can[action] === true : fallback;

  // The screen says whether this member's post carries the desk's or the money's powers.
  // The API answers per row, and its answer is the one that counts: the visit's own
  // doctor holds no `operations` grant and still starts and finishes his visit. So a
  // sheet is read-only only when the row offers this member nothing at all.
  const sheetReadOnly = readOnly && !Object.values(appointment.can ?? {}).some((one) => one === true);

  // The phone decision belongs to the bookings the phone line took. The API answers that
  // per row now (can.confirm_booking / can.not_confirmed, false for a booking the desk
  // took in person), so the console renders its answer instead of working it out from the
  // state. The state is only the fallback for a row that carries no `can` yet.
  const openCall = appointment.confirmation === "booked";
  const canConfirm = allow("confirm_booking", openCall);
  const canNotConfirmed = allow("not_confirmed", openCall);

  // The desk's own confirmation: the person is here, so no call is recorded. The API
  // answers it per row - the desk's grants (`booking`/`operations`), a live visit, and
  // not one already recorded in person.
  const canConfirmInPerson = allow("confirm_in_person", false);

  // The API answers this per row: the centre's manager, on any visit still cancellable.
  const canManagerCancel = allow("cancel_booking_manager", false);

  const canStart = isOwner || isOwnVisit;
  const standingIn = isOwner && !isOwnVisit;

  // The manager's cancel is the cancel that already exists, with the reason they chose:
  // the slot goes back to the doctor's week, the patient is told, one history row is
  // written, and the reference stays on the visit.
  const cancelVisit = async (): Promise<void> => {
    const reason = cancelChoice === "other" ? cancelNote.trim() : CANCEL_REASONS[cancelChoice];

    if (reason.length < 3) return;

    setCancelling(true);
    setFailure(null);

    try {
      await cancelBooking(appointment.id, reason);
      onMove();
      onClose();
    } catch (error) {
      setFailure(refusalMessage(error) ?? "تعذّر إلغاء الحجز. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setCancelling(false);
    }
  };

  const decide = async (what: "claim" | "confirmed" | "not_confirmed" | "cancel"): Promise<void> => {
    if (providerId === null) return;

    setCalling(true);
    setFailure(null);

    try {
      if (what === "claim") await claimCall(providerId, appointment.id);
      else if (what === "cancel") await cancelBooking(appointment.id, "أُلغي في مكالمة التأكيد");
      else await confirmBooking(providerId, appointment.id, what);

      onMove();
    } catch (error) {
      // The API's sentence is the one that says who holds the call, so it is shown as it
      // arrives rather than replaced by a generic line.
      setFailure(refusalMessage(error) ?? "تعذّر تسجيل المكالمة. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setCalling(false);
    }
  };

  // Recording that the person is here. It is not the call centre's answer: nothing is
  // claimed, nobody is called, and the row keeps the name of whoever pressed this.
  const confirmAtDesk = async (): Promise<void> => {
    if (providerId === null) return;

    setCalling(true);
    setFailure(null);

    try {
      await confirmInPerson(providerId, appointment.id);
      onMove();
    } catch (error) {
      setFailure(refusalMessage(error) ?? "تعذّر تسجيل التأكيد في المركز. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setCalling(false);
    }
  };

  // A claim held by someone else is not this person's to press: the sheet names the
  // holder and how long he has had it, and offers one action - the takeover - to whoever
  // manages the team. Everyone else sees the name and nothing to press.
  const heldByOther = appointment.hasOwner && !appointment.claimedByMe;
  const canStaff = profile !== null && profile.capabilities.includes("staff");
  const heldFor = ((): string | null => {
    if (appointment.claimedAt === null) return null;

    const taken = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(appointment.claimedAt) ? appointment.claimedAt : `${appointment.claimedAt.replace(" ", "T")}Z`);
    const minutes = Math.max(0, Math.round((Date.now() - taken.getTime()) / 60_000));

    if (minutes < 1) return "منذ لحظات";
    if (minutes < 60) return `منذ ${minutes} دقيقة`;

    const hours = Math.round(minutes / 60);

    return hours < 24 ? `منذ ${hours} ساعة` : `منذ ${Math.round(hours / 24)} يوم`;
  })();
  const owner = appointment.claimedByMe
    ? "أنت"
    : heldByOther
      ? `${appointment.ownerName === "" ? "موظف آخر" : appointment.ownerName}${heldFor === null ? "" : `، ${heldFor}`}`
      : "لم يُسند إلى أحد";

  // The in-person state has no call and no claim: the honest line is who recorded it and
  // how long ago, not who holds a call nobody made.
  const recordedAgo = ((): string | null => {
    if (appointment.recordedAt === null) return null;

    const at = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(appointment.recordedAt) ? appointment.recordedAt : `${appointment.recordedAt.replace(" ", "T")}Z`);
    const minutes = Math.max(0, Math.round((Date.now() - at.getTime()) / 60_000));

    if (minutes < 1) return "منذ لحظات";
    if (minutes < 60) return `منذ ${minutes} دقيقة`;

    const hours = Math.round(minutes / 60);

    return hours < 24 ? `منذ ${hours} ساعة` : `منذ ${Math.round(hours / 24)} يوم`;
  })();
  const recordedBy =
    appointment.confirmation === "confirmed_in_person"
      ? `${appointment.recordedByName === "" ? "موظف" : appointment.recordedByName}${recordedAgo === null ? "" : `، ${recordedAgo}`}`
      : owner;

  const takeOver = async (): Promise<void> => {
    if (providerId === null) return;

    setCalling(true);
    setFailure(null);
    try {
      await takeOverClaim(providerId, appointment.id);
      onMove();
    } catch (error) {
      setFailure(refusalMessage(error) ?? "تعذّر استلام المكالمة. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setCalling(false);
    }
  };
  const release = async (): Promise<void> => {
    if (providerId === null) return;

    setReleasing(true);
    setFailure(null);
    try {
      await releaseCall(providerId, appointment.id);
      setReleased(true);
      onMove();
    } catch (error) {
      setFailure(refusalMessage(error) ?? "تعذّر إفراج المكالمة. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setReleasing(false);
    }
  };

  // One coral action on the sheet. While the visit is still محجوز and this person can
  // call, that action is the call decision; the visit's own lifecycle waits its turn.
  const callFirst = canCall && appointment.confirmation === "booked";
  // Where the message belongs, per the owner: check-in does not need it, because the
  // patient is already in the building. It belongs to the visit nobody attended and to
  // the appointment that is being moved - the two moments a receptionist actually has
  // something to say to the patient. Elsewhere in the console the message stays put.
  const whatsappReady =
    appointment.status !== "cancelled" && whatsappDigits(appointment.patientPhone) !== null;
  const whatsappHere = whatsappReady && (appointment.status === "no_show" || moving);

  // The block itself, rendered only in the two states that own it.
  const whatsappBlock = whatsappHere ? (
    <>
                {whatsappReady && !waOpen ? (
                  <button
                    type="button"
                    onClick={() => {
                      setWaText(whatsappMessage(appointment, centre?.nameAr ?? centre?.displayName ?? "", branchPhone, moving));
                      setWaOpen(true);
                    }}
                    className="btn btn-ghost w-full gap-2"
                  >
                    <MessageCircle size={16} className="text-[#1f9d55]" strokeWidth={2.2} /> إرسال الموعد على واتساب
                  </button>
                ) : null}

                {waOpen ? (
                  <div className="border border-[var(--line)] bg-[var(--wash)] p-3">
                    <label className="label" htmlFor="wa-message">
                      رسالة واتساب
                    </label>
                    <textarea
                      id="wa-message"
                      className="input min-h-[96px] leading-6"
                      value={waText}
                      onChange={(event) => setWaText(event.target.value)}
                    />
                    <p className="mt-1.5 text-[12px] text-[var(--muted)]">
                      سيفتح واتساب على رقم المريض، وأنت من يضغط الإرسال. عدّل الرسالة كما تريد قبل ذلك.
                    </p>
                    <div className="mt-2 flex gap-2">
                      <a
                        href={whatsappLink(appointment.patientPhone, waText) ?? "#"}
                        target="_blank"
                        rel="noreferrer"
                        className="btn btn-ghost flex-1 gap-2 bg-[var(--surface)]"
                      >
                        <MessageCircle size={16} className="text-[#1f9d55]" strokeWidth={2.2} /> افتح واتساب
                      </a>
                      <button type="button" onClick={() => setWaOpen(false)} className="btn btn-ghost">
                        إلغاء
                      </button>
                    </div>
                  </div>
                ) : null}
    </>
  ) : null;

  return createPortal(
    <div className="fixed inset-0 z-[70]" role="dialog" aria-modal="true" aria-labelledby="appointment-sheet-title">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[var(--ink)]/45 backdrop-blur-[2px]" onClick={onClose} />

      <aside className="absolute inset-y-0 left-0 flex w-full max-w-[520px] flex-col overflow-hidden bg-[var(--surface)] shadow-[0_0_70px_-25px_rgba(11,35,33,.45)]">
        {canConfirmInPerson ? (
          <section className="shrink-0 border-b border-[var(--line-soft)] px-5 py-3">
            <p className="mb-2 text-[14px] font-semibold text-[var(--ink)]">الحضور في المركز</p>
            <p className="mb-2 text-[12px] leading-5 text-[var(--muted)]">
              المريض حاضر في المركز. يُسجَّل التأكيد باسمك ووقته، ولا يُقال إن مكالمة جرت.
            </p>
            <button
              type="button"
              disabled={calling}
              onClick={() => void confirmAtDesk()}
              className="rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--alert)] disabled:opacity-40"
            >
              {calling ? "جارٍ التسجيل…" : "مؤكد في المركز"}
            </button>
          </section>
        ) : null}

        {canCall && openCall && (canConfirm || canNotConfirmed) ? (
          <section className="shrink-0 border-b border-[var(--line-soft)] px-5 py-3">
            <p className="mb-2 text-[14px] font-semibold text-[var(--ink)]">المكالمة</p>
            <div className="flex flex-wrap items-center gap-1.5">
              {appointment.hasOwner ? null : (
                <button
                  type="button"
                  disabled={calling}
                  onClick={() => void decide("claim")}
                  className="rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--alert)] disabled:opacity-40"
                >
                  استلم المكالمة
                </button>
              )}
              {heldByOther || !canConfirm ? null : (
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("confirmed")}
                className={
                  appointment.hasOwner
                    ? "rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--alert)] disabled:opacity-40"
                    : "rounded-[4px] border border-[var(--line-strong)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)] disabled:opacity-40"
                }
              >
                مؤكد
              </button>
              )}
              {heldByOther || !canNotConfirmed ? null : (
                <>
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("not_confirmed")}
                className="rounded-[4px] border border-[var(--line-strong)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)] disabled:opacity-40"
              >
                لم يرد
              </button>
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("cancel")}
                className="rounded-[4px] border border-[var(--line-strong)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)] disabled:opacity-40"
              >
                إلغاء
              </button>
                </>
              )}
              {appointment.claimedByMe && !released ? (
                <button
                  type="button"
                  disabled={calling || releasing}
                  onClick={() => void release()}
                  className="rounded-[4px] border border-[var(--line-strong)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)] disabled:opacity-40"
                >
                  {releasing ? "جارٍ الإفراج…" : "إفراج عن المكالمة"}
                </button>
              ) : null}
              {heldByOther && canStaff ? (
                <button
                  type="button"
                  disabled={calling}
                  onClick={() => void takeOver()}
                  className="rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--alert)] disabled:opacity-40"
                >
                  استلام المكالمة من {appointment.ownerName === "" ? "الموظف" : appointment.ownerName}
                </button>
              ) : null}
            </div>
            <p className="mt-1.5 text-[12px] text-[var(--muted)]">
              {released
                ? "رجعت المكالمة إلى القائمة المشتركة."
                : appointment.claimedByMe
                  ? "المكالمة في قائمتك"
                  : heldByOther
                    ? `المكالمة عند ${owner}`
                    : "لم تُسند إلى أحد"}
            </p>
          </section>
        ) : null}

        <div className="flex shrink-0 items-start justify-between gap-3 border-b border-[var(--line-soft)] px-5 py-4">
          <div className="min-w-0">
            <p className="section-label">تفاصيل الموعد</p>
            <div className="mt-1.5 flex flex-wrap items-center gap-2">
              <p id="appointment-sheet-title" className="font-mono text-[15px] font-semibold text-[var(--ink)]">
                {appointment.ref === "" ? "بلا مرجع" : appointment.ref}
              </p>
              <StatusBadge status={appointment.status} confirmation={appointment.confirmation} />
            </div>
          </div>
          <div className="flex shrink-0 items-center gap-2">
            {/* The manager's cancel lives with the visit's identity, not at the bottom of a
                column: it is the one destructive action on the sheet, and a control that
                has to be scrolled to is a control that is not found. */}
            {canManagerCancel && !cancelOpen ? (
              <button
                type="button"
                disabled={busy}
                onClick={() => setCancelOpen(true)}
                className="rounded-[4px] px-2 py-1 text-[12px] font-semibold text-[var(--alert)] hover:bg-[var(--wash)]"
              >
                إلغاء الحجز
              </button>
            ) : null}
            <button
              type="button"
              onClick={onClose}
              aria-label="إغلاق النافذة"
              className="grid size-9 shrink-0 place-items-center rounded-full border border-[var(--line)] text-[var(--muted)] transition hover:bg-[var(--wash)]"
            >
              <X size={17} />
            </button>
          </div>
        </div>

        {canManagerCancel && cancelOpen ? (
          <div className="shrink-0 border-b border-[var(--line-soft)] px-5 py-3">
            <p className="label">سبب الإلغاء</p>
            <div className="mt-1 flex flex-wrap gap-1.5">
              {CANCEL_CHOICES.map((choice) => (
                <button
                  key={choice.key}
                  type="button"
                  onClick={() => setCancelChoice(choice.key)}
                  className={
                    cancelChoice === choice.key
                      ? "rounded-[4px] bg-[var(--brand)] px-2.5 py-1 text-[12px] font-semibold text-white"
                      : "rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
                  }
                >
                  {choice.label}
                </button>
              ))}
            </div>
            {cancelChoice === "other" ? (
              <input
                className="input mt-2"
                aria-label="سبب الإلغاء"
                value={cancelNote}
                onChange={(event) => setCancelNote(event.target.value)}
                placeholder="ثلاثة أحرف على الأقل"
              />
            ) : null}
            <p className="mt-2 text-[11px] leading-5 text-[var(--muted)]">
              يرجع الوقت إلى جدول الطبيب، ويُبلَّغ المريض، ويبقى رقم الحجز على الزيارة.
            </p>
            <div className="mt-2 flex gap-2">
              <button
                type="button"
                disabled={cancelling || (cancelChoice === "other" && cancelNote.trim().length < 3)}
                onClick={() => void cancelVisit()}
                className="btn btn-danger flex-1"
              >
                {cancelling ? "جارٍ الإلغاء…" : "تأكيد إلغاء الحجز"}
              </button>
              <button
                type="button"
                onClick={() => {
                  setCancelOpen(false);
                  setCancelNote("");
                }}
                className="btn btn-ghost"
              >
                رجوع
              </button>
            </div>
          </div>
        ) : null}

        <div className="hide-scrollbar min-h-0 flex-1 divide-y divide-[var(--line-soft)] overflow-y-auto px-5">
          <div className="py-4">
            <div className="flex items-start gap-3">
              {/* The patient's picture beside their name, when the API sends one: the
                  drawer is where the desk and the doctor meet the person. */}
              <InitialsAvatar name={appointment.patientName} photoUrl={appointment.patientPhotoUrl} size={36} />
              <div className="min-w-0 flex-1">
                <p className="truncate text-[15px] font-semibold text-[var(--ink)]">
                  {appointment.patientName === "" ? "مريض بلا اسم" : appointment.patientName}
                </p>
                {appointment.patientPhone === "" ? (
                  <p className="mt-0.5 text-[12px] text-[var(--muted)]">لا موبايل مسجل</p>
                ) : (
                  <a
                    href={`tel:${appointment.patientPhone}`}
                    dir="ltr"
                    className="mt-0.5 inline-flex items-center gap-1 text-[12px] text-[var(--muted)] transition hover:text-[var(--brand)]"
                  >
                    <Phone size={11} /> {appointment.patientPhone}
                  </a>
                )}
              </div>
            </div>

            <div className="mt-3 grid grid-cols-2 gap-x-6 gap-y-2">
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[12px] text-[var(--muted)]">
                  <CalendarDays size={10} /> اليوم
                </p>
                <p className="mt-0.5 text-[14px] font-semibold text-[var(--ink)]">{dayLabel(appointment.date, appointment.timezone)}</p>
              </div>
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[12px] text-[var(--muted)]">
                  <Clock3 size={10} /> الوقت
                </p>
                <p className="mt-0.5 text-[14px] font-semibold text-[var(--ink)]">
                  {time12(appointment.time)} إلى {end12(appointment.time, appointment.duration)}
                </p>
                <p className="mt-0.5 text-[12px] text-[var(--muted)]">{appointment.duration} دقيقة · بتوقيت الفرع</p>
              </div>
              <div className="py-1">
                <p className="flex items-center gap-1 text-[12px] text-[var(--muted)]">
                  <Stethoscope size={10} /> الخدمة
                </p>
                <p className="mt-0.5 text-[14px] text-[var(--ink)]">
                  {appointment.serviceName === "" ? "غير محددة" : appointment.serviceName}
                </p>
              </div>
              <div className="py-1">
                <p className="flex items-center gap-1 text-[12px] text-[var(--muted)]">
                  <User2 size={10} /> الطبيب
                </p>
                <p className="mt-0.5 text-[14px] text-[var(--ink)]">
                  {appointment.doctorName === "" ? "غير محدد" : appointment.doctorName}
                </p>
              </div>
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[12px] text-[var(--muted)]">
                  <MapPin size={10} /> الفرع
                </p>
                <p className="mt-0.5 text-[14px] text-[var(--ink)]">
                  {appointment.branchName === "" ? "غير محدد" : appointment.branchName}
                </p>
              </div>
            </div>
          </div>

          <div className="py-4">
            <p className="text-[14px] font-semibold text-[var(--ink)]">تأكيد الحضور</p>
            <div className="mt-2.5 flex items-center justify-between gap-2">
              <span className="text-[12px] text-[var(--muted)]">حالة الحجز</span>
              <span className="text-[12px] font-semibold" style={{ color: confirmation.tone }}>
                {confirmation.label}
              </span>
            </div>
            <p className="mt-1.5 text-[12px] leading-5 text-[var(--muted)]">{confirmation.note}</p>
            <div className="mt-2 flex items-center justify-between gap-2 border-t border-[var(--line-soft)] pt-2">
              <span className="text-[12px] text-[var(--muted)]">
                {appointment.confirmation === "confirmed_in_person" ? "سجّل التأكيد" : "المسؤول عن المكالمة"}
              </span>
              <span className="text-[12px] font-semibold text-[var(--ink-soft)]">{recordedBy}</span>
            </div>
          </div>

          <div className="py-4">
            <p className="text-[14px] font-semibold text-[var(--ink)]">المدفوعات</p>
            <div className="mt-3 flex items-center justify-between">
              <span className="text-[12px] text-[var(--muted)]">سعر الخدمة</span>
              <span className="text-[15px] font-bold text-[var(--ink)]">{money(appointment.amountMinor, appointment.currency)}</span>
            </div>
            {appointment.billed === false ? (
              // No charge was ever raised: the price above is what the service costs, and
              // there is no remaining balance to read - a zero here would say "paid".
              <>
                <div className="mt-2 flex items-center justify-between border-t border-[var(--line-soft)] pt-2">
                  <span className="text-[12px] text-[var(--muted)]">حساب على الزيارة</span>
                  <span className="text-[12px] font-semibold text-[var(--ink-soft)]">لا حساب مسجل</span>
                </div>
                <p className="mt-2 text-[12px] leading-5 text-[var(--muted)]">
                  لم يُسجَّل حساب على هذه الزيارة، فلا شيء مستحق عليها. الزيارة المنقولة يحمل حسابها موعدها الجديد.
                </p>
              </>
            ) : (
              <>
                <div className="mt-2 flex items-center justify-between">
                  <span className="text-[12px] text-[var(--muted)]">المتبقي على الزيارة</span>
                  <span className="text-[14px] font-semibold text-[var(--ink)]">{dueLabel(appointment.dueMinor, appointment.currency)}</span>
                </div>
                {mayCollect && appointment.dueMinor !== null && appointment.dueMinor > 0 ? (
                  <button
                    type="button"
                    onClick={() => setCollecting(true)}
                    className="btn btn-primary mt-2 w-full text-[12px]"
                  >
                    تحصيل {money(appointment.dueMinor, appointment.currency)}
                  </button>
                ) : null}
                <div className="mt-2 flex items-center justify-between border-t border-[var(--line-soft)] pt-2">
                  <span className="text-[12px] text-[var(--muted)]">حساب على الزيارة</span>
                  <span className="text-[12px] font-semibold text-[var(--ink-soft)]">{appointment.hasObligation ? "مسجل" : "لا حساب مسجل"}</span>
                </div>
                {appointment.priceUndetermined ? (
                  <p className="mt-2 text-[12px] leading-5 text-[var(--muted)]">السعر لم يُحدد بعد، فالمتبقي مجهول لا صفر.</p>
                ) : null}
              </>
            )}
          </div>

          <div>
            <p className="mb-1 text-[14px] font-semibold text-[var(--ink)]">سجل الحالة</p>
            {appointment.history.length === 0 ? (
              <p className="text-[12px] leading-5 text-[var(--muted)]">لا سجل بعد.</p>
            ) : (
              <ul className="space-y-1.5">
                {appointment.history.map((entry, index) => (
                  <li key={`${entry.at}-${index}`} className="text-[12px] leading-5">
                    <span className="text-[var(--muted)]">{historyMoment(entry.at)}</span>
                    {" · "}
                    {entry.moved ? (
                      // A move is not a transition: the visit kept its state and changed
                      // its time, so the row says what happened instead of drawing an
                      // arrow from a state to itself.
                      <span className="text-[var(--ink)]">{entry.reason ?? "نُقل الموعد."}</span>
                    ) : (
                      <span className="text-[var(--ink)]">
                        {entry.fromStatus === null ? "" : `${(STATUS_LABEL as Record<string, string>)[entry.fromStatus] ?? entry.fromStatus} ← `}
                        {(STATUS_LABEL as Record<string, string>)[entry.toStatus] ?? entry.toStatus}
                        {entry.reason === null ? "" : ` · ${entry.reason}`}
                      </span>
                    )}
                    {entry.actorName === "" ? null : (
                      <span className="text-[var(--muted)]"> — {entry.actorName}</span>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </div>

          {!showsPlan ? null : plan === null ? (
            <div>
              <p className="mb-1 text-[14px] font-semibold text-[var(--ink)]">خطة العلاج</p>
              <p className="text-[12px] leading-5 text-[var(--muted)]">
                لا خطة على هذا المريض بعد. تُفتح على طبيب هذه الزيارة وفرعها.
              </p>
              {sheetReadOnly || !isDoctor ? null : (
                <button
                  type="button"
                  onClick={() => void startThePlan()}
                  disabled={planBusy}
                  className="btn btn-ghost mt-2 w-full text-[12px]"
                >
                  {planBusy ? "جارٍ الفتح…" : "افتح خطة علاج"}
                </button>
              )}
              {planFailure !== null ? (
                <p className="mt-1 text-[11px] text-[var(--alert)]" role="alert">
                  {planFailure}
                </p>
              ) : null}
            </div>
          ) : (
            <div>
              <div className="mb-1 flex items-center justify-between gap-2">
                <p className="text-[14px] font-semibold text-[var(--ink)]">خطة العلاج</p>
                <span className="text-[11px] text-[var(--muted)]">
                  د. {plan.doctor_name === "" ? "بلا اسم" : plan.doctor_name}
                </span>
              </div>
              <div className="space-y-2">
                {plan.items.map((item) => (
                  <div key={item.id} className="rounded-xl border border-[var(--line)] px-3 py-2">
                    <div className="flex items-center justify-between gap-2">
                      <p className="text-[13px] font-semibold text-[var(--ink)]">
                        {item.name_ar ?? item.name_en ?? "خدمة"}
                      </p>
                      <span className="text-[11px] text-[var(--muted)]">
                        {item.completed} من {item.sessions} جلسة
                        {item.booked > item.completed ? ` · ${item.booked - item.completed} محجوزة` : ""}
                      </span>
                    </div>
                    {item.sessions > 1 && item.completed < item.sessions ? (
                      <button
                        type="button"
                        onClick={() => setSessionItem(sessionItem?.id === item.id ? null : item)}
                        className="btn btn-ghost mt-2 w-full text-[12px]"
                        disabled={sessionBusy}
                      >
                        {sessionItem?.id === item.id ? "إغلاق الأوقات" : "حدد الجلسة الجاية"}
                      </button>
                    ) : null}
                    {sessionItem?.id === item.id ? (
                      <div className="mt-2 space-y-1">
                        {sessionSlotsState === "loading" ? (
                          <p className="text-[12px] text-[var(--muted)]">جارٍ تحميل الأوقات…</p>
                        ) : sessionSlots.length === 0 ? (
                          <p className="text-[12px] text-[var(--muted)]">لا أوقات متاحة في الأسبوعين القادمين.</p>
                        ) : (
                          <div className="flex flex-wrap gap-1">
                            {sessionSlots.slice(0, 24).map((slot) => (
                              <button
                                key={slot.id}
                                type="button"
                                disabled={sessionBusy}
                                onClick={() => void bookSession(slot.id)}
                                className="rounded-lg border border-[var(--line)] px-2 py-1 text-[11px] text-[var(--ink)] transition hover:bg-[var(--wash)]"
                              >
                                {dayLabel(slot.startsAt.slice(0, 10), appointment.timezone)} · {slotTime12(slot.startsAt)}
                              </button>
                            ))}
                          </div>
                        )}
                        {sessionFailure !== null ? (
                          <p className="text-[11px] text-[var(--alert)]" role="alert">
                            {sessionFailure}
                          </p>
                        ) : null}
                      </div>
                    ) : null}
                  </div>
                ))}
              </div>

              {sheetReadOnly ? null : addingItem ? (
                <div className="mt-2 space-y-2 border-t border-[var(--line-soft)] pt-2">
                  <p className="text-[12px] font-semibold text-[var(--ink)]">بند جديد</p>
                  {planServices.length === 0 ? (
                    <p className="text-[12px] text-[var(--muted)]">لا خدمات منشورة لهذا الطبيب في هذا الفرع.</p>
                  ) : (
                    <div className="flex flex-wrap gap-1">
                      {planServices.map((one) => (
                        <button
                          key={one.serviceId}
                          type="button"
                          onClick={() => setItemServiceId(one.serviceId)}
                          className={`rounded-[6px] border px-2 py-1 text-[11px] transition-colors ${
                            itemServiceId === one.serviceId
                              ? "border-[var(--ink)] bg-[var(--ink)] text-white"
                              : "border-[var(--line-strong)] text-[var(--ink)] hover:border-[var(--ink)]"
                          }`}
                        >
                          {one.name}
                        </button>
                      ))}
                    </div>
                  )}
                  <div className="flex items-center justify-between gap-2">
                    <label className="text-[12px] text-[var(--muted)]" htmlFor="plan-item-sessions">
                      عدد الجلسات
                    </label>
                    <input
                      id="plan-item-sessions"
                      type="number"
                      min={1}
                      max={60}
                      value={itemSessions}
                      onChange={(event) => setItemSessions(Math.max(1, Math.min(60, Number(event.target.value) || 1)))}
                      className="w-16 rounded-[6px] border border-[var(--line-strong)] px-2 py-1 text-[12px] text-[var(--ink)]"
                    />
                  </div>
                  <div className="flex gap-1">
                    <button
                      type="button"
                      onClick={() => void addTheItem()}
                      disabled={itemBusy || chosenService === null}
                      className="btn btn-ghost flex-1 text-[12px]"
                    >
                      {itemBusy ? "جارٍ الإضافة…" : "أضف"}
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setAddingItem(false);
                        setItemFailure(null);
                      }}
                      className="btn btn-ghost flex-1 text-[12px]"
                    >
                      إلغاء
                    </button>
                  </div>
                  {itemFailure !== null ? (
                    <p className="text-[11px] text-[var(--alert)]" role="alert">
                      {itemFailure}
                    </p>
                  ) : null}
                </div>
              ) : isDoctor ? (
                <button
                  type="button"
                  onClick={() => setAddingItem(true)}
                  className="btn btn-ghost mt-2 w-full text-[12px]"
                >
                  أضف بندًا
                </button>
              ) : null}
            </div>
          )}

          {/* The patient's operational page is open to whoever works visits; the
              clinical file is its own door, and only the doctor's role is offered it. The
              desk asked for neither: its record of the person is the visit in front of it. */}
          {profile?.post === "reception" ? null : (
            <Link href={`/app/patients/${appointment.patientId}`} className="btn btn-ghost w-full">
              ملف المريض والزيارات
            </Link>
          )}
          {profile?.id === "doctor" ? (
            <Link
              href={`/app/patients/${appointment.patientId}/medical-file`}
              className="btn btn-primary w-full"
            >
              فتح الملف الطبي الممتد للمريض
            </Link>
          ) : null}

        <div className="space-y-2 border-t border-[var(--line-soft)] px-4 py-4">
          {failure !== null ? (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] text-[var(--alert)]" role="alert">
              {failure}
            </p>
          ) : null}

          {sheetReadOnly ? (
            <p className="rounded-xl bg-[var(--brand-soft)] px-3 py-2 text-center text-[12px] font-semibold text-[var(--muted)]">
              هذا الدور يقرأ الموعد فقط — لا صلاحية لتعديل الحالة.
            </p>
          ) : moving ? (
            <div className="space-y-2">
              <p className="text-[14px] font-semibold text-[var(--ink)]">تغيير الموعد</p>
              <p className="text-[12px] leading-5 text-[var(--muted)]">
                الزيارة نفسها تنتقل: يبقى كودها وحسابها، ويتغيّر وقتها فقط. المريض يُبلَّغ،
                ويُسجَّل في سجلها الوقت القديم والجديد. لطبيب آخر، احجز موعدًا جديدًا.
              </p>
              <p className="text-[12px] font-semibold text-[var(--ink-soft)]">
                الوقت الحالي: {time12(appointment.time)} · {dayLabel(appointment.date, appointment.timezone)}
              </p>
              {offeringId === null ? (
                <p className="text-[12px] font-semibold text-[var(--alert)]">
                  لا سعر منشور لهذه الخدمة مع هذا الطبيب، فلا يمكن عرض الأوقات.
                </p>
              ) : moveSlots.length === 0 ? (
                <p className="text-[12px] text-[var(--muted)]">
                  {moveSlotsState === "loading" ? "جارٍ قراءة جدول الطبيب…" : "لا أوقات متاحة في الأسبوعين القادمين."}
                </p>
              ) : (
                <div className="max-h-[220px] space-y-1 overflow-y-auto pe-1">
                  {/* The column count is the container's own: auto-fit fits as many
                      full-size chips as the box allows and wraps the rest onto the next
                      row, so the same grid works in the wide desk drawer and in the narrow
                      call sheet. A chip is never squeezed under its own text. */}
                  {moveDays.map((group) => (
                    <div key={group.key} className="border-b border-[var(--line-soft)] pb-1.5 last:border-0">
                      {/* The day is its own line, so the grid gets the whole width and the
                          same times sit in the same columns from one day to the next. */}
                      <p className="mb-1 text-[12px] text-[var(--muted)]">{group.label}</p>
                      <div
                        className="grid min-w-0 gap-1.5"
                        style={{ gridTemplateColumns: `repeat(auto-fit, minmax(${CHIP_MIN}px, 1fr))` }}
                      >
                        {moveColumns.map((column) => {
                          const one = group.slots.find((slot) => hourOnly(slot.startsAt) === column);

                          return one === undefined ? (
                            <span key={column} />
                          ) : (
                            <button
                              key={one.id}
                              type="button"
                              onClick={() => setNewSlotId(one.id)}
                              className={moveChip(newSlotId === one.id)}
                            >
                              {column}
                            </button>
                          );
                        })}
                      </div>
                    </div>
                  ))}
                </div>
              )}
              {newSlotId === null && moveSlots.length > 0 ? (
                <p className="text-[12px] font-semibold text-[var(--ink-soft)]">اختر وقتًا جديدًا</p>
              ) : null}
              <p className="text-[12px] leading-5 text-[var(--muted)]">الزيارة تبقى مؤكدة بعد النقل، والوقت القديم يُحرَّر.</p>
              {moveFailure === null ? null : (
                <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] text-[var(--alert)]" role="alert">
                  {moveFailure}
                </p>
              )}
              <div className="flex gap-2">
                <button
                  type="button"
                  disabled={moveBusy || newSlotId === null}
                  onClick={() => void move()}
                  className="btn btn-primary flex-1 disabled:opacity-40"
                >
                  <CalendarClock size={15} /> {moveBusy ? "جارٍ النقل…" : "نقل الموعد"}
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setMoving(false);
                    setNewSlotId(null);
                    setMoveFailure(null);
                  }}
                  className="btn btn-ghost"
                >
                  إلغاء
                </button>
              </div>
              {whatsappBlock}
            </div>
          ) : (
            <>
              {offersCheckIn && canDesk && allow("check_in", canDesk) && appointment.status === "confirmed" ? (
                <button type="button" disabled={busy} onClick={() => void act("check-in")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                  <UserCheck size={15} /> تسجيل الحضور
                </button>
              ) : null}
              {allow("start", canStart) && appointment.status === "checked_in" ? (
                <>
                  {standingIn ? (
                    <p className="rounded-[6px] bg-[var(--amber-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--amber)]">
                      هذه زيارة {appointment.doctorName === "" ? "طبيب آخر" : `د. ${appointment.doctorName}`}، وستبدأها أنت
                      بنفسك. سيُسجَّل البدء باسمك لا باسمه.
                    </p>
                  ) : null}
                  <button type="button" disabled={busy} onClick={() => void act("start")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                    <Stethoscope size={15} /> بدء الزيارة
                  </button>
                </>
              ) : null}
              {allow("complete", canStart) && appointment.status === "in_progress" ? (
                <button type="button" disabled={busy} onClick={() => void act("complete")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                  <Check size={15} /> إنهاء الزيارة
                </button>
              ) : null}

              {canDesk && allow("no_show", canDesk) && appointment.status === "confirmed" && !reasonOpen ? (
                <button type="button" disabled={busy} onClick={() => setReasonOpen(true)} className="btn btn-ghost w-full">
                  <X size={15} /> لم يحضر
                </button>
              ) : null}

              {whatsappBlock}

              {canCall && appointment.confirmation !== "cancelled" && ["confirmed", "checked_in"].includes(appointment.status) ? (
                <button type="button" disabled={busy} onClick={() => setMoving(true)} className="btn btn-ghost w-full">
                  <CalendarClock size={15} /> تغيير الموعد
                </button>
              ) : null}

              {canManagerCancel && !cancelOpen ? (
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => setCancelOpen(true)}
                  className="btn btn-ghost w-full text-[var(--alert)]"
                >
                  <X size={15} /> إلغاء الحجز
                </button>
              ) : null}

              {canManagerCancel && cancelOpen ? (
                <div className="rounded-xl border border-[var(--line)] p-3">
                  <p className="label">سبب الإلغاء</p>
                  <div className="mt-1 flex flex-wrap gap-1.5">
                    {CANCEL_CHOICES.map((choice) => (
                      <button
                        key={choice.key}
                        type="button"
                        onClick={() => setCancelChoice(choice.key)}
                        className={
                          cancelChoice === choice.key
                            ? "rounded-[4px] bg-[var(--brand)] px-2.5 py-1 text-[12px] font-semibold text-white"
                            : "rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
                        }
                      >
                        {choice.label}
                      </button>
                    ))}
                  </div>
                  {cancelChoice === "other" ? (
                    <input
                      className="input mt-2"
                      aria-label="سبب الإلغاء"
                      value={cancelNote}
                      onChange={(event) => setCancelNote(event.target.value)}
                      placeholder="ثلاثة أحرف على الأقل"
                    />
                  ) : null}
                  <p className="mt-2 text-[11px] leading-5 text-[var(--muted)]">
                    يرجع الوقت إلى جدول الطبيب، ويُبلَّغ المريض، ويبقى رقم الحجز على الزيارة.
                  </p>
                  <div className="mt-2 flex gap-2">
                    <button
                      type="button"
                      disabled={cancelling || (cancelChoice === "other" && cancelNote.trim().length < 3)}
                      onClick={() => void cancelVisit()}
                      className="btn btn-danger flex-1"
                    >
                      {cancelling ? "جارٍ الإلغاء…" : "تأكيد إلغاء الحجز"}
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setCancelOpen(false);
                        setCancelNote("");
                      }}
                      className="btn btn-ghost"
                    >
                      رجوع
                    </button>
                  </div>
                </div>
              ) : null}

              {reasonOpen ? (
                <div className="rounded-xl border border-[var(--line)] p-3">
                  <label className="label" htmlFor="no-show-reason">
                    سبب عدم الحضور
                  </label>
                  <input
                    id="no-show-reason"
                    className="input"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    placeholder="ثلاثة أحرف على الأقل"
                  />
                  <div className="mt-2 flex gap-2">
                    <button
                      type="button"
                      disabled={busy || reason.trim().length < 3}
                      onClick={() => void act("no-show")}
                      className="btn btn-danger flex-1"
                    >
                      تسجيل عدم الحضور
                    </button>
                    <button type="button" onClick={() => setReasonOpen(false)} className="btn btn-ghost">
                      إلغاء
                    </button>
                  </div>
                </div>
              ) : null}

              {!["confirmed", "checked_in", "in_progress"].includes(appointment.status) ? (
                <p className="rounded-xl bg-[var(--brand-soft)] px-3 py-2 text-center text-[12px] font-semibold text-[var(--muted)]">
                  لا انتقال متاح لهذه الزيارة من حالتها الحالية.
                </p>
              ) : null}
            </>
          )}
        </div>
        </div>
      </aside>

      {collecting && providerId !== null && providerId !== "" ? (
        <RecordMoney
          visit={appointment}
          providerId={providerId}
          onClose={() => setCollecting(false)}
          onDone={() => {
            setCollecting(false);
            // The sheet behind the panel shows the same money: it re-reads the visit so
            // the remaining amount and the collect button follow what was just written.
            onMove();
          }}
        />
      ) : null}
    </div>,
    document.body,
  );
}
