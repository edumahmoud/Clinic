"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type Slot = { id: string; starts_at: string; ends_at: string; state?: string };

export type DaySlots = {
  timezone: string;
  slots: Slot[];
  taken: Slot[];
};

export type SlotsState = { ok: true; data: DaySlots } | { ok: false; message: string };

/** The free and the taken times of one offering over one window. The API already
 * refuses to offer a time outside the published week, a time that is held or booked,
 * and a time the doctor's leave covers; this only carries that answer to the screen. */
export async function loadSlots(offering: string, from: string, to: string): Promise<SlotsState> {
  const token = await getToken();

  const result = await apiFetch<{ timezone: string; slots?: Slot[]; taken?: Slot[] }>(
    `/api/v1/marketplace/offerings/${offering}/availability`,
    { token, query: { from, to } },
  );

  if (!result.ok) {
    return { ok: false, message: result.status === 0 ? "unreachable" : (result.reason ?? "failed") };
  }

  return {
    ok: true,
    data: {
      timezone: result.data.timezone,
      slots: result.data.slots ?? [],
      taken: result.data.taken ?? [],
    },
  };
}

export type BookResult = { ok: true; reference?: string } | { ok: false; message: string };

export async function bookSlot(offering: string, slotId: string): Promise<BookResult> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ reference?: string; appointment?: { reference?: string } }>(
    "/api/v1/appointments",
    { method: "POST", token, body: { slot_id: slotId, offering_id: offering } },
  );

  if (!result.ok) {
    return {
      ok: false,
      message:
        result.status === 409
          ? "slot_taken"
          : result.status === 0
            ? "unreachable"
            : (result.reason ?? "failed"),
    };
  }

  return { ok: true, reference: result.data.reference ?? result.data.appointment?.reference };
}
