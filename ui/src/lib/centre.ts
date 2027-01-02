"use client";

import { useCallback, useEffect, useState } from "react";
import { parseHours, type HoursWeek } from "@/components/hours";
import type { LoadState } from "@/lib/visits";
import { proxied } from "@/lib/url";
import { ApiFailure } from "@/lib/validation";
import { readThrough, forgetReads } from "@/lib/read-cache";
import { obligationPath } from "@/lib/obligation-path.js";

const base = async <T,>(path: string): Promise<T> =>
  readThrough(path, async () => {
    const answer = await fetch(`/api/proxy/${path}`, { cache: "no-store" });

    if (!answer.ok) throw new Error(String(answer.status));

    return (await answer.json()) as T;
  });

export const send = async <T,>(
  path: string,
  method: "POST" | "PATCH" | "PUT" | "DELETE",
  body?: unknown,
): Promise<T> => {
  const answer = await fetch(`/api/proxy/${path}`, {
    method,
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: body === undefined ? undefined : JSON.stringify(body),
  });

  if (!answer.ok) {
    const text = await answer.text();

    // The refusal keeps its body: a 422 names the field that failed, and the screen
    // shows that field's own message instead of one sentence about all of them.
    let parsed: unknown = null;

    try {
      parsed = text === "" ? null : JSON.parse(text);
    } catch {
      parsed = null;
    }

    throw new ApiFailure(answer.status, parsed, text);
  }

  // A write makes every list on screen one action out of date, so the next read of any
  // of them goes to the API rather than to the minute we kept.
  forgetReads();

  return (await answer.json()) as T;
};

/** One request for a hook that needs a single answer. */
function useOne<T>(path: string | null): { data: T | null; state: LoadState; forbidden: boolean; reload: () => void } {
  const [data, setData] = useState<T | null>(null);
  const [state, setState] = useState<LoadState>("idle");
  const [forbidden, setForbidden] = useState(false);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (path === null) {
      setData(null);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await base<T>(path);

        if (!live) return;

        setData(body);
        setState("ready");
      } catch (error) {
        if (!live) return;

        setData(null);
        setForbidden(error instanceof Error && error.message === "403");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [path, tick]);

  return { data, state, forbidden, reload };
}

/* ── the centre's catalogue: services, prices, doctors, branches ───────────── */

/** What a price can be changed to, on the offering the API prices it per. */
export interface OfferingChange {
  // Null is "not decided yet"; the API keeps it distinct from a zero.
  price_minor?: number | null;
  /** Shown in this branch or hidden from it: one switch per row, per branch. */
  status?: "active" | "paused" | "retired";
  duration_minutes?: number;
  booking_mode?: string;
  collection_policy?: string;
}

/** The price, the visit length and how the money is collected, on one offering. */
export const updateOffering = async (
  providerId: string,
  offeringId: string,
  body: OfferingChange & { price_undetermined?: boolean },
): Promise<{ offering_id: string; updated: boolean }> =>
  send(`providers/${providerId}/offerings/${offeringId}`, "PATCH", body);


export interface CatalogueService {
  id: string;
  code: string;
  /** The letter every booking reference of this service starts with; null when none yet. */
  letter: string | null;
  nameAr: string;
  nameEn: string;
  durationMinutes: number;
  /** What the service is: a plain consultation, a treatment, or the follow-up charge. */
  kind: ServiceKind;
  photoUrl: string | null;
}

/** The three things a service can be, as the API's `kind` column keeps them. */
export type ServiceKind = "direct" | "treatment" | "followup";

export interface CatalogueOffering {
  id: string;
  serviceId: string;
  doctorId: string;
  branchId: string | null;
  bookingMode: string;
  durationMinutes: number;
  // Null is "not decided yet", which is not the same as zero.
  priceMinor: number | null;
  currency: string;
  collectionPolicy: string;
  /** `active` is shown in this branch; `paused` is hidden from it. */
  status: string;
  // An offer is shown as an offer: the published price stays, and this is what
  // comes off it and what the patient pays instead.
  offer: PriceOffer | null;
}

export interface PriceOffer {
  label: string;
  discountMinor: number;
  finalMinor: number;
}

export interface CatalogueDoctor {
  id: string;
  /** The number the address uses instead of the UUID. */
  reference: number | null;
  /** The branch the centre filed this doctor under; null means every branch. */
  branchId: string | null;
  name: string;
  specialty: string | null;
  license: string | null;
  licenseAuthority: string | null;
  verification: string | null;
  photoUrl: string | null;
  /** Whether the doctor has a published week at all; false means still being set up. */
  hasSchedule: boolean;
}

export interface CatalogueBranch {
  id: string;
  code: string;
  name: string;
  address: string | null;
  city: string | null;
  phone: string | null;
  timezone: string;
  status: string;
}

export interface Catalogue {
  services: CatalogueService[];
  offerings: CatalogueOffering[];
  doctors: CatalogueDoctor[];
  branches: CatalogueBranch[];
  /** Whether any doctor has a published week, which is the last first-run step. */
  hasWeek: boolean;
}

interface ApiCatalogue {
  has_week?: boolean;
  services?: {
    id: string;
    service_code: string;
    /** The letter this service's booking references start with; null when it has none. */
    booking_letter?: string | null;
    name_ar: string;
    name_en: string;
    default_duration_minutes: number;
    kind?: string;
    photo_url?: string | null;
  }[];
  offerings?: {
    id: string;
    service_id: string;
    doctor_profile_id: string;
    branch_id: string | null;
    booking_mode: string;
    duration_minutes: number;
    price_minor: number | null;
    currency: string;
    collection_policy: string;
    status?: string;
    offer?: {
      label: string;
      discount_minor: number;
      final_minor: number;
    } | null;
  }[];
  doctors?: {
    id: string;
    reference?: number | null;
    branch_id?: string | null;
    name: string;
    specialty: string | null;
    license?: string | null;
    license_authority?: string | null;
    verification_status?: string | null;
    /** Whether the doctor has a published week; absent on a row older than the field. */
    has_schedule?: boolean | null;
    photo_url?: string | null;
  }[];
  branches?: {
    id: string;
    code: string;
    name: string;
    address_line?: string | null;
    city?: string | null;
    phone?: string | null;
    timezone: string;
    status: string;
    latitude?: number | null;
    longitude?: number | null;
  }[];
}

