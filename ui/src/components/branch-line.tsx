"use client";

import { STATUS_LABEL } from "@/lib/format";
import { dayText, type HoursWeek } from "@/components/hours";

/**
 * One branch, as both screens that list branches draw it.
 *
 * The settings screen had its own copy of this row, and the copy drifted: a cross beside
 * «إيقاف», a pin emoji in the meta line, a second set of labels. One component, used in
 * both places, is the only way the two stay the same.
 *
 * Nothing here deletes a branch. A branch that stops being used is stopped: its history
 * and its visits stay, and it leaves the patient's choice.
 */
export function BranchLine({
  branch,
  mayWrite,
  busy,
  onEdit,
  onMakePrimary,
  onToggle,
}: {
  branch: {
    id: string;
    name: string;
    code: string;
    city: string | null;
    addressLine: string | null;
    phone: string | null;
    status: string;
    isPrimary: boolean;
    latitude: number | null;
    longitude: number | null;
    /** The branch's own week, or null when it follows the centre's. */
    hours?: HoursWeek | null;
  };
  mayWrite: boolean;
  busy?: boolean;
  onEdit: () => void;
  onMakePrimary?: () => void;
  onToggle?: () => void;
}) {
  const active = branch.status === "active";
  // Today's hours, in the branch's own week. The week itself lives on the edit form; a
  // list row that printed seven days would be a screen inside a line.
  const todayKey = ["sun", "mon", "tue", "wed", "thu", "fri", "sat"][new Date().getDay()] ?? "sat";

  return (
    <div className="flex flex-wrap items-center gap-3 py-3">
      <div className="min-w-0 flex-1">
        <p className="flex flex-wrap items-baseline gap-2 text-[13px] font-semibold text-[var(--ink)]">
          {branch.name}
          {branch.isPrimary ? <span className="text-[12px] font-normal text-[var(--muted)]">الفرع الرئيسي</span> : null}
          {active ? null : (
            <span className="text-[12px] font-normal text-[var(--muted)]">
              {(STATUS_LABEL as Record<string, string>)[branch.status] ?? branch.status}
            </span>
          )}
        </p>
        <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[12px] text-[var(--muted)]">
          {branch.city === null || branch.city === "" ? null : <span>{branch.city}</span>}
          {branch.phone === null || branch.phone === "" ? null : (
            <span dir="ltr" className="truncate">
              {branch.phone}
            </span>
          )}
          {branch.addressLine === null || branch.addressLine === "" ? null : (
            <span className="truncate">{branch.addressLine}</span>
          )}
          <span>
            {branch.hours === undefined || branch.hours === null
              ? "يتبع ساعات المركز"
              : `اليوم ${dayText(branch.hours[todayKey])}`}
          </span>
          {branch.latitude === null || branch.longitude === null ? (
            <span>بلا دبوس على الخريطة</span>
          ) : (
            <a
              href={`https://www.openstreetmap.org/?mlat=${branch.latitude}&mlon=${branch.longitude}#map=17/${branch.latitude}/${branch.longitude}`}
              target="_blank"
              rel="noreferrer"
              className="hover:text-[var(--ink)] hover:underline"
            >
              عرض على الخريطة
            </a>
          )}
        </p>
      </div>

      {mayWrite ? (
        <div className="flex shrink-0 flex-wrap items-center gap-3 text-[12px]">
          <button type="button" onClick={onEdit} className="font-semibold text-[var(--ink)] hover:underline">
            تعديل
          </button>
          {branch.isPrimary || onMakePrimary === undefined ? null : (
            <button
              type="button"
              disabled={busy === true}
              onClick={onMakePrimary}
              className="text-[var(--muted)] hover:text-[var(--ink)] disabled:opacity-40"
            >
              اجعله رئيسيًا
            </button>
          )}
          {onToggle === undefined ? null : (
            <button
              type="button"
              disabled={busy === true}
              onClick={onToggle}
              className="text-[var(--muted)] hover:text-[var(--ink)] disabled:opacity-40"
            >
              {active ? "إيقاف" : "تشغيل"}
            </button>
          )}
        </div>
      ) : null}
    </div>
  );
}
