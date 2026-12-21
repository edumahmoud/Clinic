"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type Offer = {
  id: string;
  name: string;
  kind: "percent" | "amount";
  percent_off: number | null;
  amount_off_minor: number | null;
  scope: "all" | "service" | "doctor" | "branch";
  provider_service_id: string | null;
  doctor_profile_id: string | null;
  branch_id: string | null;
  starts_at: string;
  ends_at: string;
  max_uses: number | null;
  used_count: number;
  status: string;
};

export type OfferForm = {
  services: Array<{ id: string; name_ar: string }>;
  doctors: Array<{ id: string; name: string | null }>;
  branches: Array<{ id: string; name: string }>;
};

export async function loadOffers(
  provider: string,
): Promise<{ ok: boolean; offers: Offer[]; form: OfferForm }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, offers: [], form: { services: [], doctors: [], branches: [] } };
  }

  const result = await apiFetch<{ data?: Offer[] } & OfferForm>(`/api/v1/providers/${provider}/offers`, { token });

  if (!result.ok) {
    return { ok: false, offers: [], form: { services: [], doctors: [], branches: [] } };
  }

  return {
    ok: true,
    offers: result.data.data ?? [],
    form: {
      services: result.data.services ?? [],
      doctors: result.data.doctors ?? [],
      branches: result.data.branches ?? [],
    },
  };
}

export async function createOffer(
  provider: string,
  input: {
    name: string;
    kind: "percent" | "amount";
    percent: string;
    amount: string;
    scope: "all" | "service" | "doctor" | "branch";
    service: string;
    doctor: string;
    branch: string;
    startsAt: string;
    endsAt: string;
    maxUses: string;
  },
): Promise<{ ok: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}/offers`, {
    method: "POST",
    token,
    body: {
      name: input.name,
      kind: input.kind,
      percent: input.kind === "percent" ? Number(input.percent) : null,
      amount: input.kind === "amount" ? Number(input.amount) : null,
      scope: input.scope,
      provider_service_id: input.scope === "service" ? input.service : null,
      doctor_profile_id: input.scope === "doctor" ? input.doctor : null,
      branch_id: input.scope === "branch" ? input.branch : null,
      starts_at: input.startsAt,
      ends_at: input.endsAt,
      max_uses: input.maxUses.trim() === "" ? null : Number(input.maxUses),
    },
  });

  if (result.ok) {
    revalidatePath("/app/offers");
  }

  return result.ok ? { ok: true } : { ok: false, message: result.reason ?? "failed" };
}

export async function setOfferStatus(
  provider: string,
  offer: string,
  status: "active" | "paused",
): Promise<{ ok: boolean }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}/offers/${offer}`, {
    method: "PATCH",
    token,
    body: { status },
  });

  if (result.ok) {
    revalidatePath("/app/offers");
  }

  return { ok: result.ok };
}
