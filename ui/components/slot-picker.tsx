import Link from 'next/link';
import { clock, count, weekdayName } from '@/lib/format';
import type { Locale, Translate } from '@/lib/i18n';
import type { Slot } from '@/lib/types';

export type SlotDay = { day: string; open: number; slots: Slot[]; taken: Slot[]; dead: Slot[] };

const plusDays = (from: string, days: number): string => {
  const date = new Date(`${from}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);

  return date.toISOString().slice(0, 10);
};

/**
 * The same ten days and the same grid everywhere a doctor's time is read.
 *
 * The desk, the call centre and the patient all see one picture of a day - what is free,
 * what is taken and what is closed - because it is one component and not three that
 * happen to look alike.
 */
export const groupDays = (
  slots: Slot[] | undefined,
  unavailable: Slot[] | undefined,
  from: string,
  length = 10,
): SlotDay[] => {
  const days: SlotDay[] = [];

  for (let offset = 0; offset < length; offset += 1) {
    const key = plusDays(from, offset);
    const of = (list: Slot[] | undefined): Slot[] => (list ?? []).filter((slot) => slot.starts_at.slice(0, 10) === key);

    days.push({
      day: key,
      open: of(slots).length,
      slots: of(slots),
      taken: of(unavailable).filter((slot) => slot.state === 'booked'),
      dead: of(unavailable).filter((slot) => slot.state !== 'booked'),
    });
  }

  return days;
};

const Check = () => (
  <svg width="11" height="11" viewBox="0 0 12 12" aria-hidden="true">
    <path d="M2 6.4 4.6 9 10 3.2" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" />
  </svg>
);

const Lock = () => (
  <svg width="10" height="11" viewBox="0 0 12 13" aria-hidden="true">
    <rect x="1.5" y="5.5" width="9" height="6.5" rx="1.6" fill="none" stroke="currentColor" strokeWidth="1.3" />
    <path d="M3.7 5.5V3.9a2.3 2.3 0 0 1 4.6 0v1.6" fill="none" stroke="currentColor" strokeWidth="1.3" />
  </svg>
);

export function SlotPicker({
  locale,
  t,
  days,
  chosenDay,
  chosenSlot,
  hrefFor,
  title,
  subtitle,
  timezone,
  readOnly = false,
}: {
  locale: Locale;
  t: Translate;
  days: SlotDay[];
  chosenDay: string;
  chosenSlot: string | null;
  /** A link for a day or a slot; null means this reader may look but not take. */
  hrefFor: (day: string, slot: string | null) => string | null;
  title?: string | null;
  subtitle?: string | null;
  timezone?: string | null;
  /** A reader who may look but not take: no chosen state, and no swatch for one. */
  readOnly?: boolean;
}) {
  // Only the days that actually hold a free time: a day with nothing to offer is not a
  // choice, and a strip of closed days is a wall the reader has to read past.
  const open = days.filter((entry) => entry.open > 0);
  const active = open.find((entry) => entry.day === chosenDay) ?? open[0] ?? null;
  const cell = active;

  return (
    <>
      {title !== undefined && title !== null && (
        <div className="svccard">
          <div>
            <b>{title}</b>
            <span>{subtitle ?? '—'}</span>
          </div>
          <span className="tz">{t('market.availability.timezone', { timezone: timezone ?? '—' })}</span>
        </div>
      )}

      {open.length === 0 && <p className="none">{t('booking.noDays')}</p>}

      {open.length > 0 && (
      <div className="daystrip">
        {open.map((entry) => {
          const target = hrefFor(entry.day, null);
          const className = entry.day === active?.day ? 'dcell on' : 'dcell';
          const body = (
            <>
              <span>{weekdayName(entry.day, locale)}</span>
              <b className="num">{entry.day.slice(8, 10)}</b>
              <span>{t('booking.availableCount', { count: count(entry.open) })}</span>
            </>
          );

          return target === null ? (
            <span className={className} key={entry.day}>
              {body}
            </span>
          ) : (
            <Link className={className} key={entry.day} href={target}>
              {body}
            </Link>
          );
        })}
      </div>
      )}

      {cell !== null && (
        <>
          <div className="slots slotgrid six">
            {cell.slots.map((slot) => {
              const target = hrefFor(cell.day, slot.id);
              const chosen = slot.id === chosenSlot;
              const body = (
                <>
                  {chosen && <Check />}
                  {clock(slot.starts_at)}
                </>
              );

              return target === null ? (
                <span className={chosen ? 'slot on chosen' : 'slot on'} key={slot.id}>
                  {body}
                </span>
              ) : (
                <Link className={chosen ? 'slot on chosen' : 'slot on'} key={slot.id} href={target}>
                  {body}
                </Link>
              );
            })}

            {cell.taken.map((slot) => (
              <span className="slot booked" key={slot.id}>
                {clock(slot.starts_at)}
                <Lock />
              </span>
            ))}

            {cell.dead.map((slot) => (
              <span className="slot dead" key={slot.id}>
                {clock(slot.starts_at)}
              </span>
            ))}
          </div>

          {cell.slots.length === 0 && cell.taken.length === 0 && <p className="none">{t('booking.noSlots')}</p>}

          <div className="legend">
            <span>
              <i className="sw on" />
              {t('booking.legend.available')}
            </span>
            <span>
              <i className="sw booked" />
              {t('booking.legend.booked')}
            </span>
            {!readOnly && (
              <span>
                <i className="sw chosen" />
                {t('booking.legend.chosen')}
              </span>
            )}
          </div>
        </>
      )}
    </>
  );
}
