"use client";

import { CalendarPlus, ChevronLeft, UserRound } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { Empty, PageHeader, SearchInput } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { BookingRefused, bookSlot, createPatient, useMarketCatalogue, useOfferingSlots } from "@/lib/centre";
import { bookingRefusal } from "@/lib/booking-refusal";
import { markBooked } from "@/lib/follow-ups";
import { price, time12 } from "@/lib/format";
import { normalisePhone } from "@/lib/phone";
import { refusalMessage } from "@/lib/validation";
import { useProviderPatient, useProviderPatients, type PatientRow } from "@/lib/visits";
import { patientSearchQuery } from "@/lib/phone";

const dayOffset = (days: number): string =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo", year: "numeric", month: "2-digit", day: "2-digit" }).format(
    new Date(Date.now() + days * 86_400_000),
  );

const dayName = (days: number): string =>
  new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone: "Africa/Cairo", weekday: "short", day: "numeric" }).format(
    new Date(Date.now() + days * 86_400_000),
  );

/** The hour alone, 24-hour: the band above it already says ص or م. */
const hourOnly = (iso: string): string =>
  new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(new Date(iso.replace(" ", "T") + "Z"));

const clock = (iso: string): string =>
  time12(
    new Intl.DateTimeFormat("en-GB", {
      timeZone: "Africa/Cairo",
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
    }).format(new Date(iso.replace(" ", "T") + "Z")),
  );

/**
 * One step of the booking, as a line of the flow.
 *
 * A step that is answered shows what was chosen and the way to change it; a step that is
 * locked says what it is waiting for; only the step being worked shows its control. That
 * keeps the five answers readable at a glance instead of five rows of chips under five
 * numbers, where nothing says which one is answered.
 */
function Step({
  index,
  label,
  value,
  locked,
  active,
  waiting,
  onChange,
  children,
}: {
  index: string;
  label: string;
  value: string | null;
  locked?: boolean;
  active?: boolean;
  waiting?: string;
  onChange?: () => void;
  children?: React.ReactNode;
}) {
  return (
    <div className="grid grid-cols-[78px_1fr] items-start gap-3 border-b border-[var(--line-soft)] py-3 last:border-b-0">
      <span
        className={`pt-0.5 text-[12px] font-semibold ${
          active === true ? "text-[var(--ink)]" : value !== null ? "text-[var(--muted)]" : "text-[var(--muted-light)]"
        }`}
      >
        <span dir="ltr" className="tabular-nums">{index}.</span> {label}
      </span>
      <div className="min-w-0">
        {value !== null ? (
          <div className="flex flex-wrap items-baseline gap-2">
            <span className="text-[12px] font-semibold text-[var(--ink-soft)]">{value}</span>
            {onChange === undefined ? null : (
              <button
                type="button"
                onClick={onChange}
                className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--brand)]"
              >
                تغيير
              </button>
            )}
          </div>
        ) : locked === true ? (
          <p className="pt-0.5 text-[12px] text-[var(--muted)]">{waiting}</p>
        ) : (
          children
        )}
      </div>
    </div>
  );
}

const chip = (chosen: boolean): string =>
  `rounded-[6px] border px-2.5 py-1.5 text-[12px] font-semibold transition-colors ${
    chosen
      ? "border-[var(--ink)] bg-[var(--line-soft)] text-[var(--ink)]"
      : "border-[var(--line-strong)] bg-[var(--surface)] text-[var(--ink)] hover:border-[var(--ink)] hover:bg-[var(--wash)]"
  }`;

/**
 * Booking for a patient, the way the phone line does it.
 *
 * The order is the product's: branch, then speciality, then doctor, then service, then a
 * time. Every step is answered by the API - the catalogue for what the centre sells, the
 * doctor's published week for the times - and the booking itself is one call the API
 * either accepts or refuses with a reason. Nothing here writes a booking the server did
 * not make.
 */
