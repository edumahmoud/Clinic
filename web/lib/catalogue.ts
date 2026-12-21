import { apiFetch } from "./api";
import type { Membership } from "./session";

export type CatalogueService = {
  id: string;
  service_code: string;
  name_ar: string;
  name_en: string;
  description_ar: string | null;
  description_en: string | null;
  kind: "direct" | "treatment" | "followup";
  duration_minutes: number;
  sessions: number | null;
  price_minor: number | null;
  currency: string;
  category_id: string | null;
  status: "active" | "paused" | "retired";
  photo_url: string | null;
};

export type CatalogueCategory = {
  id: string;
  name: string;
  sort_order: number;
  is_active: boolean;
};

export type CatalogueSpecialty = {
  id: string;
  name: string;
  sort_order: number;
  is_active: boolean;
  doctors_count: number;
};

export type CatalogueDoctor = { id: string; name: string; specialty: string | null };

export type CatalogueBranch = {
  id: string;
  code: string;
  name: string;
  city: string | null;
  status: string;
};

export type Catalogue = {
  services: CatalogueService[];
  categories: CatalogueCategory[];
  specialties: CatalogueSpecialty[];
  doctors: CatalogueDoctor[];
  branches: CatalogueBranch[];
};

const EMPTY: Catalogue = {
  services: [],
  categories: [],
  specialties: [],
  doctors: [],
  branches: [],
};

/** The provider the screens work in: the first membership that is active. */
export function primaryProvider(memberships: Membership[]): Membership | null {
  return memberships.find((membership) => membership.membership_status === "active") ?? memberships[0] ?? null;
}

export async function loadCatalogue(token: string, providerId: string): Promise<Catalogue> {
  const result = await apiFetch<Partial<Catalogue>>(`/api/v1/providers/${providerId}/catalogue`, { token });

  if (!result.ok) {
    return EMPTY;
  }

  return {
    services: result.data.services ?? [],
    categories: result.data.categories ?? [],
    specialties: result.data.specialties ?? [],
    doctors: result.data.doctors ?? [],
    branches: result.data.branches ?? [],
  };
}

/** Minor units to the digits a person types: 90000 → "900.00". */
export function priceToInput(minor: number | null): string {
  return minor === null ? "" : (minor / 100).toFixed(2);
}

/** What a person typed back to minor units, or null when the field was left empty. */
export function inputToMinor(value: string): number | null {
  const trimmed = value.trim();

  if (trimmed === "") {
    return null;
  }

  const amount = Number(trimmed.replace(",", "."));

  return Number.isFinite(amount) ? Math.round(amount * 100) : null;
}

export type Offering = {
  id: string;
  service_id: string;
  doctor_profile_id: string;
  branch_id: string | null;
  booking_mode: "instant" | "approval";
  duration_minutes: number;
  price_minor: number;
  currency: string;
  collection_policy: "online_required" | "pay_at_clinic" | "either";
};

/** The offerings, from the catalogue the API already answers for any member. */
export async function loadOfferings(token: string, providerId: string): Promise<Offering[]> {
  const result = await apiFetch<{ offerings?: Offering[] }>(`/api/v1/providers/${providerId}/services`, {
    token,
  });

  return result.ok ? (result.data.offerings ?? []) : [];
}

export type ScheduleRule = {
  weekday: number;
  local_start: string;
  local_end: string;
  break_start: string | null;
  break_end: string | null;
};

export type PublishedSchedule = {
  offering_id: string;
  schedule_version: number;
  timezone: string;
  rules: ScheduleRule[];
};

/** The published week of one doctor's offerings, keyed by offering. Only published
 * versions answer: a draft is an internal working copy. */
export async function loadSchedules(
  token: string,
  providerId: string,
  doctorId: string,
): Promise<Map<string, PublishedSchedule>> {
  const result = await apiFetch<{
    schedules?: Array<{
      offering_id: string;
      schedule_version: number;
      timezone: string;
      rules?: Array<{
        weekday: number;
        local_start: string;
        local_end: string;
        break_start: string | null;
        break_end: string | null;
      }>;
    }>;
  }>(`/api/v1/providers/${providerId}/doctors/${doctorId}/schedule`, { token });

  const map = new Map<string, PublishedSchedule>();

  if (!result.ok) {
    return map;
  }

  for (const schedule of result.data.schedules ?? []) {
    map.set(schedule.offering_id, {
      offering_id: schedule.offering_id,
      schedule_version: schedule.schedule_version,
      timezone: schedule.timezone,
      rules: (schedule.rules ?? []).map((rule) => ({
        weekday: rule.weekday,
        local_start: rule.local_start,
        local_end: rule.local_end,
        break_start: rule.break_start,
        break_end: rule.break_end,
      })),
    });
  }

  return map;
}