/** The centre's catalogue, exactly as `providers/{provider}/catalogue` answers it. */
export function useCatalogue(providerId: string | null, branchId: string | null = null): {
  data: Catalogue;
  state: LoadState;
  forbidden: boolean;
  reload: () => void;
} {
  const { data, state, forbidden, reload } = useOne<ApiCatalogue>(
    // The console reads the hidden rows too: a service a branch switched off has to be
    // findable again, and a switch nobody can see is a service nobody remembers.
    providerId === null
      ? null
      : `providers/${providerId}/catalogue?include_hidden=1${branchId === null || branchId === "" ? "" : `&branch_id=${encodeURIComponent(branchId)}`}`,
  );

  return {
    data: {
      services: (data?.services ?? []).map((row) => ({
        id: row.id,
        code: row.service_code,
        letter: row.booking_letter ?? null,
        nameAr: row.name_ar,
        nameEn: row.name_en,
        durationMinutes: row.default_duration_minutes,
        kind: row.kind === "treatment" || row.kind === "followup" ? row.kind : "direct",
        photoUrl: row.photo_url ?? null,
      })),
      offerings: (data?.offerings ?? []).map((row) => ({
        id: row.id,
        serviceId: row.service_id,
        doctorId: row.doctor_profile_id,
        branchId: row.branch_id,
        bookingMode: row.booking_mode,
        durationMinutes: row.duration_minutes,
        priceMinor: row.price_minor,
        currency: row.currency,
        collectionPolicy: row.collection_policy,
        status: row.status ?? "active",
        offer: row.offer
          ? {
              label: row.offer.label,
              discountMinor: row.offer.discount_minor,
              finalMinor: row.offer.final_minor,
            }
          : null,
      })),
      doctors: (data?.doctors ?? []).map((row) => ({
        id: row.id,
        reference: row.reference ?? null,
        branchId: row.branch_id ?? null,
        name: row.name,
        specialty: row.specialty,
        license: row.license ?? null,
        licenseAuthority: row.license_authority ?? null,
        verification: row.verification_status ?? null,
        photoUrl: row.photo_url ?? null,
        hasSchedule: row.has_schedule !== false,
      })),
      hasWeek: data?.has_week === true,
      branches: (data?.branches ?? []).map((row) => ({
        id: row.id,
        code: row.code,
        name: row.name,
        address: row.address_line ?? null,
        city: row.city ?? null,
        phone: row.phone ?? null,
        timezone: row.timezone,
        status: row.status,
      })),
    },
    state,
    forbidden,
    reload,
  };
}

/* ── a doctor's week ───────────────────────────────────────────────────────── */

export interface WeekDay {
  weekday: number;
  from: string;
  to: string;
  breakFrom: string | null;
  breakTo: string | null;
}

export interface WeekBranch {
  branchId: string;
  branchName: string;
  days: WeekDay[];
}

export interface DoctorWeek {
  doctorId: string;
  durationMinutes: number;
  branches: WeekBranch[];
}

interface ApiWeek {
  doctor_profile_id: string;
  consultation_duration_minutes: number;
  branches?: {
    branch_id: string;
    branch_name: string;
    days?: { weekday: number; from: string; to: string; break_from: string | null; break_to: string | null }[];
  }[];
}

/** The week the clinic published for one doctor, as the slots are generated from it. */
export function useDoctorWeek(providerId: string | null, doctorId: string | null): { data: DoctorWeek | null; state: LoadState } {
  const path = providerId === null || doctorId === null ? null : `providers/${providerId}/doctors/${doctorId}/availability`;
  const { data, state } = useOne<ApiWeek>(path);

  return {
    data:
      data === null
        ? null
        : {
            doctorId: data.doctor_profile_id,
            durationMinutes: data.consultation_duration_minutes,
            branches: (data.branches ?? []).map((branch) => ({
              branchId: branch.branch_id,
              branchName: branch.branch_name,
              days: (branch.days ?? []).map((day) => ({
                weekday: day.weekday,
                from: day.from,
                to: day.to,
                breakFrom: day.break_from,
                breakTo: day.break_to,
              })),
            })),
          },
    state,
  };
}

/* ── the clinical note of one visit ────────────────────────────────────────── */

export interface MedicalRecord {
  id: string;
  appointmentId: string;
  diagnosis: string | null;
  notes: string | null;
  createdAt: string;
}

export interface MedicalOrder {
  id: string;
  type: string;
  title: string;
  notes: string | null;
  status: string;
  visibleToPatient: boolean;
}

export function useMedicalRecord(providerId: string | null, appointmentId: string | null): {
  record: MedicalRecord | null;
  history: MedicalRecord[];
  state: LoadState;
  reload: () => void;
} {
  const path =
    providerId === null || appointmentId === null
      ? null
      : `providers/${providerId}/appointments/${appointmentId}/medical-record`;
  const { data, state, reload } = useOne<{
    current?: { id: string; appointment_id: string; diagnosis: string | null; notes: string | null; created_at: string };
    records?: { id: string; appointment_id: string; diagnosis: string | null; notes: string | null; created_at: string }[];
  }>(path);

  const map = (row: { id: string; appointment_id: string; diagnosis: string | null; notes: string | null; created_at: string }): MedicalRecord => ({
    id: row.id,
    appointmentId: row.appointment_id,
    diagnosis: row.diagnosis,
    notes: row.notes,
    createdAt: row.created_at,
  });

  return {
    record: data?.current === undefined ? null : map(data.current),
    history: (data?.records ?? []).map(map),
    state,
    reload,
  };
}

