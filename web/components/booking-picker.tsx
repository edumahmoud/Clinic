"use client";

import { Check, Lock } from "lucide-react";
import { useMemo, useState, useTransition } from "react";

import { bookSlot, loadSlots, type Slot } from "@/lib/actions/booking";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass } from "./ui";

export type OfferingChoice = {
  id: string;
  service: string;
  doctor: string;
  branch: string | null;
  branchId?: string | null;
  price: string;
  duration: number;
};

function isoDate(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function timeOf(iso: string, timezone: string): string {
  // The API answers in UTC; the screen shows the clinic's clock.
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: timezone,
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(new Date(iso));

  return parts;
}

function dayKeyOf(iso: string, timezone: string): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: timezone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date(iso));
}

export function BookingPicker({
  offerings,
  locale,
  initial,
  initialSelected,
  onBook,
}: {
  offerings: OfferingChoice[];
  locale: Locale;
  initial?: { offering: string; timezone: string; slots: Slot[]; taken: Slot[] };
  initialSelected?: string | null;
  /** Who books. The desk books for a chosen patient; the picker does not care which. */
  onBook?: (slotId: string, branchId?: string | null) => Promise<{ ok: boolean; reference?: string; message?: string }>;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [offering, setOffering] = useState<string>(initial?.offering ?? offerings[0]?.id ?? "");
  const [timezone, setTimezone] = useState(initial?.timezone ?? "Africa/Cairo");
  const [slots, setSlots] = useState<Slot[]>(initial?.slots ?? []);
  const [taken, setTaken] = useState<Slot[]>(initial?.taken ?? []);
  const [day, setDay] = useState<string | null>(null);
  const [selected, setSelected] = useState<string | null>(initialSelected ?? null);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const days = useMemo(() => {
    const list: string[] = [];
    const today = new Date();

    for (let index = 0; index < 14; index += 1) {
      const date = new Date(today.getFullYear(), today.getMonth(), today.getDate() + index);
      list.push(isoDate(date));
    }

    return list;
  }, []);

  const slotsByDay = useMemo(() => {
    const map = new Map<string, Slot[]>();

    for (const slot of slots) {
      const key = dayKeyOf(slot.starts_at, timezone);
      map.set(key, [...(map.get(key) ?? []), slot]);
    }

    return map;
  }, [slots, timezone]);

  const takenByDay = useMemo(() => {
    const map = new Map<string, Slot[]>();

    for (const slot of taken) {
      const key = dayKeyOf(slot.starts_at, timezone);
      map.set(key, [...(map.get(key) ?? []), slot]);
    }

    return map;
  }, [taken, timezone]);

  function fetchWindow(nextOffering: string, from: string, to: string) {
    start(async () => {
      const result = await loadSlots(nextOffering, from, to);

      if (!result.ok) {
        setError(result.message === "unreachable" ? t("error.unreachable") : t("error.failed"));

        return;
      }

      setError(null);
      setTimezone(result.data.timezone);
      setSlots(result.data.slots);
      setTaken(result.data.taken);
      setSelected(null);
    });
  }

  function chooseOffering(nextOffering: string) {
    setOffering(nextOffering);
    setDay(null);
    fetchWindow(nextOffering, days[0], days[days.length - 1]);
  }

  const currentDay = day ?? days[0];
  const daySlots = slotsByDay.get(currentDay) ?? [];
  const dayTaken = takenByDay.get(currentDay) ?? [];

  const merged = [...daySlots.map((slot) => ({ ...slot, free: true })), ...dayTaken.map((slot) => ({ ...slot, free: false }))].sort(
    (left, right) => left.starts_at.localeCompare(right.starts_at),
  );

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <div className="flex flex-wrap gap-2">
        {offerings.map((choice) => (
          <button
            key={choice.id}
            type="button"
            onClick={() => chooseOffering(choice.id)}
            aria-pressed={offering === choice.id}
            className={
              offering === choice.id
                ? "rounded-field border-select bg-select-tint px-3 py-2 text-start text-sm font-semibold text-select-ink"
                : "rounded-field border border-line bg-surface px-3 py-2 text-start text-sm text-ink-soft hover:bg-line-soft"
            }
          >
            <span className="block">{choice.service}</span>
            <span className={offering === choice.id ? "block text-xs opacity-90" : "block text-xs text-ink-muted"}>
              {choice.doctor}
              {choice.branch !== null ? ` · ${choice.branch}` : ""}
            </span>
          </button>
        ))}
      </div>

      {slots.length === 0 && taken.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">
          <p>{t("booking.pickDay")}</p>
          <button
            type="button"
            className={buttonClass("secondary", "sm")}
            disabled={pending || offering === ""}
            onClick={() => fetchWindow(offering, days[0], days[days.length - 1])}
          >
            {pending ? t("loading") : t("booking.showTimes")}
          </button>
        </Card>
      ) : (
        <>
          <div className="flex gap-2 overflow-x-auto pb-1">
            {days.map((date) => {
              const free = slotsByDay.get(date)?.length ?? 0;
              const busy = takenByDay.get(date)?.length ?? 0;
              const isToday = date === currentDay;

              return (
                <button
                  key={date}
                  type="button"
                  onClick={() => {
                    setDay(date);
                    setSelected(null);
                  }}
                  aria-pressed={isToday}
                  className={
                    isToday
                      ? "min-w-24 rounded-field border border-select bg-select-tint px-3 py-2 text-center text-select-ink"
                      : free > 0
                        ? "min-w-24 rounded-field border border-brand/30 bg-brand-tint px-3 py-2 text-center text-ink hover:border-brand"
                        : "min-w-24 rounded-field border border-line bg-surface px-3 py-2 text-center text-ink-muted hover:bg-line-soft"
                  }
                >
                  <span className={isToday ? "flex items-center justify-center gap-1 text-xs opacity-90" : "block text-xs text-ink-muted"}>
                    {isToday ? <Check size={12} aria-hidden="true" /> : null}
                    {t(`booking.weekdays.${new Date(`${date}T12:00:00`).getDay()}` as MessageKey)}
                  </span>
                  <span className="block text-sm font-semibold num">{date.slice(8, 10)}</span>
                  <span className={isToday ? "block text-[11px] opacity-90" : "block text-[11px] text-ink-muted"}>
                    {free > 0 ? t("booking.freeCount", { count: free }) : busy > 0 ? t("booking.full") : t("booking.none")}
                  </span>
                </button>
              );
            })}
          </div>

          <Card className="p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
              <p className="text-sm font-semibold">{t("booking.times")}</p>
              <span className="text-xs text-ink-muted">
                {t("booking.timezone")} <span className="ltr-island">{timezone}</span>
              </span>
            </div>

            {merged.length === 0 ? (
              <p className="py-6 text-center text-sm text-ink-soft">{t("booking.noTimes")}</p>
            ) : (
              <div className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-6">
                {merged.map((slot) =>
                  slot.free ? (
                    <button
                      key={slot.id}
                      type="button"
                      onClick={() => setSelected(slot.id)}
                      aria-pressed={selected === slot.id}
                      className={
                        selected === slot.id
                          ? "flex min-h-9 flex-col items-center justify-center gap-0.5 rounded-field border border-select bg-select-tint px-2 pb-1 pt-0 font-semibold text-select-ink"
                          : "rounded-field border border-brand/30 bg-brand-tint px-2 py-2 text-sm text-ink hover:border-brand hover:font-semibold"
                      }
                    >
                      {selected === slot.id ? (
                        <>
                          <span className="num ltr-island text-xs leading-none">
                            {timeOf(slot.starts_at, timezone)}
                          </span>
                          <Check size={12} aria-hidden="true" strokeWidth={3} />
                        </>
                      ) : (
                        <span className="num ltr-island">{timeOf(slot.starts_at, timezone)}</span>
                      )}
                    </button>
                  ) : (
                    <span
                      key={slot.id}
                      aria-disabled="true"
                      title={t("booking.taken")}
                      className="flex cursor-not-allowed items-center justify-center gap-1.5 rounded-field border border-ink/15 bg-ink/10 px-2 py-2 text-center text-sm text-ink-muted"
                    >
                      <Lock aria-hidden className="size-3 shrink-0" strokeWidth={2.4} />
                      <span className="slot-struck num ltr-island">{timeOf(slot.starts_at, timezone)}</span>
                    </span>
                  ),
                )}
              </div>
            )}

            <div className="mt-3 flex flex-wrap items-center gap-3 text-xs text-ink-muted">
              <span className="flex items-center gap-1.5">
                <span className="size-3 rounded-sm border border-brand/30 bg-brand-tint" /> {t("booking.legendFree")}
              </span>
              <span className="flex items-center gap-1.5">
                <span className="size-3 rounded-sm border border-ink/15 bg-ink/10" /> {t("booking.legendTaken")}
              </span>
              <span className="flex items-center gap-1.5">
                <span className="size-3 rounded-sm border border-select bg-select-tint" /> {t("booking.selected")}
              </span>
            </div>
          </Card>

          <div className="flex justify-start">
            <button
              type="button"
              className={buttonClass("primary")}
              disabled={selected === null || pending}
              onClick={() => {
                if (selected === null) {
                  return;
                }

                start(async () => {
                  const result =
                    onBook !== undefined
                      ? await onBook(selected, offerings.find((item) => item.id === offering)?.branchId)
                      : await bookSlot(offering, selected);

                  if (!result.ok) {
                    fetchWindow(offering, days[0], days[days.length - 1]);
                    setError(
                      result.message === "slot_taken"
                        ? t("booking.slotTaken")
                        : result.message === "unauthenticated"
                          ? t("error.unauthenticated")
                          : t("error.failed"),
                    );

                    return;
                  }

                  setMessage(
                    result.reference !== undefined
                      ? t("booking.booked", { reference: result.reference })
                      : t("booking.bookedNoReference"),
                  );
                  setSelected(null);
                  fetchWindow(offering, days[0], days[days.length - 1]);
                });
              }}
            >
              {pending ? t("loading") : t("booking.confirm")}
            </button>
          </div>
        </>
      )}
    </div>
  );
}
