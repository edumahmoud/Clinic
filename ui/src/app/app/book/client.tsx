"use client";

import { CalendarPlus, Check, UserRound } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { PageHeader, SearchInput } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { bookSlot, useMarketCatalogue, useOfferingSlots } from "@/lib/centre";
import { price, time12 } from "@/lib/format";
import { useProviderPatients } from "@/lib/visits";

const dayOffset = (days: number): string =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo", year: "numeric", month: "2-digit", day: "2-digit" }).format(
    new Date(Date.now() + days * 86_400_000),
  );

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
  const { providerId } = useSession();
  const { toast } = useToast();
  const { offerings, branches, specialties, state } = useMarketCatalogue(providerId);

  const [patientQuery, setPatientQuery] = useState("");
  const { patients, state: patientsState } = useProviderPatients(providerId, patientQuery);
  const [patient, setPatient] = useState<{ id: string; name: string; phone: string | null } | null>(null);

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

    for (const slot of slots) {
      const at = new Date(slot.startsAt.replace(" ", "T") + "Z");
      const key = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Africa/Cairo",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
      }).format(at);
      const label = new Intl.DateTimeFormat("ar-EG", {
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

    return groups;
  }, [slots]);

  const reset = () => {
    setDoctorId(null);
    setOfferingId(null);
    setSlotId(null);
  };

  const confirm = async () => {
    if (slotId === null || patient === null) return;

    setBusy(true);
    try {
      const answer = await bookSlot(slotId, patient.id);
      toast(
        "تم الحجز",
        `${patient.name} · ${chosen?.serviceName ?? ""} · ${answer.booking_reference ?? ""}${
          answer.status === undefined ? "" : ` · ${answer.status}`
        }`,
        "success",
      );
      setSlotId(null);
      reloadSlots();
    } catch (error) {
      const reason = error instanceof Error ? error.message : "";
      toast(
        "لم يُحجز",
        reason === "slot_taken" || reason === "slot_unavailable"
          ? "الموعد اتاخد من حد تاني. اختر وقتًا غيره."
          : "رفض الخادم الحجز. راجع الاختيارات والصلاحية.",
        "warning",
      );
      reloadSlots();
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الحجز"
        title="حجز موعد لمريض"
        subtitle="فرع، تخصص، طبيب، خدمة، ثم وقت من جدول الطبيب المنشور."
      />

      <div className="grid items-start gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-4">
          <h2 className="mb-3 flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
            <UserRound size={16} className="text-[#9aa59f]" />
            المريض
          </h2>

          <SearchInput value={patientQuery} onChange={setPatientQuery} placeholder="اسم أو رقم هاتف…" className="w-full" />

          <div className="mt-2 space-y-1.5">
            {patients.map((row) => (
              <button
                key={row.id}
                type="button"
                onClick={() => setPatient({ id: row.id, name: row.name, phone: row.phone })}
                className={
                  patient?.id === row.id
                    ? "flex w-full items-center gap-2 rounded-xl border border-[var(--brand)] bg-[var(--brand-soft)] px-3 py-2 text-start"
                    : "flex w-full items-center gap-2 rounded-xl border border-[#e6ebe6] px-3 py-2 text-start hover:bg-[var(--brand-tint)]"
                }
              >
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[12.5px] font-bold text-[#26332e]">{row.name}</p>
                  <p className="truncate text-[10.5px] text-[#8b9690]" dir="ltr">
                    {row.phone ?? ""}
                  </p>
                </div>
                {patient?.id === row.id ? <Check size={14} className="text-[var(--brand)]" /> : null}
              </button>
            ))}
            {patientsState === "ready" && patients.length === 0 ? (
              <p className="py-4 text-center text-[11.5px] text-[#8b9690]">
                لا مريض بهذا الاسم. المريض الجديد يُسجَّل من مكتب الاستقبال أولًا.
              </p>
            ) : null}
          </div>
        </section>

        <section className="panel p-4 sm:p-5 xl:col-span-8">
          {state === "error" ? (
            <p className="py-6 text-center text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل كتالوج المركز</p>
          ) : (
            <div className="space-y-4">
              <div>
                <p className="mb-1.5 text-[11.5px] font-semibold text-[#77837d]">١. الفرع</p>
                <div className="flex flex-wrap gap-1.5">
                  {branches.map((branch) => (
                    <button
                      key={branch.id}
                      type="button"
                      onClick={() => {
                        setBranchId(branch.id);
                        setSpecialtyName(null);
                        reset();
                      }}
                      className={
                        branchId === branch.id
                          ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                          : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
                      }
                    >
                      {branch.name}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <p className="mb-1.5 text-[11.5px] font-semibold text-[#77837d]">٢. التخصص</p>
                <div className="flex flex-wrap gap-1.5">
                  {branchId === null ? (
                    <span className="text-[11.5px] text-[var(--muted)]">اختر الفرع أولًا.</span>
                  ) : null}
                  {specialties.map((specialty) => (
                    <button
                      key={specialty.id}
                      type="button"
                      disabled={branchId === null}
                      onClick={() => {
                        setSpecialtyName(specialty.name);
                        reset();
                      }}
                      className={
                        specialtyName === specialty.name
                          ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                          : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)] disabled:opacity-40"
                      }
                    >
                      {specialty.name}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <p className="mb-1.5 text-[11.5px] font-semibold text-[#77837d]">٣. الطبيب</p>
                <div className="flex flex-wrap gap-1.5">
                  {doctors.map((doctor) => (
                    <button
                      key={doctor.id}
                      type="button"
                      disabled={specialtyName === null}
                      onClick={() => {
                        setDoctorId(doctor.id);
                        setOfferingId(null);
                        setSlotId(null);
                      }}
                      className={
                        doctorId === doctor.id
                          ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                          : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)] disabled:opacity-40"
                      }
                    >
                      {doctor.name}
                    </button>
                  ))}
                  {specialtyName === null ? (
                    <span className="text-[11.5px] text-[var(--muted)]">اختر التخصص أولًا.</span>
                  ) : doctors.length === 0 ? (
                    <span className="text-[11.5px] text-[var(--muted)]">لا طبيب في هذا التخصص بهذا الفرع.</span>
                  ) : null}
                </div>
              </div>

              <div>
                <p className="mb-1.5 text-[11.5px] font-semibold text-[#77837d]">٤. الخدمة</p>
                <div className="flex flex-wrap gap-1.5">
                  {doctorId === null ? (
                    <span className="text-[11.5px] text-[var(--muted)]">اختر الطبيب أولًا.</span>
                  ) : services.length === 0 ? (
                    <span className="text-[11.5px] text-[var(--muted)]">لا خدمات منشورة لهذا الطبيب.</span>
                  ) : null}
                  {services.map((service) => (
                    <button
                      key={service.id}
                      type="button"
                      disabled={doctorId === null}
                      onClick={() => {
                        setOfferingId(service.id);
                        setSlotId(null);
                      }}
                      className={
                        offeringId === service.id
                          ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                          : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)] disabled:opacity-40"
                      }
                    >
                      {service.serviceName} · {price(service.priceMinor, service.currency)} · {service.durationMinutes} د
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <p className="mb-1.5 text-[11.5px] font-semibold text-[#77837d]">٥. الوقت</p>
                {offeringId === null ? (
                  <p className="text-[11.5px] text-[#8b9690]">اختر خدمة لعرض الأوقات المتاحة.</p>
                ) : slotsState === "loading" ? (
                  <p className="text-[11.5px] text-[#8b9690]">جارٍ قراءة جدول الطبيب…</p>
                ) : slots.length === 0 ? (
                  <p className="text-[11.5px] text-[#8b9690]">لا أوقات متاحة في الأسبوعين القادمين. جرّب خدمة أو طبيبًا آخر.</p>
                ) : (
                  <div className="max-h-[260px] space-y-1.5 overflow-y-auto pe-1">
                    {slotDays.map((group) => (
                      <div key={group.key} className="flex flex-wrap items-center gap-1.5">
                        <span className="w-[92px] shrink-0 text-[11px] text-[var(--muted)]">{group.label}</span>
                        {group.slots.map((slot) => {
                          const time = new Intl.DateTimeFormat("en-GB", {
                            timeZone: "Africa/Cairo",
                            hour: "2-digit",
                            minute: "2-digit",
                            hour12: false,
                          }).format(new Date(slot.startsAt.replace(" ", "T") + "Z"));

                          return (
                            <button
                              key={slot.id}
                              type="button"
                              onClick={() => setSlotId(slot.id)}
                              className={
                                slotId === slot.id
                                  ? "rounded-lg bg-[var(--brand)] px-2.5 py-1 text-[11.5px] font-semibold text-white"
                                  : "rounded-lg border border-[var(--line-strong)] px-2.5 py-1 text-[11.5px] font-semibold text-[var(--ink-soft)] hover:bg-[var(--brand-soft)]"
                              }
                            >
                              {time12(time)}
                            </button>
                          );
                        })}
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="flex flex-wrap items-center gap-2 border-t border-[#eef2ee] pt-3">
                <div className="min-w-0 flex-1 text-[11.5px] text-[#77837d]">
                  {patient === null ? "اختر المريض أولًا." : `المريض: ${patient.name}`}
                  {chosen === null ? "" : ` · ${chosen.serviceName} · ${price(chosen.priceMinor, chosen.currency)}`}
                </div>
                <span className="text-[11.5px] text-[var(--muted)]">السعر يُثبَّت على الحجز</span>
                <button
                  type="button"
                  disabled={busy || slotId === null || patient === null}
                  onClick={() => void confirm()}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-50"
                >
                  <CalendarPlus size={14} />
                  {busy ? "جارٍ الحجز…" : "تأكيد الحجز"}
                </button>
              </div>
            </div>
          )}
        </section>
      </div>
    </div>
  );
}