export function useMedicalOrders(providerId: string | null, appointmentId: string | null): {
  orders: MedicalOrder[];
  state: LoadState;
} {
  const path =
    providerId === null || appointmentId === null
      ? null
      : `providers/${providerId}/appointments/${appointmentId}/orders`;
  const { data, state } = useOne<{
    data?: { id: string; type: string; title: string; notes: string | null; status: string; visible_to_patient: boolean }[];
  }>(path);

  return {
    orders: (data?.data ?? []).map((row) => ({
      id: row.id,
      type: row.type,
      title: row.title,
      notes: row.notes,
      status: row.status,
      visibleToPatient: row.visible_to_patient,
    })),
    state,
  };
}

/* ── the signed-in account ─────────────────────────────────────────────────── */

export interface Account {
  id: string;
  name: string;
  email: string;
  phone: string | null;
  phoneVerified: boolean;
  photoUrl: string | null;
}

export function useAccount(): { account: Account | null; state: LoadState; reload: () => void } {
  const { data, state, reload } = useOne<{
    user?: { id: string; name: string; email: string; phone: string | null; phone_verified: boolean; photo_url: string | null };
  }>("auth/me");

  return {
    account:
      data?.user === undefined
        ? null
        : {
            id: data.user.id,
            name: data.user.name,
            email: data.user.email,
            phone: data.user.phone,
            phoneVerified: data.user.phone_verified,
            // The API answers with its own path; the browser talks to this app's origin,
            // so the picture comes through the proxy that carries the session.
            photoUrl:
              data.user.photo_url === null || data.user.photo_url === ""
                ? null
                : proxied(data.user.photo_url),
          },
    state,
    reload,
  };
}

/* ── the inbox and what it may say ─────────────────────────────────────────── */

export interface InboxItem {
  id: string;
  eventType: string;
  providerId: string | null;
  payload: Record<string, unknown> | null;
  readAt: string | null;
  createdAt: string;
}

export function useInbox(): {
  items: InboxItem[];
  unread: number;
  state: LoadState;
  reload: () => void;
  markRead: (id: string) => Promise<void>;
  markAll: () => Promise<void>;
  remove: (id: string) => Promise<void>;
  clear: () => Promise<void>;
} {
  const [items, setItems] = useState<InboxItem[]>([]);
  const [unread, setUnread] = useState(0);
  const [state, setState] = useState<LoadState>("idle");
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await base<{
          data?: { id: string; event_type: string; provider_id: string | null; payload: Record<string, unknown> | null; read_at: string | null; created_at: string }[];
          meta?: { unread?: number };
        }>("me/notifications");

        if (!live) return;

        setItems(
          (body.data ?? []).map((row) => ({
            id: row.id,
            eventType: row.event_type,
            providerId: row.provider_id,
            payload: row.payload,
            readAt: row.read_at,
            createdAt: row.created_at,
          })),
        );
        setUnread(body.meta?.unread ?? 0);
        setState("ready");
      } catch {
        if (!live) return;

        setItems([]);
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [tick]);

  const markRead = useCallback(
    async (id: string) => {
      await send(`me/notifications/${id}/read`, "POST");
      reload();
    },
    [reload],
  );

  const markAll = useCallback(async () => {
    await send("me/notifications/read-all", "POST");
    reload();
  }, [reload]);

  // A notification leaves the account's own inbox: the row here is the copy the centre
  // delivered, and the outbox event behind it stays the centre's record of what it sent.
  const remove = useCallback(
    async (id: string) => {
      await send(`me/notifications/${id}`, "DELETE");
      reload();
    },
    [reload],
  );

  const clear = useCallback(async () => {
    await send("me/notifications", "DELETE");
    reload();
  }, [reload]);

  return { items, unread, state, reload, markRead, markAll, remove, clear };
}

export interface Preference {
  category: string;
  channel: string;
  enabled: boolean;
}

export function useNotificationPreferences(): {
  preferences: Preference[];
  state: LoadState;
  save: (next: Preference[]) => Promise<void>;
} {
  const { data, state, reload } = useOne<{ preferences?: Preference[] }>("auth/me/notifications/preferences");

  const save = useCallback(
    async (next: Preference[]) => {
      await send("auth/me/notifications/preferences", "PATCH", { preferences: next });
      reload();
    },
    [reload],
  );

  return { preferences: data?.preferences ?? [], state, save };
}

/* ── the centre's own settings ─────────────────────────────────────────────── */

export interface CentreSettings {
  id: string;
  displayName: string;
  /** The centre's own name, the one its screens and its logo block say. */
  nameAr: string | null;
  nameEn: string | null;
  brandColour: string | null;
  secondaryColour: string | null;
  slogan: string | null;
  legalName: string | null;
  phone: string | null;
  address: string | null;
  status: string;
  /** The centre's week: the default every branch follows unless it sets its own. */
  hours: HoursWeek | null;
  branches: BranchRow[];
}

export function useCentre(providerId: string | null): {
  centre: CentreSettings | null;
  state: LoadState;
  reload: () => void;
} {
  // The provider's own record counts its branches; the branches themselves are their own
  // read. `providers/{provider}` answers a number, not a list, and a screen that mapped it
  // as a list crashed the moment the API answered.
  const { data, state, reload } = useOne<{
    provider?: {
      id: string;
      display_name: string;
      name_ar?: string | null;
      name_en?: string | null;
      brand_color?: string | null;
      secondary_color?: string | null;
      slogan?: string | null;
      legal_name: string | null;
      phone: string | null;
      address: string | null;
      status: string;
      branches?: number;
      // The centre's week: the new `hours` object, and the old string beside it. A read
      // that carries neither is a centre that never set one.
      hours?: unknown;
      opening_hours?: unknown;
    };
  }>(providerId === null ? null : `providers/${providerId}`);
  const branchRead = useOne<{
    data?: {
      id: string;
      name: string;
      code?: string | null;
      city?: string | null;
      address_line?: string | null;
      phone?: string | null;
      status?: string | null;
      is_primary?: boolean;
      latitude?: number | null;
      longitude?: number | null;
      hours?: unknown;
      opening_hours?: unknown;
    }[];
  }>(providerId === null ? null : `providers/${providerId}/branches`);

  return {
    centre:
      data?.provider === undefined
        ? null
        : {
            id: data.provider.id,
            displayName: data.provider.display_name,
            nameAr: data.provider.name_ar ?? null,
            nameEn: data.provider.name_en ?? null,
            brandColour: typeof data.provider.brand_color === "string" ? data.provider.brand_color : null,
            secondaryColour: typeof data.provider.secondary_color === "string" && data.provider.secondary_color.trim() !== "" ? data.provider.secondary_color : null,
            slogan: typeof data.provider.slogan === "string" && data.provider.slogan.trim() !== "" ? data.provider.slogan : null,
            legalName: data.provider.legal_name,
            phone: data.provider.phone,
            address: data.provider.address,
            status: data.provider.status,
            hours: parseHours(data.provider.hours ?? data.provider.opening_hours),
            branches: (branchRead.data?.data ?? []).map((row) => ({
              id: row.id,
              name: row.name,
              code: row.code ?? "",
              city: row.city ?? null,
              addressLine: row.address_line ?? null,
              phone: row.phone ?? null,
              status: row.status ?? "active",
              isPrimary: row.is_primary === true,
              latitude: typeof row.latitude === "number" ? row.latitude : null,
              longitude: typeof row.longitude === "number" ? row.longitude : null,
              hours: parseHours(row.hours ?? row.opening_hours),
            })),
          },
    state,
    // A branch is its own read: saving one has to refresh both, or the list on screen is
    // the one from before the write.
    reload: () => {
      reload();
      branchRead.reload();
    },
  };
}

