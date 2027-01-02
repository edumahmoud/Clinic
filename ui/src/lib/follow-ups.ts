"use client";

import { useCallback, useEffect, useState } from "react";
import { bookingHref as bookingHrefRule } from "./follow-up-link.js";
import { send } from "./centre";

/**
 * The day a doctor asked the patient to come back, as the call centre works it.
 *
 * The doctor decides the day; the phone line rings the patient and books. Those are two
 * acts by two people, so a follow-up is not a booking: it holds no slot and no price, and
 * it stays on this list until somebody books it or says why the patient is not coming.
 *
 * It is worked in the same queue a booking is: one employee takes the row, rings the
 * patient, and books the visit with them on the call. Nothing here is a stage of its own
 * any more - the row carries who holds it and where it has got to, and the queue's own
 * words say the rest.
 */
export type FollowUpState = "pending" | "contacted" | "booked" | "cancelled";

export const FOLLOW_UP_LABEL: Record<FollowUpState, string> = {
  pending: "منتظرة",
  // Rows rung before the queue became one list. They are waiting to be booked, so they
  // read as the queue's own first stage rather than as a stage of their own.
  contacted: "لم يُتصل بعد",
  booked: "اتحجزت",
  cancelled: "ملغاة",
};

export const FOLLOW_UP_TONE: Record<FollowUpState, "gray" | "amber" | "green" | "coral"> = {
  pending: "amber",
  contacted: "gray",
  booked: "green",
  cancelled: "coral",
};

export interface FollowUp {
  id: string;
  patientId: string;
  patientName: string;
  patientPhone: string | null;
  doctorName: string;
  doctorProfileId: string;
  dueOn: string;
  note: string | null;
  state: FollowUpState;
  appointmentId: string;
  offeringId: string | null;
  reference: string | null;
  visitAt: string | null;
  contactedAt: string | null;
  /** Who took the row, if anybody: the queue is worked by one employee per patient. */
  claimedByUserId: string | null;
  claimedByName: string | null;
  claimedByMe: boolean;
  bookedAppointmentId: string | null;
  cancelReason: string | null;
}

interface ApiRow {
  id: string;
  patient_id: string;
  patient_name: string | null;
  patient_phone: string | null;
  doctor_name: string | null;
  doctor_profile_id: string;
  due_on: string;
  note: string | null;
  state: FollowUpState;
  appointment_id: string;
  offering_id: string | null;
  booking_reference: string | null;
  visit_starts_at: string | null;
  contacted_at: string | null;
  claimed_by_user_id?: string | null;
  claimed_by_name?: string | null;
  claimed_by_me?: boolean;
  booked_appointment_id: string | null;
  cancel_reason: string | null;
}

const toFollowUp = (row: ApiRow): FollowUp => ({
  id: row.id,
  patientId: row.patient_id,
  patientName: row.patient_name ?? "—",
  patientPhone: row.patient_phone,
  doctorName: row.doctor_name ?? "—",
  doctorProfileId: row.doctor_profile_id,
  dueOn: row.due_on,
  note: row.note,
  state: row.state,
  appointmentId: row.appointment_id,
  offeringId: row.offering_id,
  reference: row.booking_reference,
  visitAt: row.visit_starts_at,
  contactedAt: row.contacted_at,
  claimedByUserId: row.claimed_by_user_id ?? null,
  claimedByName: row.claimed_by_name ?? null,
  claimedByMe: row.claimed_by_me === true,
  bookedAppointmentId: row.booked_appointment_id,
  cancelReason: row.cancel_reason,
});

/**
 * The list, read by state: the working queue is what is not booked and not dropped, and
 * `cancelled` is there so the reason somebody gave can still be read.
 */
export function useFollowUps(
  providerId: string | null,
  branchId = "",
  state: FollowUpState | "open" = "open",
): { followUps: FollowUp[]; loading: boolean; failed: boolean; reload: () => void } {
  const [followUps, setFollowUps] = useState<FollowUp[]>([]);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setFollowUps([]);
      setLoading(false);

      return;
    }

    let live = true;
    setLoading(true);

    const query = new URLSearchParams();
    if (state !== "open") query.set("state", state);
    if (branchId !== "") query.set("branch_id", branchId);
    const suffix = query.toString() === "" ? "" : `?${query.toString()}`;

    void fetch(`/api/proxy/providers/${providerId}/follow-ups${suffix}`, { cache: "no-store" })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { data?: ApiRow[] }) : null))
      .then((body) => {
        if (!live) return;
        setFailed(body === null);
        setFollowUps((body?.data ?? []).map(toFollowUp));
        setLoading(false);
      })
      .catch(() => {
        if (!live) return;
        setFailed(true);
        setLoading(false);
      });

    return () => {
      live = false;
    };
  }, [providerId, branchId, state, tick]);

  return { followUps, loading, failed, reload };
}

/** «اتكلمنا»: somebody rang the patient. The day is not settled by the call, only that it happened. */
/** «إلغاء»: the patient is not coming, and the reason is kept on the row. */
export const claimFollowUp = async (providerId: string, followUpId: string): Promise<unknown> =>
  send(`providers/${providerId}/follow-ups/${followUpId}/claim`, "POST");

export const releaseFollowUp = async (providerId: string, followUpId: string): Promise<unknown> =>
  send(`providers/${providerId}/follow-ups/${followUpId}/claim`, "DELETE");

