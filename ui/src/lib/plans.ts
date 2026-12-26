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
): {
  plans: TreatmentPlan[];
  state: "idle" | "loading" | "ready" | "failed";
  reload: () => void;
} => {
  const [plans, setPlans] = useState<TreatmentPlan[]>([]);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "failed">("idle");
  // Opening a plan and adding an item both change what this read answers, so the screen
  // asks again rather than patching its own copy: the counter is the API's.
  const [asked, setAsked] = useState(0);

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
  }, [providerId, patientId, asked]);

  return { plans, state, reload: () => setAsked((one) => one + 1) };
};

/** A refusal the API wrote for a person: the reason code, and the sentence it sent. */
export class PlanRefused extends Error {
  readonly reason: string | null;

  constructor(reason: string | null) {
    super(reason ?? "refused");
    this.name = "PlanRefused";
    this.reason = reason;
  }
}

const write = async (path: string, body: unknown): Promise<{ id: string }> => {
  const answer = await fetch(`/api/proxy/${path}`, {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "application/json" },
    body: JSON.stringify(body),
  });
  const payload = (await answer.json().catch(() => null)) as { id?: string; reason?: string; message?: string } | null;

  if (!answer.ok) {
    throw new PlanRefused(payload?.reason ?? payload?.message ?? null);
  }

  return { id: String(payload?.id ?? "") };
};

/**
 * The doctor opens a plan for the patient he is treating.
 *
 * The doctor and the branch come from the visit, so the plan is hung on the day the
 * patient was actually seen rather than on whatever the screen happens to show.
 */
export const openPlan = async (
  providerId: string,
  patientId: string,
  doctorProfileId: string,
  branchId: string | null,
): Promise<string> => {
  const answer = await write(`providers/${providerId}/treatment-plans`, {
    patient_id: patientId,
    doctor_profile_id: doctorProfileId,
    branch_id: branchId,
  });

  return answer.id;
};

/** One service the plan will take, how many sessions of it, and its price as booked. */
export const addPlanItem = async (
  providerId: string,
  planId: string,
  item: { providerServiceId: string; sessions: number; priceMinor: number | null },
): Promise<string> => {
  const answer = await write(`providers/${providerId}/treatment-plans/${planId}/items`, {
    provider_service_id: item.providerServiceId,
    sessions: item.sessions,
    ...(item.priceMinor === null ? {} : { price_minor: item.priceMinor }),
  });

  return answer.id;
};