/** One row of `providers/{provider}/branches`, as the settings screen reads it. */
export interface BranchRow {
  id: string;
  name: string;
  code: string;
  city: string | null;
  addressLine: string | null;
  phone: string | null;
  status: string;
  isPrimary: boolean;
  /** The pin, or null until the centre places the branch on the map. */
  latitude: number | null;
  longitude: number | null;
  /** The branch's own week, or null when it never set one and follows the centre. */
  hours: HoursWeek | null;
}

/* ── the audit trail, which is the only real activity feed ─────────────────── */

export interface AuditEntry {
  id: string;
  action: string;
  entityType: string;
  actorRole: string;
  occurredAt: string;
}

export function useAuditLog(providerId: string | null): {
  entries: AuditEntry[];
  state: LoadState;
  forbidden: boolean;
  reload: () => void;
} {
  const { data, state, forbidden, reload } = useOne<{
    data?: { id: string; action: string; entity_type: string; actor_role: string; occurred_at: string }[];
  }>(providerId === null ? null : `providers/${providerId}/audit-log?per_page=12`);

  return {
    entries: (data?.data ?? []).map((row) => ({
      id: row.id,
      action: row.action,
      entityType: row.entity_type,
      actorRole: row.actor_role,
      occurredAt: row.occurred_at,
    })),
    state,
    forbidden,
    reload,
  };
}

/** One row of the activity screen, with the names the API resolved for it. */
export interface AuditRow {
  id: string;
  action: string;
  entityType: string;
  entityLabel: string | null;
  branchName: string | null;
  actorName: string | null;
  actorRole: string | null;
  occurredAt: string;
}

/**
 * A page of the activity log.
 *
 * The screen builds the path (which day, which type, which page) and this reads it, so
 * the filters are a URL rather than state the hook has to keep in step.
 */
export function useAuditPage(path: string | null): {
  rows: AuditRow[];
  total: number;
  lastPage: number;
  state: LoadState;
  forbidden: boolean;
  reload: () => void;
} {
  const { data, state, forbidden, reload } = useOne<{
    data?: {
      id: string;
      action: string;
      entity_type: string;
      entity_label: string | null;
      branch_name: string | null;
      actor_name: string | null;
      actor_role: string | null;
      occurred_at: string;
    }[];
    meta?: { total?: number; last_page?: number };
  }>(path);

  return {
    rows: (data?.data ?? []).map((row) => ({
      id: row.id,
      action: row.action,
      entityType: row.entity_type,
      entityLabel: row.entity_label ?? null,
      branchName: row.branch_name ?? null,
      actorName: row.actor_name ?? null,
      actorRole: row.actor_role ?? null,
      occurredAt: row.occurred_at,
    })),
    total: data?.meta?.total ?? 0,
    lastPage: data?.meta?.last_page ?? 1,
    state,
    forbidden,
    reload,
  };
}

/* ── what one visit still owes, and recording what was paid ────────────────── */

export interface Obligation {
  id: string;
  appointmentId: string;
  amountMinor: number | null;
  paidMinor: number;
  remainingMinor: number;
  currency: string;
  policy: string;
  state: string;
}

export function useObligation(
  providerId: string | null,
  appointmentId: string | null,
  branchId: string | null = null,
): { obligation: Obligation | null; state: LoadState; reload: () => void } {
  const path =
    providerId === null || appointmentId === null ? null : obligationPath(providerId, appointmentId, branchId);
  const { data, state, reload } = useOne<{
    obligation?: {
      id: string;
      appointment_id: string;
      amount_minor: number | null;
      paid_minor: number;
      remaining_minor: number;
      currency: string;
      collection_policy: string;
      state: string;
    } | null;
  }>(path);

  const row = data?.obligation ?? null;

  return {
    obligation:
      row === null || row === undefined
        ? null
        : {
            id: row.id,
            appointmentId: row.appointment_id,
            amountMinor: row.amount_minor,
            paidMinor: row.paid_minor,
            remainingMinor: row.remaining_minor,
            currency: row.currency,
            policy: row.collection_policy,
            state: row.state,
          },
    state,
    // The sheet re-reads what it just wrote: a payment that landed and a screen still
    // saying «المتبقي 300» reads as a payment that did not.
    reload,
  };
}

export type PaymentMethod = "cash" | "card" | "transfer";

/** A key for one attempt at taking or returning money. */
export const newIdempotencyKey = (): string =>
  typeof crypto !== "undefined" && typeof crypto.randomUUID === "function"
    ? crypto.randomUUID()
    : `k-${Date.now()}-${Math.random().toString(16).slice(2)}`;

