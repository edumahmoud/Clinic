"use client";

import { useState } from "react";
import { STATUS_LABEL } from "@/lib/format";
import { DayText, type HoursWeek } from "@/components/hours";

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
  centreHours = null,
  onEdit,
  onMakePrimary,
  onToggle,
  onDisplayLink,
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
  /** The centre's week: what a branch without its own opens on. */
  centreHours?: HoursWeek | null;
  mayWrite: boolean;
  busy?: boolean;
  onEdit: () => void;
  onMakePrimary?: () => void;
  onToggle?: () => void;
  /** Opens the branch's screen link: the monitor by the door. */
  onDisplayLink?: () => void;
}) {
  const [confirming, setConfirming] = useState(false);
  const active = branch.status === "active";
  // Today's hours, in the branch's own week. The week itself lives on the edit form; a
  // list row that printed seven days would be a screen inside a line.
  const todayKey = ["sun", "mon", "tue", "wed", "thu", "fri", "sat"][new Date().getDay()] ?? "sat";
  // The week the branch actually keeps: its own if it has one, the centre's otherwise.
  // A row says what today is, never where the rule came from.
  const week = branch.hours ?? centreHours;
  const today = week === null || week === undefined ? undefined : week[todayKey];

  return (
    <div className="flex flex-col gap-2 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
      <div className="min-w-0 flex-1">
        <p className="flex flex-wrap items-baseline gap-2 text-[14px] font-semibold text-[var(--ink)]">
          {branch.name}
          {branch.isPrimary ? <span className="text-[12px] font-normal text-[var(--muted)]">الفرع الرئيسي</span> : null}
          {active ? null : (
            <span className="text-[12px] font-normal text-[var(--muted)]">
              {(STATUS_LABEL as Record<string, string>)[branch.status] ?? "حالة أخرى"}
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
        </p>
        {/* Today is a fact about the branch, not a clause in its address: «اليوم غير محدد»
            inside the address sentence read as if the street were unknown. */}
        <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[12px] text-[var(--muted)]">
          <span>اليوم <DayText day={today} /></span>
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
        // On a phone the actions are their own band under a rule, never a word sharing a
        // baseline with the day's hours.
        <div className="flex shrink-0 flex-wrap items-center gap-3 border-t border-[var(--line-soft)] pt-2 text-[12px] sm:border-0 sm:pt-0">
          {onDisplayLink === undefined ? null : (
            <button type="button" onClick={onDisplayLink} className="font-semibold text-[var(--brand)] hover:underline">
              شاشة العرض
            </button>
          )}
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
          {branch.isPrimary && active ? null : onToggle === undefined ? null : confirming ? (
            // Stopping a branch is not a word beside تعديل: it takes a second, and the
            // second one names the branch it stops.
            <span className="flex items-center gap-2">
              <span className="text-[var(--ink)]">{active ? `إيقاف ${branch.name}؟` : `تشغيل ${branch.name}؟`}</span>
              <button
                type="button"
                disabled={busy === true}
                onClick={() => {
                  setConfirming(false);
                  onToggle();
                }}
                className="font-semibold text-[var(--alert)] hover:underline disabled:opacity-40"
              >
                تأكيد
              </button>
              <button type="button" onClick={() => setConfirming(false)} className="text-[var(--muted)] hover:text-[var(--ink)]">
                إلغاء
              </button>
            </span>
          ) : (
            <button
              type="button"
              disabled={busy === true}
              onClick={() => setConfirming(true)}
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