export default function BookPage() {
  const { providerId, branchId: sessionBranch } = useSession();
  const { toast } = useToast();
  const { offerings, branches, specialties, state } = useMarketCatalogue(providerId);

  const [patientQuery, setPatientQuery] = useState("");
  // The keyboard path: type, arrow, enter. A receptionist booking a walk-in should never
  // need the mouse, so the row under the cursor is the row enter takes.
  const [patientCursor, setPatientCursor] = useState(0);
  // A walk-in has no row to pick. The desk adds them here, in the flow, and carries on:
  // leaving the screen to create the patient is how a walk-in gets lost.
  const [adding, setAdding] = useState(false);
  const [newName, setNewName] = useState("");
  const [newPhone, setNewPhone] = useState("");
  const [addBusy, setAddBusy] = useState(false);
  const [addFailure, setAddFailure] = useState<string | null>(null);
  const [addNotice, setAddNotice] = useState<string | null>(null);
  // A patient appears only when the desk has asked for them by name or by number: the
  // list starts empty, so a centre with a thousand patients never opens on a thousand rows.
  const asked = patientQuery.trim() !== "";
  const { patients, state: patientsState } = useProviderPatients(
    providerId,
    patientSearchQuery(patientQuery),
    true,
    "all",
    "name",
    // The desk's own branch: the API answers a branch-scoped grant only for the branch
    // the request names, and a search that names none is refused as if the member had no
    // grant at all.
    sessionBranch === "" ? null : sessionBranch,
  );
  const [patient, setPatient] = useState<{ id: string; name: string; phone: string | null } | null>(null);

  // A booking that starts from a patient file arrives with the patient in the address, so
  // the desk does not search for the person it was already looking at. The name stays on
  // screen while the booking is made: a carried patient nobody can see is how the wrong
  // person gets booked.
  const router = useRouter();
  const carriedId = useSearchParams().get("patient") ?? "";
  // A booking opened from a follow-up says so in the address: the visit this screen makes
  // is the answer to that row, and the row is told about it below.
  const carriedFollowUp = useSearchParams().get("follow_up") ?? "";
  const { patient: carried } = useProviderPatient(providerId, carriedId, sessionBranch === "" ? null : sessionBranch);

  useEffect(() => {
    if (carried === null || carriedId === "") return;

    setPatient((current) => current ?? { id: carried.id, name: carried.name, phone: carried.phone === "" ? null : carried.phone });
  }, [carried, carriedId]);

  const clearCarried = (): void => {
    setPatient(null);
    router.replace("/app/book");
  };

  const [branchId, setBranchId] = useState<string | null>(null);
  const [specialtyName, setSpecialtyName] = useState<string | null>(null);
  const [doctorId, setDoctorId] = useState<string | null>(null);
  const [offeringId, setOfferingId] = useState<string | null>(null);
  const [slotId, setSlotId] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const from = dayOffset(0);
  const to = dayOffset(13);
  const { slots, state: slotsState, reload: reloadSlots } = useOfferingSlots(offeringId, from, to);

  // A link may name the service (`?offering=<id>`): the screen then opens on that
  // service's branch, speciality and doctor with its times already asked for.
  useEffect(() => {
    const wanted = new URLSearchParams(window.location.search).get("offering");

    if (wanted === null || wanted === "" || offeringId !== null) return;

    const row = offerings.find((item) => item.id === wanted);

    if (row === undefined) return;

    setBranchId(row.branchId);
    setSpecialtyName(row.doctorSpecialty);
    setDoctorId(row.doctorId);
    setOfferingId(row.id);
  }, [offerings, offeringId]);

  // A search answers what was typed, and nothing is offered before that.
  // Only the people this desk can book: a registered account nobody has seen yet comes
  // back as a name with no id, and a row that cannot be chosen is not offered as one.
  const patientChoices = useMemo(
    () =>
      asked
        ? patients.filter((row): row is PatientRow & { id: string } => row.id !== null).slice(0, 20)
        : [],
    [patients, asked],
  );
  // ...but it is not silently dropped either: a number that is registered and has no
  // visit reads as "no such patient" otherwise, and the desk says so to the person on
  // the line while the account plainly exists.
  const unbookable = useMemo(
    () => (asked ? patients.filter((row) => row.id === null) : []),
    [patients, asked],
  );

  const addPatient = async (): Promise<void> => {
    if (providerId === null) return;

    const name = newName.trim();
    const typed = newPhone.trim();
    const number = typed === "" ? { value: "" } : normalisePhone(typed);

    if (name.length < 2) {
      setAddFailure("اكتب اسم المريض.");

      return;
    }

    if ("error" in number) {
      setAddFailure(number.error);

      return;
    }

    setAddBusy(true);
    setAddFailure(null);
    try {
      const answer = await createPatient(providerId, {
        display_name: name,
        phone: number.value === "" ? null : number.value,
      });
      // The number can belong to somebody the platform knows but this centre does not.
      // That is not a failure and not an add: the desk confirms who it is and links them first.
      if (answer.requires_link === true) {
        setAddNotice(
          "هذا الرقم مسجّل لشخص معروف على المنصة، لكنه ليس من مرضى هذا المركز. تأكيد هويته وربطه خطوة منفصلة عن الإضافة — من ملف المريض.",
        );

        return;
      }

      const id = String(answer.patient?.id ?? "");
      const known = answer.existing === true;
      const shown = answer.patient?.display_name ?? name;

      if (id === "") {
        setAddFailure("تعذّر إضافة المريض. حاول مرة أخرى.");

        return;
      }

      // A second press is safe: the API answers with the record that already exists, and the
      // flow continues with them and says which it was.
      setPatient({ id, name: shown, phone: answer.patient?.phone ?? (number.value === "" ? null : number.value) });
      setAdding(false);
      setAddNotice(null);
      setNewName("");
      setNewPhone("");
      toast(known ? "المريض موجود بالفعل" : "تمت إضافة المريض", `${shown} · أكمل الحجز`, "success");
    } catch (error) {
      setAddFailure(refusalMessage(error) ?? "تعذّر إضافة المريض. حاول مرة أخرى.");
    } finally {
      setAddBusy(false);
    }
  };

  const inBranch = useMemo(
    () => offerings.filter((row) => branchId === null || row.branchId === branchId),
    [offerings, branchId],
  );
  const doctors = useMemo(() => {
    const seen = new Map<string, { id: string; name: string; specialty: string | null }>();

    for (const row of inBranch) {
      if (specialtyName !== null && row.doctorSpecialty !== specialtyName) continue;
      if (!seen.has(row.doctorId)) seen.set(row.doctorId, { id: row.doctorId, name: row.doctorName, specialty: row.doctorSpecialty });
    }

    return Array.from(seen.values());
  }, [inBranch, specialtyName]);
  const services = inBranch.filter((row) => row.doctorId === doctorId);
  const chosen = offerings.find((row) => row.id === offeringId) ?? null;

  // Times read as a timetable, not thirty chips that each repeat their date.
  const slotDays = useMemo(() => {
    const groups: { key: string; label: string; slots: typeof slots }[] = [];

    // The list is a timetable, so it is read in time order: the API answers in whatever
    // order it stored them, and a fortnight of slots came back with the tenth of January
    // above the fifth. Sorted by the instant itself, never by the label.
    const ordered = [...slots].sort((a, b) => a.startsAt.localeCompare(b.startsAt));

    for (const slot of ordered) {
      const at = new Date(slot.startsAt.replace(" ", "T") + "Z");
      const key = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Africa/Cairo",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
      }).format(at);
      // Latin digits, like the times beside them and like the appointments rail: one row
      // must not print ٢٧ ديسمبر next to 10:00.
      const label = new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
        timeZone: "Africa/Cairo",
        weekday: "short",
        day: "numeric",
        month: "short",
      }).format(at);
      let group = groups.find((one) => one.key === key);

      if (group === undefined) {
        group = { key, label, slots: [] };
        groups.push(group);
      }

      group.slots.push(slot);
    }

    return groups.sort((a, b) => a.key.localeCompare(b.key));
  }, [slots]);

  const reset = () => {
    setDoctorId(null);
    setOfferingId(null);
    setSlotId(null);
  };

  const branchName = branches.find((branch) => branch.id === branchId)?.name ?? null;
  const doctorName = doctors.find((doctor) => doctor.id === doctorId)?.name ?? null;
  const slot = slots.find((one) => one.id === slotId) ?? null;
  const slotText =
    slot === null
      ? null
      : `${clock(slot.startsAt)} · ${new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
          timeZone: "Africa/Cairo",
          weekday: "long",
          day: "numeric",
          month: "short",
        }).format(new Date(slot.startsAt.replace(" ", "T") + "Z"))}`;

  const current = !(branchId !== null)
    ? 1
    : specialtyName === null
      ? 2
      : doctorId === null
        ? 3
        : offeringId === null
          ? 4
          : slotId === null
            ? 5
            : 6;

  const confirm = async () => {
    if (providerId === null || slotId === null || patient === null) return;

    setBusy(true);
    try {
      // The queue sent this booking with the follow-up it settles: the visit is a
      // follow-up, so it carries no price of its own and the desk writes the amount when
      // the patient attends.
      const answer = await bookSlot(providerId, slotId, patient.id, null, carriedFollowUp === "" ? "visit" : "followup");
      // The person reading this is at the desk, not in the API: the reference is what
      // they can look up later, and a raw status token (`confirmed`) is not a sentence.
      // A booking that still wants money says so in Arabic instead of showing its state.
      const waitingForMoney = answer.status === "awaiting_payment";
      // The visit answers the follow-up it was made for. The API's own route does the
      // linking (state, the appointment it produced, who made it), and it is safe to
      // repeat: the same appointment again is the same fact. A booking that cannot be
      // linked is still a booking, so the desk is told plainly instead of the row being
      // left to look unbooked for ever.
      const appointmentId = typeof answer.appointment_id === "string" ? answer.appointment_id : "";
      if (carriedFollowUp !== "" && appointmentId !== "") {
        let linked = false;

        for (let attempt = 0; attempt < 2 && !linked; attempt += 1) {
          try {
            await markBooked(providerId, carriedFollowUp, appointmentId);
            linked = true;
          } catch {
            linked = false;
          }
        }

        if (!linked) {
          toast(
            "الحجز تم، والمتابعة لم تُربط به",
            "الموعد موجود في اليوم، لكن صف المتابعة لم يُعلَّم به. أبلغ المدير لربطه من جديد.",
            "warning",
          );
        }
      }

      toast(
        "تم الحجز",
        [patient.name, chosen?.serviceName ?? null, answer.booking_reference ?? null, waitingForMoney ? "بانتظار الدفع" : null]
          .filter((part) => part !== null && part !== "")
          .join(" · "),
        "success",
      );
      setSlotId(null);
      reloadSlots();
    } catch (error) {
      // The server wrote the sentence for this refusal; print it as it is. Only a
      // refusal with no words of its own gets the console's own sentence.
      const refusal = error instanceof BookingRefused ? error : null;
      toast("لم يُحجز", bookingRefusal(refusal?.reason ?? null, refusal?.spoken ?? null), "warning");
      reloadSlots();
    } finally {
      setBusy(false);
    }
  };

  // A dead button has to say which step is missing, in the order the screen asks for
  // them. "Pick a patient in the side column" on a screen where the patient is already
  // listed is what cost the manager a morning: the hint has to name the empty step.
  const missing =
    patient === null
      ? "اختر المريض"
      : branchId === null
        ? "اختر الفرع"
        : specialtyName === null
          ? "اختر التخصص"
          : doctorId === null
            ? "اختر الطبيب"
            : offeringId === null
              ? "اختر الخدمة"
              : slotId === null
                ? "اختر وقتًا"
                : null;

  return (
    <div className="page-enter">
      <PageHeader eyebrow="الحجز" title="حجز موعد لمريض" />

      {/* The patient is the one choice everything else depends on, so he is read first:
          in an RTL screen that is the top of the page, not the column the eye reaches last. */}
            <section className="panel mb-4 p-4 sm:p-5">
              <h2 className="mb-2 flex items-center gap-2 text-[14px] font-semibold text-[var(--ink)]">
                <UserRound size={15} className="text-[var(--muted)]" />
                {patient === null ? "اختر المريض" : "المريض"}
                {patient === null ? null : (
                  <button
                    type="button"
                    onClick={() => {
                      clearCarried();
                      setPatientQuery("");
                    }}
                    className="ms-auto text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--brand)]"
                  >
                    تغيير
                  </button>
                )}
              </h2>

              {patient === null ? (
                <>
                  {/* Adding a patient is the first thing this desk does with a stranger on
                      the phone, so it stands beside the box instead of hiding behind a
                      search that found nothing. */}
                  <div className="mb-2 flex items-baseline justify-between gap-3">
                    <span className="text-[12px] text-[var(--muted)]">اسم أو رقم الهاتف</span>
                    <button
                      type="button"
                      onClick={() => {
                        setAdding(true);
                        setNewName(patientQuery.trim());
                        setAddFailure(null);
                      }}
                      className="text-[12px] font-semibold text-[var(--brand)] hover:underline"
                    >
                      مريض جديد
                    </button>
                  </div>
                  <SearchInput
                    value={patientQuery}
                    onChange={(value) => {
                      setPatientQuery(value);
                      setPatientCursor(0);
                    }}
                    onKeyDown={(event) => {
                      if (event.key === "ArrowDown") {
                        event.preventDefault();
                        setPatientCursor((at) => Math.min(at + 1, patientChoices.length - 1));
                      } else if (event.key === "ArrowUp") {
                        event.preventDefault();
                        setPatientCursor((at) => Math.max(at - 1, 0));
                      } else if (event.key === "Enter") {
                        const row = patientChoices[patientCursor];

                        if (row !== undefined) {
                          event.preventDefault();
                          setPatient({ id: row.id, name: row.name, phone: row.phone });
                        }
                      }
                    }}
                    placeholder="اسم أو رقم هاتف…"
                    className="w-full"
                  />
                  {/* Nothing is listed before the desk asks: the box is the way in, and
                      the line under it says what to type rather than leaving an empty
                      panel that reads as broken. */}
                  <p className="mt-2 text-[12px] text-[var(--muted)]">
                    {asked ? "النتائج" : "اكتب اسم المريض أو رقم هاتفه كاملًا لعرضه."}
                  </p>
                  <div className="relative mt-1">
                    <div className="max-h-[210px] space-y-1 overflow-y-auto">
                    {patientChoices.map((row, at) => (
                      <button
                        key={row.id}
                        type="button"
                        onClick={() => setPatient({ id: row.id, name: row.name, phone: row.phone })}
                        onMouseEnter={() => setPatientCursor(at)}
                        className={`flex w-full items-center gap-2 border-b px-1 py-2 text-start last:border-b-0 ${
                          at === patientCursor
                            ? "border-[var(--ink)] bg-[var(--line-soft)]"
                            : "border-[var(--wash)] hover:bg-[var(--wash)]"
                        }`}
                      >
                        <div className="min-w-0 flex-1">
                          <p className="break-words text-[14px] font-semibold text-[var(--ink-soft)]">{row.name}</p>
                          <p className="mt-0.5 text-[12px] text-[var(--muted)]" dir="ltr">
                            {row.phone ?? ""}
                          </p>
                        </div>
                        <ChevronLeft size={14} className="shrink-0 text-[var(--muted)]" />
                      </button>
                    ))}
                    {unbookable.length === 0 ? null : (
                      <p className="border-b border-[var(--wash)] px-1 py-2 text-[12px] text-[var(--muted)]">
                        {`${unbookable[0].name} · ${unbookable[0].phone} — حساب مسجّل ولم يأتِ بعد، فلا يمكن حجزه من هنا.`}
                      </p>
                    )}
                    {asked && patientsState === "error" && !adding ? (
                      <div className="border-b border-[var(--wash)] px-1 py-3">
                        <p className="text-[14px] text-[var(--ink-soft)]">
                          تعذّر البحث. اكتب رقم الهاتف كاملًا، أو حدّث الصفحة وحاول مرة أخرى.
                        </p>
                      </div>
                    ) : null}
                    {asked && patientsState === "ready" && patientChoices.length === 0 && unbookable.length === 0 && !adding ? (
                      <div className="border-b border-[var(--wash)] px-1 py-3">
                        <p className="text-[14px] text-[var(--ink-soft)]">لا يوجد مريض بهذا الاسم أو الرقم.</p>
                        <button
                          type="button"
                          onClick={() => {
                            setAdding(true);
                            setNewName(patientQuery.trim());
                            setAddFailure(null);
                          }}
                          className="mt-2 text-[12px] font-semibold text-[var(--brand)] hover:underline"
                        >
                          أضفه الآن واحجز له
                        </button>
                      </div>
                    ) : null}
                    {adding ? (
                      <div className="space-y-2 border-b border-[var(--wash)] px-1 py-3">
                        <p className="text-[14px] font-semibold text-[var(--ink-soft)]">مريض جديد</p>
                        <input
                          value={newName}
                          onChange={(event) => setNewName(event.target.value)}
                          placeholder="الاسم"
                          className="h-9 w-full rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2.5 text-[14px] text-[var(--ink-soft)] focus:border-[var(--brand)] focus:outline-none"
                        />
                        <input
                          value={newPhone}
                          onChange={(event) => setNewPhone(event.target.value)}
                          onBlur={() => {
                            const typed = newPhone.trim();

                            if (typed === "") return;

                            const number = normalisePhone(typed);

                            if ("value" in number && number.value !== "") setNewPhone(number.value);
                          }}
                          dir="ltr"
                          inputMode="tel"
                          placeholder="01xxxxxxxxx"
                          className="h-9 w-full rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2.5 text-[14px] text-[var(--ink-soft)] focus:border-[var(--brand)] focus:outline-none"
                        />
                        {addFailure === null ? null : (
                          <p className="text-[12px] font-semibold text-[var(--alert)]">{addFailure}</p>
                        )}
                        {addNotice === null ? null : (
                          <p className="text-[12px] text-[var(--ink-soft)]">{addNotice}</p>
                        )}
                        <div className="flex gap-2">
                          <button
                            type="button"
                            disabled={addBusy}
                            onClick={() => void addPatient()}
                            className="rounded-[6px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-40"
                          >
                            {addBusy ? "جارٍ الإضافة…" : "أضف واحجز"}
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              setAdding(false);
                              setAddFailure(null);
                            }}
                            className="rounded-[6px] border border-[var(--line-strong)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)]"
                          >
                            إلغاء
                          </button>
                        </div>
                      </div>
                    ) : null}
                    </div>
                    <span
                      aria-hidden="true"
                      className="pointer-events-none absolute inset-x-0 bottom-0 h-5 bg-gradient-to-t from-white to-transparent"
                    />
                  </div>
                </>
              ) : (
                <div className="flex items-baseline gap-2">
                  <p className="text-[14px] font-semibold text-[var(--ink)]">{patient.name}</p>
                  <p className="text-[12px] text-[var(--muted)]" dir="ltr">
                    {patient.phone ?? ""}
                  </p>
                </div>
              )}
            </section>

      <div className="grid items-start gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-7">
          {state === "error" ? (
            <p className="py-4 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل كتالوج المركز</p>
          ) : (
            <div>
              <Step
                index="1"
                label="الفرع"
                active={current === 1}
                value={branchName}
                onChange={() => {
                  setBranchId(null);
                  setSpecialtyName(null);
                  reset();
                }}
              >
                <div className="flex flex-wrap gap-1.5">
                  {/* A booking that answers a follow-up is the visit the doctor sent the
                      patient to: the branch is the examination's branch, carried in the
                      link, and the desk sees it rather than choosing it again. */}
                  {branches
                    .filter(
                      (branch) =>
                        carriedFollowUp === "" || branchId === null || branch.id === branchId,
                    )
                    .map((branch) => (
                      <button
                        key={branch.id}
                        type="button"
                        onClick={() => {
                          setBranchId(branch.id);
                          setSpecialtyName(null);
                          reset();
                        }}
                        className={chip(branchId === branch.id)}
                      >
                        {branch.name}
                      </button>
                    ))}
                </div>
              </Step>

              <Step
                index="2"
                label="التخصص"
                active={current === 2}
                value={specialtyName}
                locked={branchId === null}
                waiting="يُفتح بعد اختيار الفرع."
                onChange={() => {
                  setSpecialtyName(null);
                  reset();
                }}
              >
                <div className="flex flex-wrap gap-1.5">
                  {specialties.map((specialty) => (
                    <button
                      key={specialty.id}
                      type="button"
                      onClick={() => {
                        setSpecialtyName(specialty.name);
                        reset();
                      }}
                      className={chip(specialtyName === specialty.name)}
                    >
                      {specialty.name}
                    </button>
                  ))}
                </div>
              </Step>

              <Step
                index="3"
                label="الطبيب"
                active={current === 3}
                value={doctorName}
                locked={specialtyName === null}
                waiting="يُفتح بعد اختيار التخصص."
                onChange={() => {
                  setDoctorId(null);
                  setOfferingId(null);
                  setSlotId(null);
                }}
              >
                {doctors.length === 0 ? (
                  <p className="pt-0.5 text-[12px] text-[var(--muted)]">لا طبيب في هذا التخصص بهذا الفرع.</p>
                ) : (
                  <div className="flex flex-wrap gap-1.5">
                    {doctors.map((doctor) => (
                      <button
                        key={doctor.id}
                        type="button"
                        onClick={() => {
                          setDoctorId(doctor.id);
                          setOfferingId(null);
                          setSlotId(null);
                        }}
                        className={chip(doctorId === doctor.id)}
                      >
                        {doctor.name}
                      </button>
                    ))}
                  </div>
                )}
              </Step>

              <Step
                index="4"
                label="الخدمة"
                active={current === 4}
                value={
                  chosen === null
                    ? null
                    : `${chosen.serviceName} · ${price(chosen.priceMinor, chosen.currency)} · ${chosen.durationMinutes} د`
                }
                locked={doctorId === null}
                waiting="يُفتح بعد اختيار الطبيب."
                onChange={() => {
                  setOfferingId(null);
                  setSlotId(null);
                }}
              >
                {services.length === 0 ? (
                  <p className="pt-0.5 text-[12px] text-[var(--muted)]">لا خدمات منشورة لهذا الطبيب.</p>
                ) : (
                  <div className="flex flex-wrap gap-1.5">
                    {services.map((service) => (
                      <button
                        key={service.id}
                        type="button"
                        onClick={() => {
                          setOfferingId(service.id);
                          setSlotId(null);
                        }}
                        className={chip(offeringId === service.id)}
                      >
                        {service.serviceName} · {price(service.priceMinor, service.currency)} · {service.durationMinutes} د
                      </button>
                    ))}
                  </div>
                )}
              </Step>

              <Step
                index="5"
                label="الوقت"
                active={current === 5}
                value={slotText}
                onChange={() => setSlotId(null)}
              >
                {offeringId === null ? (
                  <Empty icon={<CalendarPlus size={13} />} title="الأوقات تظهر بعد اختيار الخدمة." />
                ) : slotsState === "loading" ? (
                  <p className="pt-0.5 text-[12px] text-[var(--muted)]">جارٍ قراءة جدول الطبيب…</p>
                ) : slots.length === 0 ? (
                  <p className="pt-0.5 text-[12px] text-[var(--muted)]">
                    لا أوقات متاحة في الأسبوعين القادمين. جرّب خدمة أو طبيبًا آخر.
                  </p>
                ) : (
                  <div className="max-h-[300px] space-y-1.5 overflow-y-auto pe-1">
                    {slotId === null ? (
                      <p className="pb-1 text-[12px] font-semibold text-[var(--ink-soft)]">اختر وقتًا</p>
                    ) : null}
                    {slotDays.map((group) => {
                      // A day is two bands, not one wall: the morning above, the afternoon
                      // below, so the eye has a landmark instead of sixty identical pills.
                      const morning = group.slots.filter((one) => Number(hourOnly(one.startsAt).slice(0, 2)) < 12);
                      const afternoon = group.slots.filter((one) => Number(hourOnly(one.startsAt).slice(0, 2)) >= 12);

                      return (
                        <div key={group.key} className="flex items-start gap-1.5 border-b border-[var(--line-soft)] pb-1.5 last:border-0">
                          <span className="w-[92px] shrink-0 pt-1 text-[12px] text-[var(--muted)]">{group.label}</span>
                          <div className="flex flex-1 flex-col gap-1">
                            {[["ص", morning], ["م", afternoon]].map(([mark, list]) =>
                              (list as typeof group.slots).length === 0 ? null : (
                                <div key={mark as string} className="flex flex-wrap items-center gap-1.5">
                                  <span className="w-3 text-[12px] text-[var(--muted)]">{mark as string}</span>
                                  {(list as typeof group.slots).map((one) => (
                                    <button
                                      key={one.id}
                                      type="button"
                                      onClick={() => setSlotId(one.id)}
                                      className={chip(slotId === one.id)}
                                    >
                                      {hourOnly(one.startsAt)}
                                    </button>
                                  ))}
                                </div>
                              ),
                            )}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </Step>
            </div>
          )}
        </section>

        <div className="space-y-4 xl:col-span-5">
          <section className="panel p-4 sm:p-5">
            <h2 className="mb-2 text-[14px] font-semibold text-[var(--ink)]">ملخّص الحجز</h2>
            <dl className="text-[12px]">
              {([
                ["المريض", patient === null ? "—" : patient.name],
                ["الفرع", branchName ?? "—"],
                ["التخصص", specialtyName ?? "—"],
                ["الطبيب", doctorName ?? "—"],
                ["الخدمة", chosen === null ? "—" : `${chosen.serviceName} · ${chosen.durationMinutes} د`],
                ["الوقت", slotText ?? "—"],
              ] as [string, string][])
                .map(([label, value]) => (
                  <div
                    key={label}
                    className="flex items-baseline justify-between gap-3 border-b border-[var(--wash)] py-1.5 last:border-b-0"
                  >
                    <dt className="text-[12px] text-[var(--muted)]">{label}</dt>
                    <dd className="font-semibold text-[var(--ink-soft)]" dir="auto">
                      {value}
                    </dd>
                  </div>
                ))}
              <div className="flex items-baseline justify-between gap-3 border-t border-[var(--line-soft)] pt-2">
                <dt className="text-[12px] text-[var(--muted)]">السعر يُثبَّت على الحجز</dt>
                <dd className="text-[14px] font-bold text-[var(--ink)]">
                  {chosen === null ? "—" : price(chosen.priceMinor, chosen.currency)}
                </dd>
              </div>
            </dl>

            {/* No phone gate here: this screen books through the centre's own route,
                where the right to take the booking is the grant on the branch. The number
                the product asks for is the patient's, and it is asked for where a patient
                books for themselves. */}
            <button
              type="button"
              disabled={busy || slotId === null || patient === null || providerId === null}
              onClick={() => void confirm()}
              className="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-[6px] bg-[var(--brand)] px-3.5 py-2 text-[12px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-40"
            >
              <CalendarPlus size={14} />
              {busy ? "جارٍ الحجز…" : "تأكيد الحجز"}
            </button>
            {missing === null ? null : <p className="mt-1.5 text-[12px] text-[var(--muted)]">{missing}</p>}
          </section>
        </div>
      </div>
    </div>
  );
}