/**
 * The key belongs to the attempt, not to the call.
 *
 * Minting one per call meant the API's idempotency never engaged: two taps were two
 * attempts with two keys, and both were recorded. The caller mints one key when it starts
 * the attempt and sends that same key again on a retry, so a second tap or a retried
 * request answers with the first outcome instead of writing a second ledger entry.
 */
const withKey = async <T,>(path: string, body: unknown, key?: string): Promise<T> => {
  const answer = await fetch(`/api/proxy/${path}`, {
    method: "POST",
    cache: "no-store",
    headers: {
      "Content-Type": "application/json",
      "Idempotency-Key": key === undefined || key === "" ? newIdempotencyKey() : key,
    },
    body: JSON.stringify(body),
  });

  const text = await answer.text();

  if (!answer.ok) throw new Error(text === "" ? String(answer.status) : text);

  return (text === "" ? {} : JSON.parse(text)) as T;
};

/** `?branch_id=…`, or nothing when the caller has no branch to name. */
const scopeOf = (branchId?: string): string =>
  branchId === undefined || branchId === "" ? "" : `?branch_id=${encodeURIComponent(branchId)}`;

/** Records a cash, card or transfer payment against one obligation. */
/** What the visit costs, when nobody had priced it at booking. */
export const setObligationAmount = async (
  providerId: string,
  obligationId: string,
  amountMinor: number,
  reason?: string,
  /** The visit's own branch: a grant made for one branch is answered only for the branch
   *  the request names, and the desk's grants are made per branch. */
  branchId?: string,
): Promise<{ state?: string; reason?: string }> =>
  send(`providers/${providerId}/obligations/${obligationId}/amount${scopeOf(branchId)}`, "PATCH", {
    amount_minor: amountMinor,
    reason: reason === undefined || reason === "" ? undefined : reason,
  });

export const recordPayment = async (
  providerId: string,
  obligationId: string,
  amountMinor: number,
  method: PaymentMethod,
  reason: string,
  /** The visit's own branch, for the same reason the read carries it. */
  branchId?: string,
  /** The attempt's key: the same one on a retry, so the API answers instead of writing. */
  idempotencyKey?: string,
): Promise<{ state?: string; reason?: string; replayed?: boolean }> =>
  withKey(
    `providers/${providerId}/obligations/${obligationId}/payments${scopeOf(branchId)}`,
    {
      amount_minor: amountMinor,
      method,
      ...(reason.trim() === "" ? {} : { reason: reason.trim() }),
    },
    idempotencyKey,
  );

/** Gives money back against the same obligation. */
export const recordRefund = async (
  providerId: string,
  obligationId: string,
  amountMinor: number,
  method: PaymentMethod,
  reason: string,
  /** The visit's own branch, as for the payment. */
  branchId?: string,
  /** The attempt's key, as for the payment. */
  idempotencyKey?: string,
): Promise<{ state?: string; reason?: string; replayed?: boolean }> =>
  withKey(
    `providers/${providerId}/obligations/${obligationId}/refunds${scopeOf(branchId)}`,
    {
      amount_minor: amountMinor,
      method,
      ...(reason.trim() === "" ? {} : { reason: reason.trim() }),
    },
    idempotencyKey,
  );

/* ── booking for a patient: the flow the call centre runs ──────────────────── */

export interface MarketOffering {
  id: string;
  serviceId: string;
  /** The service's name in the interface's language, or "" when the read carries none. */
  serviceName: string;
  /** The centre's own code for the service; null when it keeps none. */
  serviceCode: string | null;
  /** The centre's grouping for the service; both null until it makes a category. */
  categoryId: string | null;
  categoryName: string | null;
  doctorId: string;
  doctorName: string;
  doctorSpecialty: string | null;
  branchId: string | null;
  durationMinutes: number;
  priceMinor: number;
  currency: string;
  bookingMode: string;
  /** The live offer on this price, or null when the centre has none. */
  offer: PriceOffer | null;
}

export interface MarketBranch {
  id: string;
  name: string;
  city: string | null;
  address: string | null;
}

export interface MarketSpecialty {
  id: string;
  name: string;
  doctorsCount: number;
}

interface ApiOffering {
  id: string;
  service_id: string;
  doctor_profile_id: string;
  branch_id: string | null;
  duration_minutes: number;
  price_minor: number;
  currency: string;
  booking_mode: string;
  doctor_name?: string | null;
  doctor_specialty?: string | null;
  service_name_ar?: string | null;
  service_name_en?: string | null;
  service_name?: string | null;
  service_code?: string | null;
  category_id?: string | null;
  category_name?: string | null;
  offer?: {
    label: string;
    discount_minor: number;
    final_minor: number;
  } | null;
}

/**
 * What a centre sells, as the patient-facing catalogue answers it.
 *
 * One call gives every offering with its doctor, its service, its branch and its price,
 * which is the whole flow the booking screen walks: branch, speciality, doctor, service.
 */
export function useMarketCatalogue(providerId: string | null): {
  offerings: MarketOffering[];
  branches: MarketBranch[];
  specialties: MarketSpecialty[];
  state: LoadState;
  forbidden: boolean;
  reloadSpecialties: () => void;
} {
  const offerings = useOne<{ offerings?: ApiOffering[] }>(
    providerId === null ? null : `marketplace/providers/${providerId}/offerings`,
  );
  const branches = useOne<{ data?: { id: string; name: string; city?: string | null; address_line?: string | null }[] }>(
    providerId === null ? null : `marketplace/providers/${providerId}/branches`,
  );
  const specialties = useOne<{ data?: { id: string; name: string; doctors_count?: number }[] }>(
    providerId === null ? null : `marketplace/providers/${providerId}/specialties`,
  );

  return {
    reloadSpecialties: specialties.reload,
    offerings: (offerings.data?.offerings ?? []).map((row) => ({
      id: row.id,
      serviceId: row.service_id,
      // The interface is Arabic, so the Arabic name comes first and the English one backs
      // it up. «خدمة» stays as the last resort only, so a row the read sends with no name
      // at all is visible as one rather than passing for a service called «خدمة».
      serviceName: row.service_name_ar ?? row.service_name_en ?? row.service_name ?? "خدمة",
      serviceCode: row.service_code ?? null,
      categoryId: row.category_id ?? null,
      categoryName: row.category_name ?? null,
      doctorId: row.doctor_profile_id,
      doctorName: row.doctor_name ?? "طبيب",
      doctorSpecialty: row.doctor_specialty ?? null,
      branchId: row.branch_id,
      durationMinutes: row.duration_minutes,
      priceMinor: row.price_minor,
      currency: row.currency,
      bookingMode: row.booking_mode,
      offer: row.offer
        ? {
            label: row.offer.label,
            discountMinor: row.offer.discount_minor,
            finalMinor: row.offer.final_minor,
          }
        : null,
    })),
    branches: (branches.data?.data ?? []).map((row) => ({
      id: row.id,
      name: row.name,
      city: row.city ?? null,
      address: row.address_line ?? null,
    })),
    specialties: (specialties.data?.data ?? []).map((row) => ({
      id: row.id,
      name: row.name,
      doctorsCount: row.doctors_count ?? 0,
    })),
    state: offerings.state,
    forbidden: offerings.forbidden,
  };
}

