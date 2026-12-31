"use client";

import { CalendarDays } from "lucide-react";
import { useRef } from "react";
import { dayLabel } from "@/lib/format";

/**
 * The day, as words, with the browser's own calendar behind it.
 *
 * A native date field draws its value in the browser's locale, not the page's: on this
 * machine «8 يناير» came out as «01/08/2027» in one place and «08/2027» in another, and
 * an Egyptian clinic reads 01/08 as the first of August. So the day is written the way
 * every other date on these screens is written, and the native field stays underneath as
 * the picker - the control people already know, saying the date people already read.
 */
export function DayPicker({
  day,
  onChange,
}: {
  day: string;
  onChange: (day: string) => void;
}) {
  const picker = useRef<HTMLInputElement | null>(null);

  return (
    <span className="relative inline-flex items-center">
      <button
        type="button"
        onClick={() => {
          const field = picker.current as (HTMLInputElement & { showPicker?: () => void }) | null;

          if (field === null) return;

          if (typeof field.showPicker === "function") field.showPicker();
          else field.focus();
        }}
        aria-label="اختر اليوم"
        className="inline-flex items-center gap-1.5 rounded-[4px] border border-[var(--line-strong)] px-2 py-1 text-[12px] tabular-nums text-[var(--muted-strong)] hover:bg-[var(--wash)]"
      >
        <CalendarDays size={13} />
        {dayLabel(day)}
      </button>
      <input
        ref={picker}
        type="date"
        value={day}
        onChange={(event) => {
          if (event.target.value !== "") onChange(event.target.value);
        }}
        aria-label="اختر اليوم"
        tabIndex={-1}
        className="pointer-events-none absolute h-0 w-0 opacity-0"
      />
    </span>
  );
}
