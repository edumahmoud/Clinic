"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

import type { ActionState } from "./catalogue";

export type ResetState = { ok: boolean; password?: string; message?: string };

function text(form: FormData, key: string): string {
  const value = form.get(key);

  return typeof value === "string" ? value.trim() : "";
}

function failure(status: number, errors?: Record<string, string[]>, reason?: string): ActionState {
  const field = errors === undefined ? undefined : Object.keys(errors)[0];

  return { ok: false, field, message: status === 0 ? "unreachable" : (reason ?? "failed") };
}

export async function createMember(provider: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const role = text(form, "role");
  const body: Record<string, unknown> = {
    name: text(form, "name"),
    email: text(form, "email"),
    password: text(form, "password"),
    role,
    branch_id: text(form, "branch_id") === "" ? null : text(form, "branch_id"),
    capabilities: form.getAll("capabilities").map(String),
  };

  if (role === "booking_employee" && text(form, "job_title") !== "") {
    body.job_title = text(form, "job_title");
  }

  if (role === "doctor") {
    if (text(form, "syndicate_number") !== "") {
      body.syndicate_number = text(form, "syndicate_number");
    }

    if (text(form, "specialty_id") !== "") {
      body.specialty_id = text(form, "specialty_id");
    }
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/members`, {
    method: "POST",
    token,
    body,
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/team");

  return { ok: true };
}

export async function updateMember(provider: string, membership: string, form: FormData): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const body: Record<string, unknown> = {
    name: text(form, "name"),
    email: text(form, "email"),
    capabilities: form.getAll("capabilities").map(String),
  };

  const license = text(form, "license");

  if (license !== "") {
    body.license = license;
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/members/${membership}`, {
    method: "PATCH",
    token,
    body,
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/team");

  return { ok: true };
}

export async function setMemberStatus(
  provider: string,
  membership: string,
  action: "suspend" | "activate",
): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/members/${membership}/${action}`, {
    method: "POST",
    token,
  });

  if (!result.ok) {
    return failure(result.status, result.errors, result.reason);
  }

  revalidatePath("/app/team");

  return { ok: true };
}

export async function resetMemberPassword(provider: string, membership: string): Promise<ResetState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ temporary_password: string }>(
    `/api/v1/providers/${provider}/members/${membership}/reset-password`,
    { method: "POST", token },
  );

  if (!result.ok) {
    return { ok: false, message: result.reason ?? "failed" };
  }

  return { ok: true, password: result.data.temporary_password };
}
