"use client";

/**
 * A doctor's week: which days, which window on each, and how long a visit is.
 *
 * `GET providers/{provider}/doctors/{doctor}/availability` reads it and the `PUT` writes
 * it, per branch. The same week the app generates its slots from, so a centre that sets a
 * doctor's days here is setting the slots a patient can actually book.
 */

export interface AvailabilityDay {
  weekday: number;
  from: string;
  to: string;
  breakFrom: string | null;
  breakTo: string | null;
  /** How many visits this day takes. Empty means the doctor's own cap, or no cap. */
  maxAppointments: number | null;
}

export interface AvailabilityBranch {
  branchId: string;
  branchName: string;
  days: AvailabilityDay[];
}

export interface DoctorWeek {
  doctorProfileId: string;
  durationMinutes: number;
  cardColor: string | null;
  branches: AvailabilityBranch[];
}

export const WEEKDAYS = ["الأحد", "الاثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"];

interface ApiDay {
  weekday: number;
  from: string;
  to: string;
  break_from?: string | null;
  break_to?: string | null;
  max_appointments?: number | null;
}

interface ApiWeek {
  doctor_profile_id?: string;
  consultation_duration_minutes?: number;
  card_color?: string | null;
  branches?: { branch_id: string; branch_name?: string; days?: ApiDay[] }[];
}

const toWeek = (body: ApiWeek): DoctorWeek => ({
  doctorProfileId: body.doctor_profile_id ?? "",
  durationMinutes: body.consultation_duration_minutes ?? 30,
  cardColor: typeof body.card_color === "string" ? body.card_color : null,
  branches: (body.branches ?? []).map((branch) => ({
    branchId: branch.branch_id,
    branchName: branch.branch_name ?? "",
    days: (branch.days ?? []).map((day) => ({
      weekday: day.weekday,
      from: day.from.slice(0, 5),
      to: day.to.slice(0, 5),
      breakFrom: day.break_from === null || day.break_from === undefined ? null : day.break_from.slice(0, 5),
      breakTo: day.break_to === null || day.break_to === undefined ? null : day.break_to.slice(0, 5),
      maxAppointments: typeof day.max_appointments === "number" ? day.max_appointments : null,
    })),
  })),
});

export async function readWeek(providerId: string, doctorId: string): Promise<DoctorWeek> {
  const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${doctorId}/availability`, { cache: "no-store" });

  if (!answer.ok) throw new Error(String(answer.status));

  return toWeek((await answer.json()) as ApiWeek);
}

/** What the API says when it refuses a week, in words a manager can act on. */
const REFUSALS: Record<string, string> = {
  availability_needs_days: "اختر يومًا واحدًا على الأقل.",
  doctor_has_no_offering_in_that_branch: "الطبيب غير مرتبط بخدمة في هذا الفرع بعد.",
  weekday_repeated: "تكرّر اليوم في الأسبوع.",
  window_must_end_after_it_starts: "نهاية اليوم يجب أن تكون بعد بدايته.",
  break_needs_both_ends: "الاستراحة تحتاج بداية ونهاية.",
  break_must_end_after_it_starts: "نهاية الاستراحة يجب أن تكون بعد بدايتها.",
  break_must_sit_inside_the_window: "الاستراحة يجب أن تقع داخل ساعات اليوم.",
};

interface Refusal {
  reason?: string;
  branch_name?: string;
  weekday?: number;
  starts_at?: string;
  ends_at?: string;
  other_starts_at?: string;
  other_ends_at?: string;
}

/** The refusal body the API sends, when the answer is one. */
function asRefusal(raw: string): Refusal | null {
  const start = raw.indexOf("{");

  if (start < 0) return null;

  try {
    const parsed = JSON.parse(raw.slice(start)) as Refusal;

    return typeof parsed.reason === "string" ? parsed : null;
  } catch {
    return null;
  }
}

export function refusalText(raw: string): string {
  const refusal = asRefusal(raw);
  const day = refusal !== null && typeof refusal.weekday === "number" ? WEEKDAYS[refusal.weekday] : "";

  // A doctor works in one place at a time: the refusal names the branch and the hour it
  // already holds, so the person can change the week instead of guessing what clashed.
  if (refusal?.reason === "week_overlaps_branch") {
    const where = refusal.branch_name === "" || refusal.branch_name === undefined ? "فرع آخر" : refusal.branch_name;

    return `${day} ${refusal.starts_at}–${refusal.ends_at} يتقاطع مع ${where}: عنده ${refusal.other_starts_at}–${refusal.other_ends_at}.`;
  }

  if (refusal?.reason === "week_overlaps_itself") {
    return `${day} مكتوب مرتين: ${refusal.starts_at}–${refusal.ends_at} و${refusal.other_starts_at}–${refusal.other_ends_at}.`;
  }

  for (const [code, text] of Object.entries(REFUSALS)) {
    if (raw.includes(code)) return text;
  }

  return "لم يُحفظ هذا الأسبوع. راجع الساعات والاستراحات وحاول تاني.";
}

export async function saveWeek(
  providerId: string,
  doctorId: string,
  branchId: string,
  durationMinutes: number,
  days: AvailabilityDay[],
): Promise<DoctorWeek> {
  const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${doctorId}/availability`, {
    method: "PUT",
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      branch_id: branchId,
      consultation_duration_minutes: durationMinutes,
      days: days.map((day) => ({
        weekday: day.weekday,
        from: day.from,
        to: day.to,
        break_from: day.breakFrom,
        break_to: day.breakTo,
        // A day with no number of its own keeps the doctor's cap, so the field is sent
        // empty rather than left out: the week is written whole, and a missing number
        // would clear one the clinic had set.
        max_appointments: day.maxAppointments,
      })),
    }),
  });

  if (!answer.ok) throw new Error(await answer.text());

  return toWeek((await answer.json()) as ApiWeek);
}
