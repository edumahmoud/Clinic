"use client";

import { useCallback, useEffect, useState } from "react";
import { send } from "./centre";
import { time12 } from "./format";

/**
 * The patients waiting to hear whether their new time is agreed.
 *
 * The app only asks; a person in the centre answers. Until somebody answers, the visit
 * has not moved - the time the patient holds is the time they were told - so this list is
 * the only place the request exists.
 */
export interface MoveRequest {
  id: string;
  appointmentId: string;
  patientName: string;
  patientPhone: string | null;
  reference: string | null;
  currentAt: string;
  requestedAt: string;
  createdAt: string;
}

interface ApiRow {
  id: string;
  appointment_id: string;
  patient_name: string | null;
  patient_phone: string | null;
  booking_reference: string | null;
  current_starts_at: string;
  requested_starts_at: string;
  created_at: string;
}

const toRequest = (row: ApiRow): MoveRequest => ({
  id: row.id,
  appointmentId: row.appointment_id,
  patientName: row.patient_name ?? "—",
  patientPhone: row.patient_phone,
  reference: row.booking_reference,
  currentAt: row.current_starts_at,
  requestedAt: row.requested_starts_at,
  createdAt: row.created_at,
});

/** The queue, reloaded on demand: the answer changes it, and so does the next patient. */
export function useMoveRequests(
  providerId: string | null,
  branchId = "",
): { requests: MoveRequest[]; loading: boolean; failed: boolean; reload: () => void } {
  const [requests, setRequests] = useState<MoveRequest[]>([]);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setRequests([]);
      setLoading(false);

      return;
    }

    let live = true;
    setLoading(true);
    const query = branchId === "" ? "" : `?branch_id=${encodeURIComponent(branchId)}`;

    void fetch(`/api/proxy/providers/${providerId}/reschedule-requests${query}`, { cache: "no-store" })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { data?: ApiRow[] }) : null))
      .then((body) => {
        if (!live) return;
        setFailed(body === null);
        setRequests((body?.data ?? []).map(toRequest));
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
  }, [providerId, branchId, tick]);

  return { requests, loading, failed, reload };
}

/** The centre's answer: «موافق» moves the visit, «مرفوض» leaves it where it is. */
export const decideMove = async (
  providerId: string,
  requestId: string,
  decision: "approve" | "reject",
): Promise<unknown> =>
  send(`providers/${providerId}/reschedule-requests/${requestId}/${decision}`, "POST");

/** The two times, in the branch's clock, the way the rest of the desk reads them. */
export const moveTimes = (request: MoveRequest): { from: string; to: string } => ({
  from: time12(request.currentAt),
  to: time12(request.requestedAt),
});
