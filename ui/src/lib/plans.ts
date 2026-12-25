"use client";

import { useEffect, useState } from "react";

/**
 * A patient's treatment plan, as the visit screen reads it.
 *
 * The counter is the API's: it reads the visits hanging on each item, so the console and
 * the app cannot disagree about how far a plan has got.
 */
export type PlanItem = {
  id: string;
  provider_service_id: string;
  name_ar: string | null;
  name_en: string | null;
  kind: string;
  sessions: number;
  booked: number;
  completed: number;
  price_minor: number | null;
  currency: string | null;
  status: string;
};

export type TreatmentPlan = {
  id: string;
  patient_id: string;
  patient_name: string;
  doctor_profile_id: string;
  doctor_name: string;
  status: string;
  opened_at: string | null;
  items: PlanItem[];
};

export const usePatientPlans = (
  providerId: string | null,
  patientId: string | null,
): { plans: TreatmentPlan[]; state: "idle" | "loading" | "ready" | "failed" } => {
  const [plans, setPlans] = useState<TreatmentPlan[]>([]);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "failed">("idle");

  useEffect(() => {
    if (providerId === null || patientId === null) {
      setPlans([]);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    fetch(`/api/proxy/providers/${providerId}/patients/${patientId}/treatment-plans`, {
      cache: "no-store",
    })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { data?: TreatmentPlan[] }) : null))
      .then((body) => {
        if (!live) return;
        setPlans(body?.data ?? []);
        setState(body === null ? "failed" : "ready");
      })
      .catch(() => {
        if (live) setState("failed");
      });

    return () => {
      live = false;
    };
  }, [providerId, patientId]);

  return { plans, state };
};
