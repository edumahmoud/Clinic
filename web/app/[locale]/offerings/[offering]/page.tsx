import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { dictionary, formatDateTime, isLocale, type Locale } from '@/lib/i18n';
import type { Slot } from '@/lib/types';

type AvailabilityResponse = {
  offering_id: string;
  timezone: string;
  from: string;
  to: string;
  slots: Slot[];
};

function today(): string {
  return new Date().toISOString().slice(0, 10);
}

function inDays(days: number): string {
  const date = new Date();
  date.setUTCDate(date.getUTCDate() + days);

  return date.toISOString().slice(0, 10);
}

export default async function OfferingPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; offering: string }>;
  searchParams: Promise<{ from?: string; to?: string }>;
}) {
  const { locale, offering } = await params;
  const query = await searchParams;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  const from = query.from ?? today();
  const to = query.to ?? inDays(14);

  let data: AvailabilityResponse | null = null;
  let error: string | null = null;

  try {
    data = await apiFetch<AvailabilityResponse>(
      `/api/v1/marketplace/offerings/${offering}/availability?from=${from}&to=${to}`,
    );
  } catch (caught) {
    error = caught instanceof ApiError ? `API ${caught.status}` : 'Network error';
  }

  return (
    <main className="stack">
      <header className="topbar">
        <Link href={`/${active}/providers`} className="pill">
          ←
        </Link>
        <LocaleSwitch locale={active} />
      </header>
      <h1 className="title">{t.availability}</h1>

      <form className="card stack" method="get">
        <label>
          <span className="muted">{t.from}</span>
          <input name="from" type="date" defaultValue={from} />
        </label>
        <label>
          <span className="muted">{t.to}</span>
          <input name="to" type="date" defaultValue={to} />
        </label>
        <button className="button" type="submit">
          ⟳
        </button>
      </form>

      {error !== null ? (
        <p className="card muted" role="alert">
          {error}
        </p>
      ) : data === null || data.slots.length === 0 ? (
        <p className="card muted">{t.noSlots}</p>
      ) : (
        <ul className="stack" style={{ listStyle: 'none', padding: 0 }}>
          {data.slots.map((slot) => (
            <li key={slot.id}>
              <Link
                className="card"
                href={`/${active}/book/${slot.id}?offering=${offering}`}
                style={{ display: 'flex', justifyContent: 'space-between', textDecoration: 'none' }}
              >
                <span>{formatDateTime(slot.starts_at, active, data?.timezone)}</span>
                <span className="pill">{data?.timezone}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </main>
  );
}