export interface FreeSlot {
  id: string;
  startsAt: string;
}

/** The bookable times of one offering, straight from the doctor's published week. */
export function useOfferingSlots(
  offeringId: string | null,
  from: string,
  to: string,
): { slots: FreeSlot[]; state: LoadState; reload: () => void } {
  const path = offeringId === null ? null : `marketplace/offerings/${offeringId}/availability?from=${from}&to=${to}`;
  const { data, state, reload } = useOne<{ slots?: { id: string; starts_at: string }[] }>(path);

  return {
    slots: (data?.slots ?? []).map((row) => ({ id: row.id, startsAt: row.starts_at })),
    state,
    reload,
  };
}

/** A booking the API refused: the reason code, and the sentence the server wrote for it. */
export class BookingRefused extends Error {
  readonly reason: string | null;
  readonly spoken: string | null;

  constructor(reason: string | null, spoken: string | null) {
    super(spoken ?? reason ?? "refused");
    this.name = "BookingRefused";
    this.reason = reason;
    this.spoken = spoken;
  }
}

/** Books one slot for one patient. The API decides; this only carries the request. */
/** Moves a visit to another slot, from the desk.
 *
 * The staff route, not the patient's: it needs the booking capability on the visit's own
 * branch, it releases the old slot, and the visit comes back confirmed. A refusal keeps
 * its sentence - a slot taken between opening the picker and pressing is a 409 with a
 * reason, and the visit stays exactly where it was.
 */
/** Adds a patient to the centre from inside the booking flow.
 *
 * The API is idempotent on the number: a phone the centre already has comes back as that
 * patient rather than as a second row, which is why the screen can send and then simply
 * continue with whatever came back.
 */
export type CreatedPatient = {
  patient?: { id?: string; display_name?: string | null; phone?: string | null };
  existing?: boolean;
  requires_link?: boolean;
};

export const createPatient = async (
  providerId: string,
  body: { display_name: string; phone: string | null },
): Promise<CreatedPatient> => send(`providers/${providerId}/patients`, "POST", body);

export const rescheduleVisit = async (
  providerId: string,
  appointmentId: string,
  slotId: string,
): Promise<{ ok: boolean; status: number; message: string | null }> => {
  const answer = await fetch(`/api/proxy/providers/${providerId}/appointments/${appointmentId}/reschedule`, {
    method: "POST",
    cache: "no-store",
    headers: {
      "Content-Type": "application/json",
      "Idempotency-Key":
        typeof crypto !== "undefined" && typeof crypto.randomUUID === "function"
          ? crypto.randomUUID()
          : `k-${Date.now()}-${Math.random().toString(16).slice(2)}`,
    },
    body: JSON.stringify({ slot_id: slotId }),
  });

  const text = await answer.text();
  let body: Record<string, unknown> = {};

  try {
    body = text === "" ? {} : (JSON.parse(text) as Record<string, unknown>);
  } catch {
    body = {};
  }

  return {
    ok: answer.ok,
    status: answer.status,
    message: typeof body.message === "string" && body.message.trim() !== "" ? body.message : null,
  };
};

export const bookSlot = async (
  providerId: string,
  slotId: string,
  patientId: string,
  // A session of a treatment plan: the item this visit belongs to. Without it a
  // follow-up service is refused by the API, which is the point of the gate.
  planItemId?: string | null,
  // What the visit is: a follow-up is its own classification and carries no price of its
  // own, so the desk writes the amount when the patient attends.
  kind?: "visit" | "followup",
): Promise<{ appointment_id?: string; booking_reference?: string; status?: string; reason?: string }> => {
  // The centre books through its own route, not the patient's. The patient route asks
  // for a proved phone number, which is the number a patient books with; a member of
  // staff has no such number and does not need one - their right to take the booking is
  // the grant on the branch, and the provider route is where that is asked for.
  const answer = await fetch(`/api/proxy/providers/${providerId}/appointments`, {
    method: "POST",
    cache: "no-store",
    headers: {
      "Content-Type": "application/json",
      "Idempotency-Key":
        typeof crypto !== "undefined" && typeof crypto.randomUUID === "function"
          ? crypto.randomUUID()
          : `k-${Date.now()}-${Math.random().toString(16).slice(2)}`,
    },
    body: JSON.stringify({
      slot_id: slotId,
      patient_id: patientId,
      ...(planItemId == null ? {} : { plan_item_id: planItemId }),
      ...(kind === undefined ? {} : { kind }),
    }),
  });

  const text = await answer.text();
  const body = text === "" ? {} : (JSON.parse(text) as Record<string, unknown>);

  if (!answer.ok) {
    // The refusal body carries both: `reason` is the code, `message` is the sentence the
    // server wrote for the person reading it. Keep both and let the screen choose.
    throw new BookingRefused(
      typeof body.reason === "string" ? body.reason : null,
      typeof body.message === "string" ? body.message : null,
    );
  }

  return body as { appointment_id?: string; booking_reference?: string; status?: string; reason?: string };
};

