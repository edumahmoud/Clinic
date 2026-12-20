"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

import type { ActionState } from "./catalogue";

function failure(status: number, errors?: Record<string, string[]>, reason?: string): ActionState {
  const field = errors === undefined ? undefined : Object.keys(errors)[0];

  return {
    ok: false,
    field,
    message: status === 0 ? "unreachable" : (reason ?? (field === undefined ? "failed" : "invalid")),
  };
}

function text(form: FormData, key: string): string {
  const value = form.get(key);

  return typeof value === "string" ? value.trim() : "";
}

export async function createBranch(provider: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/branches`, {
    method: "POST",
    token,
    body: {
      code: text(form, "code"),
      name: text(form, "name"),
      city: text(form, "city") === "" ? null : text(form, "city"),
      phone: text(form, "phone") === "" ? null : text(form, "phone"),
      address_line: text(form, "address_line") === "" ? null : text(form, "address_line"),
      timezone: text(form, "timezone") === "" ? null : text(form, "timezone"),
    },
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/branches");

  return { ok: true };
}

export async function updateBranch(provider: string, branch: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/branches/${branch}`, {
    method: "PATCH",
    token,
    body: {
      name: text(form, "name"),
      city: text(form, "city") === "" ? null : text(form, "city"),
      phone: text(form, "phone") === "" ? null : text(form, "phone"),
      address_line: text(form, "address_line") === "" ? null : text(form, "address_line"),
      status: text(form, "status") === "" ? "active" : text(form, "status"),
    },
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/branches");

  return { ok: true };
}
