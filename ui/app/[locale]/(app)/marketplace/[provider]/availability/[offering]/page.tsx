import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { clock, dateLong, money, nounCount } from '@/lib/format';
import { isLocale, translator, type Translate } from '@/lib/i18n';
import { orRaw } from '@/lib/labels';
import type { MarketAvailability, MarketOfferings, Slot } from '@/lib/types';

const day = (value: string | string[] | undefined, fallback: string): string =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;

const today = (): string => new Date().toISOString().slice(0, 10);

const plusDays = (from: string, days: number): string => {
  const date = new Date(`${from}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);

  return date.toISOString().slice(0, 10);
};

const state = (slot: Slot): 'on' | 'taken' | 'off' =>
  slot.state === 'available' ? 'on' : slot.state === 'booked' ? 'taken' : 'off';

/**
 * The times a patient may take, and the times they may not with the reason.
 *
 * A full day is drawn as full - the taken and unavailable times are on the screen with
 * their reason - instead of a day that looks empty and turns out to be unbookable.
 */
export default async function AvailabilityPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; provider: string; offering: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { locale, provider, offering } = await params;
  const query = await searchParams;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);
  const askedFrom = day(query.from, today());
  const askedTo = day(query.to, plusDays(askedFrom, 7));
  const from = askedFrom <= askedTo ? askedFrom : askedTo;
  const to = askedFrom <= askedTo ? askedTo : askedFrom;

  let answer: MarketAvailability | null = null;
  let service: string | null = null;
  let price: string | null = null;
  let forbidden = false;

  try {
    const [times, catalogue] = await Promise.all([
      api<MarketAvailability>(`/marketplace/offerings/${offering}/availability?from=${from}&to=${to}`),
      api<MarketOfferings>(`/marketplace/providers/${provider}/offerings`),
    ]);

    answer = times;

    const chosen = catalogue.offerings.find((row) => row.id === offering);
    const names = new Map(catalogue.services.map((row) => [row.id, row.name_ar]));

    service = chosen === undefined ? null : (chosen.service_name ?? names.get(chosen.service_id) ?? null);
    price = chosen === undefined ? null : money(chosen.price_minor, chosen.currency);
  } catch (error) {
    forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);
  }

  if (answer === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const byDay = new Map<string, Slot[]>();

  for (const slot of [...answer.slots, ...answer.taken, ...answer.unavailable_slots]) {
    const key = slot.starts_at.slice(0, 10);
    byDay.set(key, [...(byDay.get(key) ?? []), slot]);
  }

  const days = [...byDay.entries()]
    .map(([key, slots]) => [key, [...slots].sort((a, b) => a.starts_at.localeCompare(b.starts_at))] as const)
    .sort((a, b) => a[0].localeCompare(b[0]));

  const open = answer.slots.length;

  return (
    <div className="page">
      <div className="head">
        <div>
          <Link className="crumb" href={`/${locale}/marketplace/${provider}`}>
            {t('market.backToProvider')}
          </Link>
          <h1>{service ?? t('market.availability.title')}</h1>
          <p>
            {t('market.availability.title')}
            {' · '}
            {answer.doctor_name ?? t('market.noDoctor')}
            {' · '}
            {answer.branch_name ?? t('market.noBranch')}
            {' · '}
            {t('market.availability.timezone', { timezone: answer.timezone })}
            {price === null ? '' : ` · ${price}`}
          </p>
        </div>
        <div className="r">
          <form className="range" method="get">
            <input type="date" name="from" dir="ltr" defaultValue={from} />
            <input type="date" name="to" dir="ltr" defaultValue={to} />
            <button className="btn p" type="submit">
              {t('market.availability.show')}
            </button>
          </form>
        </div>
      </div>

      <div className="fbar">
        <span className="pill">{nounCount(t, locale, open, 'market.slots')}</span>
      </div>

      {days.length === 0 && <div className="card"><div className="empty">{t('market.availability.none')}</div></div>}

      {days.map(([key, slots]) => (
        <div className="panel" key={key}>
          <b>{dateLong(key, locale)}</b>
          <div className="slots">
            {slots.map((slot) => (
              <span className={`slot ${state(slot)}`} key={slot.id}>
                {clock(slot.starts_at)}
                {slot.reason !== null && (
                  <small>{orRaw(t, `market.availability.reason.${slot.reason}`, slot.reason)}</small>
                )}
                {slot.state === 'booked' && <small>{t('market.availability.taken')}</small>}
              </span>
            ))}
          </div>
        </div>
      ))}
    </div>
  );
}