/* ── the confirmation call ─────────────────────────────────────────────────── */

export type Confirmation = "confirmed" | "not_confirmed";

/**
 * Records what the call centre heard.
 *
 * Confirm and not-confirmed write the appointment's own confirmation state; cancelling
 * is the booking route's cancel, so it goes through the same path the patient's
 * cancellation does and frees the slot the same way.
 */
/* ── the prescription ─────────────────────────────────────────────────────── */

export interface PrescriptionLine {
  drugName: string;
  dose: string;
  frequency: string;
  duration: string;
  quantity: string;
  route: string;
  instructions: string;
  position: number;
}

export interface Prescription {
  id: string;
  appointmentId: string;
  instructions: string | null;
  lines: PrescriptionLine[];
  createdAt: string;
  /** When the doctor signed this version, or null while it is still unsigned. */
  approvedAt: string | null;
  /** The member who signed it, as the API recorded it. */
  approvedByUserId: string | null;
}

/** What the API takes, in its own field names. */
export interface PrescriptionBody {
  instructions?: string;
  lines: {
    drug_name: string;
    dose: string;
    frequency: string;
    duration: string;
    quantity: string;
    route: string;
    instructions: string;
    position: number;
  }[];
}

const prescriptionOf = (row: {
  id: string;
  appointment_id: string;
  instructions: string | null;
  created_at: string;
  approved_at?: string | null;
  approved_by_user_id?: string | null;
  lines?: {
    drug_name: string;
    dose: string | null;
    frequency: string | null;
    duration: string | null;
    quantity: string | null;
    route: string | null;
    instructions: string | null;
    position: number;
  }[];
}): Prescription => ({
  id: row.id,
  appointmentId: row.appointment_id,
  instructions: row.instructions,
  createdAt: row.created_at,
  approvedAt: row.approved_at ?? null,
  approvedByUserId: row.approved_by_user_id ?? null,
  lines: (row.lines ?? [])
    .slice()
    .sort((a, b) => a.position - b.position)
    .map((line) => ({
      drugName: line.drug_name,
      dose: line.dose ?? "",
      frequency: line.frequency ?? "",
      duration: line.duration ?? "",
      quantity: line.quantity ?? "",
      route: line.route ?? "",
      instructions: line.instructions ?? "",
      position: line.position,
    })),
});

/**
 * The visit's prescription: one original, then a chain of corrections appended beside it.
 *
 * The answer to a write is the whole chain, so the screen re-reads it from the API rather
 * than adding a row it hopes the server stored.
 */
export function usePrescriptions(providerId: string | null, appointmentId: string | null): {
  current: Prescription | null;
  chain: Prescription[];
  state: LoadState;
  reload: () => void;
} {
  const path =
    providerId === null || appointmentId === null ? null : `providers/${providerId}/appointments/${appointmentId}/prescriptions`;
  const { data, state, reload } = useOne<{
    current?: Parameters<typeof prescriptionOf>[0] | null;
    records?: Parameters<typeof prescriptionOf>[0][];
  }>(path);

  return {
    current: data?.current === undefined || data.current === null ? null : prescriptionOf(data.current),
    chain: (data?.records ?? []).map(prescriptionOf),
    state,
    reload,
  };
}

export const writePrescription = async (providerId: string, appointmentId: string, body: PrescriptionBody): Promise<unknown> =>
  send(`providers/${providerId}/appointments/${appointmentId}/prescriptions`, "POST", body);

/**
 * The same sheet, saved again while the visit is open: the doctor fixes what he wrote and
 * saves, and the signature moves to the moment he last saved. The API refuses it once the
 * visit has ended - there a change is a correction, not a rewrite.
 */
export const rewritePrescription = async (providerId: string, prescriptionId: string, body: PrescriptionBody): Promise<unknown> =>
  send(`providers/${providerId}/prescriptions/${prescriptionId}`, "PUT", body);

/**
 * The visit's note, written once by its own doctor.
 *
 * The API keeps one note per visit and answers 409 when one is already there; a change is
 * an amendment appended to the chain, never an edit of what was written. So there is no
 * update call here - only a write and a correction.
 */
export const writeMedicalRecord = async (
  providerId: string,
  appointmentId: string,
  body: { diagnosis: string; notes: string },
): Promise<unknown> => send(`providers/${providerId}/appointments/${appointmentId}/medical-record`, "POST", body);

export const correctMedicalRecord = async (
  providerId: string,
  recordId: string,
  body: { diagnosis: string; notes: string },
): Promise<unknown> => send(`providers/${providerId}/medical-records/${recordId}/corrections`, "POST", body);

/**
 * Records a confirmation without a call: the person is at the centre.
 *
 * The call centre's route is the phone's, and it refuses a booking the desk took in
 * person because no call was ever made. This one says what actually happened, and the
 * record keeps the name of whoever pressed it.
 */
export const confirmInPerson = async (
  providerId: string,
  appointmentId: string,
): Promise<{ confirmation_state?: string; previous?: string }> =>
  send(`providers/${providerId}/appointments/${appointmentId}/confirmed-in-person`, "POST");

export const confirmBooking = async (
  providerId: string,
  appointmentId: string,
  answer: Confirmation,
): Promise<{ confirmation_state?: string; previous?: string }> =>
  send(
    `providers/${providerId}/appointments/${appointmentId}/${answer === "confirmed" ? "confirm-booking" : "not-confirmed"}`,
    "POST",
  );

/**
 * Takes the call.
 *
 * Claiming is the lock: two employees pressing استلام on the same patient cannot both
 * win, and the one that loses is told the call is already someone else's. From then on
 * the visit is on the claimer's list and off the shared pool.
 */
export const claimCall = async (
  providerId: string,
  appointmentId: string,
): Promise<{ confirmation_owner_user_id?: string; confirmation_claimed_by_me?: boolean }> =>
  send(`providers/${providerId}/appointments/${appointmentId}/claim`, "POST");

/** Takes a colleague's claim over, for a member who manages the team.
 *
 * The claim is transferred rather than released: the taker owns the call from that
 * moment, and the history keeps both. The refusals are the API's own sentences - the
 * visit is no longer booked (confirmation_already_decided), or the holder changed in
 * between (claim_taken) - and each one is shown as it arrives.
 */
