"use client";

import { send } from "./centre";

/**
 * The team's writes.
 *
 * Adding a member, changing their role or their capabilities, and switching them off are
 * the API's own routes: `POST providers/{provider}/members`, `PATCH .../members/{id}` and
 * the suspend/activate pair. The screen sends what the manager chose and shows what the
 * API answers; nothing here decides who may hold what - the server does, including the
 * rule that a member cannot grant more than he holds.
 */

export type Capability = "finance" | "collection" | "clinical" | "staff" | "reports" | "operations" | "booking" | "calls";

export const CAPABILITIES: { key: Capability; label: string }[] = [
  { key: "operations", label: "العمليات اليومية" },
  { key: "booking", label: "الحجز" },
  { key: "calls", label: "مكالمات الكول سنتر" },
  { key: "finance", label: "المالية" },
  { key: "collection", label: "التحصيل" },
  { key: "clinical", label: "السجلات الطبية" },
  { key: "reports", label: "التقارير" },
  { key: "staff", label: "إدارة الفريق" },
];

export const ROLES: { key: string; label: string; preset: string }[] = [
  { key: "provider_supervisor", label: "مدير المركز", preset: "" },
  { key: "booking_employee", label: "استقبال", preset: "reception" },
  { key: "booking_employee:call", label: "كول سنتر", preset: "call_center" },
  { key: "doctor", label: "طبيب", preset: "doctor" },
  { key: "accountant", label: "محاسب", preset: "accountant" },
];

export interface AddMemberBody {
  email?: string;
  name?: string;
  password?: string;
  phone?: string;
  role: string;
  preset?: string;
  capabilities?: Capability[];
  branch_id?: string | null;
  job_title?: string | null;
  syndicate_number?: string | null;
  specialty_id?: string | null;
}

export const addMember = async (providerId: string, body: AddMemberBody): Promise<unknown> =>
  send(`providers/${providerId}/members`, "POST", body);

export const updateMember = async (
  providerId: string,
  membershipId: string,
  body: {
    role?: string;
    post?: string;
    capabilities?: Capability[];
    name?: string;
    email?: string;
    license?: string;
    specialty_id?: string | null;
    // The employee's login identity. The API writes it on their own user row, in the
    // same E.164 shape the add path takes, and refuses a number another account holds.
    phone?: string;
  },
): Promise<unknown> => send(`providers/${providerId}/members/${membershipId}`, "PATCH", body);

/**
 * Which branches a member works on.
 *
 * The grants stay exactly as they are; only their reach changes. An empty list is the
 * whole centre - the API's own rule - so the screen says «كل الفروع» rather than leaving
 * the default invisible.
 */
export const setMemberBranches = async (
  providerId: string,
  membershipId: string,
  branchIds: string[],
): Promise<unknown> =>
  send(`providers/${providerId}/members/${membershipId}/branches`, "PUT", { branch_ids: branchIds });

export const setMemberStatus = async (
  providerId: string,
  membershipId: string,
  status: "suspend" | "activate",
): Promise<unknown> => send(`providers/${providerId}/members/${membershipId}/${status}`, "POST");

/**
 * Off the team.
 *
 * The API revokes the membership, withdraws the grants and puts the calls the member was
 * holding back in the queue. Their visits and payments keep their name, so the team list
 * is the only place they disappear from.
 */
export const removeMember = async (providerId: string, membershipId: string): Promise<unknown> =>
  send(`providers/${providerId}/members/${membershipId}`, "DELETE");

/**
 * A new temporary password for one member.
 *
 * The server writes the hash, marks the account as owing a change at first sign-in, and
 * answers the plain password once: the screen shows it to the manager who asked, and
 * nothing ever stores or re-reads it. A manager cannot see an existing password, because
 * no route answers one.
 */
export const resetMemberPassword = async (
  providerId: string,
  membershipId: string,
): Promise<{ temporary_password?: string }> =>
  send(`providers/${providerId}/members/${membershipId}/reset-password`, "POST");
