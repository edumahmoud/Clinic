import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';
import type { Offering, Service } from '@/lib/types';

type OfferingsResponse = { provider_id: string; services: Service[]; offerings: Offering[] };

export default async function ProviderPage({
  params,
}: {
  params: Promise<{ locale: string; provider: string }>;
}) {
  const { locale, provider } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  let data: OfferingsResponse | null = null;
  let error: string | null = null;

  try {
    data = await apiFetch<OfferingsResponse>(`/api/v1/marketplace/providers/${provider}/offerings`);
  } catch (caught) {
    error = caught instanceof ApiError ? (caught.status === 404 ? '404' : `API ${caught.status}`) : 'Network error';
  }

  const serviceName = (serviceId: string): string => {
    const service = data?.services.find((candidate) => candidate.id === serviceId);

    return service === undefined ? serviceId : active === 'ar' ? service.name_ar : service.name_en;
  };

  return (
    <main className="stack">
      <header className="topbar">
        <Link href={`/${active}/providers`} className="pill">
          ←
        </Link>
        <LocaleSwitch locale={active} />
      </header>
      <h1 className="title">{t.services}</h1>

      {error !== null ? (
        <p className="card muted" role="alert">
          {error}
        </p>
      ) : data === null || data.offerings.length === 0 ? (
        <p className="card muted">—</p>
      ) : (
        <ul className="stack" style={{ listStyle: 'none', padding: 0 }}>
          {data.offerings.map((offering) => (
            <li key={offering.id}>
              <Link
                className="card stack"
                href={`/${active}/offerings/${offering.id}`}
                style={{ display: 'block', textDecoration: 'none' }}
              >
                <strong>{serviceName(offering.service_id)}</strong>
                <p className="muted">
                  {offering.duration_minutes} · {(offering.price_minor / 100).toFixed(2)} {offering.currency}
                </p>
                <span className="pill">{offering.booking_mode}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </main>
  );
}
