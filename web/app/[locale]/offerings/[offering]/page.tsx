import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { dictionary, formatDate, formatDateTime, isLocale, type Locale } from '@/lib/i18n';
import type { Slot } from '@/lib/types';

type AvailabilityResponse = {
  offering_id: string;
  doctor_name: string | null;
  branch_name: string | null;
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
    error = caught instanceof ApiError ? (t.loadError ?? 'error') : (t.loadError ?? 'error');
  }

  return (
    <>
      <aside className="sidebar">
        <h1 className="page-title">{t.availability}</h1>
        <div className="card stack">
          <strong className="block">
            <bdi>{data?.doctor_name ?? t.doctor}</bdi>
          </strong>
          <span className="muted block" dir="auto">
            <bdi>{data?.branch_name ?? ''}</bdi>
          </span>
          <span className="pill">{data?.timezone ?? ''}</span>
        </div>
        <form className="card stack" method="get">
          <label className="field">
            <span className="muted">{t.from}</span>
            <input name="from" type="date" lang={active} defaultValue={from} />
          </label>
          <label className="field">
            <span className="muted">{t.to}</span>
            <input name="to" type="date" lang={active} defaultValue={to} />
          </label>
          <p className="muted">
            <bdi>
              {formatDate(from, active)} — {formatDate(to, active)}
            </bdi>
          </p>
          <button className="button button-secondary" type="submit">
            {t.refresh}
          </button>
        </form>
      </aside>

      <section className="main">
        {error !== null ? (
          <p className="card error" role="alert">
            {error}
          </p>
        ) : data === null || data.slots.length === 0 ? (
          <p className="card muted">{t.noSlots}</p>
        ) : (
          <ul className="slot-list">
            {data.slots.map((slot) => (
              <li key={slot.id}>
                <Link
                  className="card row-between"
                  href={`/${active}/book/${slot.id}?offering=${offering}`}
                  style={{ textDecoration: 'none' }}
                >
                  <span>{formatDateTime(slot.starts_at, active, data?.timezone)}</span>
                  <span className="pill">{t.book}</span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