export const cancelFollowUp = async (
  providerId: string,
  followUpId: string,
  reason: string,
): Promise<unknown> => send(`providers/${providerId}/follow-ups/${followUpId}/cancelled`, "POST", { reason });

/** «اتحجزت»: the visit the queue produced, named on the row that asked for it. */
export const markBooked = async (
  providerId: string,
  followUpId: string,
  appointmentId: string,
): Promise<unknown> =>
  send(`providers/${providerId}/follow-ups/${followUpId}/booked`, "POST", { appointment_id: appointmentId });

/** The booking screen, opened on the person, the service and the row it answers. */
export const bookingHref = (followUp: FollowUp): string =>
  bookingHrefRule({ id: followUp.id, patientId: followUp.patientId, offeringId: followUp.offeringId });

/** A number the phone line can tap, or null when the row carries none. */
export const telHref = (phone: string | null): string | null => {
  if (phone === null) return null;
  const digits = phone.replace(/[^\d+]/g, "");

  return digits === "" ? null : `tel:${digits}`;
};

/** The follow-up one visit asked for, or null: the doctor's own screen reads this. */
export function useVisitFollowUp(
  providerId: string | null,
  appointmentId: string | null,
): { followUp: FollowUp | null; loading: boolean; unknown: boolean; reload: () => void } {
  const [followUp, setFollowUp] = useState<FollowUp | null>(null);
  const [loading, setLoading] = useState(true);
  // "I could not read it" is not "there is none": a visit whose answer never arrived
  // (a refused read, a route this deployment does not serve) must not be described as a
  // visit with no follow-up. The block says nothing instead of saying something false.
  const [unknown, setUnknown] = useState(false);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "" || appointmentId === null || appointmentId === "") {
      setFollowUp(null);
      setUnknown(false);
      setLoading(false);

      return;
    }

    let live = true;
    setLoading(true);
    setUnknown(false);

    void fetch(`/api/proxy/providers/${providerId}/appointments/${appointmentId}/follow-up`, { cache: "no-store" })
      .then(async (answer) => {
        if (!answer.ok) return { ok: false as const };

        return { ok: true as const, body: (await answer.json()) as { data?: ApiRow | null } };
      })
      .then((answer) => {
        if (!live) return;

        if (!answer.ok) {
          setFollowUp(null);
          setUnknown(true);
          setLoading(false);

          return;
        }

        const row = answer.body.data;
        setFollowUp(row === null || row === undefined ? null : toFollowUp(row));
        setLoading(false);
      })
      .catch(() => {
        if (!live) return;
        setFollowUp(null);
        setUnknown(true);
        setLoading(false);
      });

    return () => {
      live = false;
    };
  }, [providerId, appointmentId, tick]);

  return { followUp, loading, unknown, reload };
}

/** The doctor sets the day the patient comes back, and at most a sentence about why. */
export const setFollowUpDay = async (
  providerId: string,
  appointmentId: string,
  dueOn: string,
  note: string,
): Promise<unknown> =>
  send(`providers/${providerId}/appointments/${appointmentId}/follow-ups`, "POST", {
    due_on: dueOn,
    note: note.trim() === "" ? null : note.trim(),
  });

/**
 * One patient's follow-ups, as the record shows them.
 *
 * The record answers «who is coming back, and when» for the person in front of the desk:
 * every follow-up the centre holds for them, in any state, with the visit it became when
 * somebody booked it. The queue is the work; this is the patient's own history of it.
 */
export interface PatientFollowUp {
  id: string;
  dueOn: string;
  note: string | null;
  state: FollowUpState;
  doctorName: string;
  bookedAppointmentId: string | null;
  bookedReference: string | null;
  bookedAt: string | null;
  cancelReason: string | null;
}

interface ApiPatientRow {
  id: string;
  due_on: string;
  note: string | null;
  state: FollowUpState;
  doctor_name: string | null;
  booked_appointment_id: string | null;
  booked_reference: string | null;
  booked_starts_at: string | null;
  cancel_reason: string | null;
}

export function usePatientFollowUps(
  providerId: string | null,
  patientId: string | null,
): { followUps: PatientFollowUp[]; loading: boolean; failed: boolean; reload: () => void } {
  const [followUps, setFollowUps] = useState<PatientFollowUp[]>([]);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "" || patientId === null || patientId === "") {
      setFollowUps([]);
      setLoading(false);

      return;
    }

    let live = true;
    setLoading(true);

    void fetch(`/api/proxy/providers/${providerId}/patients/${patientId}/follow-ups`, { cache: "no-store" })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { data?: ApiPatientRow[] }) : null))
      .then((body) => {
        if (!live) return;
        setFailed(body === null);
        setFollowUps(
          (body?.data ?? []).map((row) => ({
            id: row.id,
            dueOn: row.due_on,
            note: row.note,
            state: row.state,
            doctorName: row.doctor_name ?? "—",
            bookedAppointmentId: row.booked_appointment_id,
            bookedReference: row.booked_reference,
            bookedAt: row.booked_starts_at,
            cancelReason: row.cancel_reason,
          })),
        );
        setLoading(false);
      })
      .catch(() => {
        if (!live) return;
        setFailed(true);
        setLoading(false);
      });

    return () => {
      live = false;
    };
  }, [providerId, patientId, tick]);

  return { followUps, loading, failed, reload };
}
