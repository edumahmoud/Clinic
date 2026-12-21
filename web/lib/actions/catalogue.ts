"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type ActionState = {
  ok: boolean;
  message?: string;
  field?: string;
};

function failure(status: number, errors?: Record<string, string[]>, reason?: string): ActionState {
  const field = errors === undefined ? undefined : Object.keys(errors)[0];

  return {
    ok: false,
    field,
    message:
      status === 0
        ? "unreachable"
        : (field !== undefined && errors?.[field]?.[0] !== undefined
            ? errors[field][0]
            : (reason ?? "failed")),
  };
}

function text(form: FormData, key: string): string {
  const value = form.get(key);

  return typeof value === "string" ? value.trim() : "";
}

function optional(form: FormData, key: string): string | null {
  const value = text(form, key);

  return value === "" ? null : value;
}

function minor(form: FormData, key: string): number | null {
  const value = text(form, key);

  if (value === "") {
    return null;
  }

  const amount = Number(value.replace(",", "."));

  return Number.isFinite(amount) ? Math.round(amount * 100) : null;
}

function integer(form: FormData, key: string): number | null {
  const value = text(form, key);

  if (value === "") {
    return null;
  }

  const parsed = Number.parseInt(value, 10);

  return Number.isFinite(parsed) ? parsed : null;
}

function servicePayload(form: FormData): Record<string, unknown> {
  return {
    service_code: text(form, "service_code"),
    name_ar: text(form, "name_ar"),
    name_en: text(form, "name_en"),
    description_ar: optional(form, "description_ar"),
    description_en: optional(form, "description_en"),
    kind: text(form, "kind") === "" ? "direct" : text(form, "kind"),
    default_duration_minutes: integer(form, "duration_minutes"),
    default_sessions: integer(form, "sessions"),
    list_price_minor: minor(form, "price"),
    category_id: optional(form, "category_id"),
  };
}

export async function createService(provider: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/services`, {
    method: "POST",
    token,
    body: servicePayload(form),
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/services");

  return { ok: true };
}

export async function updateService(provider: string, service: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const payload = servicePayload(form);
  const status = text(form, "status");

  const result = await apiFetch(`/api/v1/providers/${provider}/services/${service}`, {
    method: "PATCH",
    token,
    body: status === "" ? payload : { ...payload, status },
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/services");

  return { ok: true };
}

export async function uploadServicePhoto(provider: string, service: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const file = form.get("photo");

  if (!(file instanceof File) || file.size === 0) {
    return { ok: false, message: "photo_missing" };
  }

  const body = new FormData();
  body.set("photo", file);

  const result = await apiFetch(`/api/v1/providers/${provider}/services/${service}/photo`, {
    method: "POST",
    token,
    form: body,
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/services");

  return { ok: true };
}

export async function createSpecialty(provider: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/specialties`, {
    method: "POST",
    token,
    body: {
      name: text(form, "name"),
      sort_order: integer(form, "sort_order") ?? 0,
      is_active: text(form, "is_active") !== "0",
    },
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/specialties");

  return { ok: true };
}

export async function updateSpecialty(provider: string, specialty: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const body: Record<string, unknown> = {
    name: text(form, "name"),
    sort_order: integer(form, "sort_order") ?? 0,
    is_active: text(form, "is_active") !== "0",
  };

  const result = await apiFetch(`/api/v1/providers/${provider}/specialties/${specialty}`, {
    method: "PATCH",
    token,
    body,
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/specialties");

  return { ok: true };
}

export async function createOffering(provider: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/offerings`, {
    method: "POST",
    token,
    body: {
      doctor_profile_id: text(form, "doctor_profile_id"),
      provider_service_id: text(form, "provider_service_id"),
      branch_id: optional(form, "branch_id"),
      booking_mode: text(form, "booking_mode") === "" ? "instant" : text(form, "booking_mode"),
      collection_policy: text(form, "collection_policy") === "" ? "pay_at_clinic" : text(form, "collection_policy"),
      duration_minutes: integer(form, "duration_minutes"),
      price_minor: minor(form, "price"),
      currency: text(form, "currency") === "" ? "EGP" : text(form, "currency"),
    },
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/offerings");

  return { ok: true };
}

/** One change the linkage screen stages: a new link, a switched-off one, or new numbers. */
export type LinkChange =
  | {
      op: "create";
      doctor_profile_id: string;
      provider_service_id: string;
      branch_id: string | null;
      duration_minutes: number;
      price_minor: number;
      booking_mode: string;
      collection_policy: string;
    }
  | {
      op: "update";
      offering: string;
      duration_minutes?: number;
      price_minor?: number;
      status?: "active" | "inactive";
    };

/** The whole diff of one visit to the linkage screen, written link by link. */
export async function saveOfferingLinks(provider: string, changes: LinkChange[]): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  for (const change of changes) {
    const result =
      change.op === "create"
        ? await apiFetch(`/api/v1/providers/${provider}/offerings`, {
            method: "POST",
            token,
            body: {
              doctor_profile_id: change.doctor_profile_id,
              provider_service_id: change.provider_service_id,
              branch_id: change.branch_id,
              duration_minutes: change.duration_minutes,
              price_minor: change.price_minor,
              booking_mode: change.booking_mode,
              collection_policy: change.collection_policy,
            },
          })
        : await apiFetch(`/api/v1/providers/${provider}/offerings/${change.offering}`, {
            method: "PATCH",
            token,
            body: {
              ...(change.duration_minutes === undefined ? {} : { duration_minutes: change.duration_minutes }),
              ...(change.price_minor === undefined ? {} : { price_minor: change.price_minor }),
              ...(change.status === undefined ? {} : { status: change.status }),
            },
          });

    if (!result.ok) {
      return failure(result.status, result.errors, result.reason);
    }
  }

  revalidatePath("/app/offerings");

  return { ok: true };
}