export const takeOverClaim = async (
  providerId: string,
  appointmentId: string,
): Promise<{ previous_owner_user_id?: string }> =>
  send(`providers/${providerId}/appointments/${appointmentId}/claim/takeover`, "POST");

/**
 * Gives a claimed call back to the shared queue.
 *
 * DELETE .../claim: the holder hands the call back, and a member with the staff
 * capability can free one whose holder has gone home. Nothing about the confirmation
 * changes - the visit stays محجوز - only who owns the call, so the row returns to the
 * queue everyone sees. The refusals are the API's own: not_claimed, claim_taken.
 */
export const releaseCall = async (providerId: string, appointmentId: string): Promise<{ ok?: boolean }> =>
  send(`providers/${providerId}/appointments/${appointmentId}/claim`, "DELETE");

export const cancelBooking = async (
  appointmentId: string,
  reason: string,
): Promise<{ status?: string }> => send(`appointments/${appointmentId}/cancel`, "POST", { reason });

/* ── the centre's own face ─────────────────────────────────────────────────── */

export interface CentreBranding {
  name: string | null;
  /** The centre's own second colour; null when it never chose one. */
  secondary: string | null;
  /** The line the centre writes under its name; null when it has none. */
  slogan: string | null;
  colour: string | null;
  logoUrl: string | null;
  /**
   * The same logo with its white background taken out, for the coloured surfaces.
   *
   * Null when the upload was already transparent or needed no stripping, and a surface
   * that gets null draws the original: a logo is never missing, only sometimes a square.
   */
  logoTransparentUrl: string | null;
  /**
   * The texture the centre put behind its coloured surfaces.
   *
   * Null for a centre that never uploaded one, and a surface that gets null keeps its
   * flat colour: a pattern is a choice, never something the screens invent.
   */
  patternUrl: string | null;
  /**
   * Whether the API this console is talking to knows about patterns at all.
   *
   * The field is absent on a server that was built before the feature, and a screen that
   * offered an upload there would blame the person's picture for a server that has no
   * route to take it. Absent means "not deployed yet", not "no pattern".
   */
  patternSupported: boolean;
  /** The centre's own currency, as every amount on its screens is said in it. */
  currency: string | null;
}

interface ApiProviderFace {
  display_name?: string | null;
  name_ar?: string | null;
  slogan?: string | null;
  secondary_color?: string | null;
  brand_color?: string | null;
  logo_url?: string | null;
  logo_transparent_url?: string | null;
  pattern_url?: string | null;
  currency?: string | null;
}

/**
 * What the institution is called and how it looks.
 *
 * `GET providers/{provider}` is the centre's own record, so a surface that draws the
 * institution draws this and not the deployment's name: the centre's name, the colour it
 * picked at setup, and its logo when it has one.
 */
/* ── the messaging credential: what sends a patient's code ─────────────────── */

/**
 * The state of the credential the centre's patient codes are sent with.
 *
 * The API answers four characters and where they came from, never the key itself: there
 * is no route that returns it, so this screen cannot show it even by mistake.
 */
export interface MessagingState {
  gateway: string;
  baseUrl: string;
  language: string;
  keySet: boolean;
  keyLast4: string | null;
  /** Which answer is in force: the centre's own row, or the deployment's settings. */
  source: "database" | "environment";
  updatedAt: string | null;
  updatedBy: string | null;
}

interface ApiMessaging {
  gateway?: string | null;
  base_url?: string | null;
  language?: string | null;
  key_set?: boolean;
  key_last4?: string | null;
  source?: string | null;
  updated_at?: string | null;
  updated_by?: string | null;
}

export function useMessaging(providerId: string | null): {
  messaging: MessagingState | null;
  state: LoadState;
  forbidden: boolean;
  reload: () => void;
} {
  const { data, state, forbidden, reload } = useOne<ApiMessaging>(
    providerId === null ? null : `providers/${providerId}/messaging`,
  );

  return {
    messaging:
      data === null
        ? null
        : {
            gateway: data.gateway ?? "authevo",
            baseUrl: data.base_url ?? "https://api.authevo.dev",
            language: data.language ?? "ar",
            keySet: data.key_set === true,
            keyLast4: typeof data.key_last4 === "string" && data.key_last4 !== "" ? data.key_last4 : null,
            source: data.source === "database" ? "database" : "environment",
            updatedAt: data.updated_at ?? null,
            updatedBy: data.updated_by ?? null,
          },
    state,
    forbidden,
    reload,
  };
}

export function useCentreBranding(providerId: string | null): { branding: CentreBranding; state: LoadState } {
  const { data, state } = useOne<{ provider?: ApiProviderFace }>(providerId === null || providerId === "" ? null : `providers/${providerId}`);
  const row = data?.provider;

  return {
    branding: {
      name: row?.name_ar ?? row?.display_name ?? null,
      slogan: typeof row?.slogan === "string" && row.slogan.trim() !== "" ? row.slogan : null,
      secondary: typeof row?.secondary_color === "string" && row.secondary_color.trim() !== "" ? row.secondary_color : null,
      colour: typeof row?.brand_color === "string" ? row.brand_color : null,
      // The API serves the logo on its own origin; the browser talks to this app's origin,
      // so the bytes come through the proxy that carries the session.
      logoUrl:
        typeof row?.logo_url === "string" && row.logo_url !== ""
          ? proxied(row.logo_url)
          : null,
      logoTransparentUrl:
        typeof row?.logo_transparent_url === "string" && row.logo_transparent_url !== ""
          ? proxied(row.logo_transparent_url)
          : null,
      patternUrl:
        typeof row?.pattern_url === "string" && row.pattern_url !== ""
          ? proxied(row.pattern_url)
          : null,
      // A server built before patterns answers without the key at all; one that has the
      // feature answers with the key, null included.
      patternSupported: row !== undefined && "pattern_url" in row,
      currency: typeof row?.currency === "string" ? row.currency : null,
    },
    state,
  };
}
