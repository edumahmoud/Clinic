import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { dictionary, formatMoney, isLocale, type Locale } from '@/lib/i18n';
import type { Offering, Service } from '@/lib/types';

type OfferingsResponse = { provider_id: string; services: Service[]; offerings: Offering[] };

function initials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0))
    .join('');
}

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
    error = caught instanceof ApiError ? (t.loadError ?? 'error') : (t.loadError ?? 'error');
  }

  const serviceName = (serviceId: string): string => {
    const service = data?.services.find((candidate) => candidate.id === serviceId);

    if (service === undefined) {
      return serviceId;
    }

    return active === 'ar' ? service.name_ar : service.name_en;
  };

  return (
    <>
      <aside className="sidebar">
        <h1 className="page-title">{t.services}</h1>
        <div className="card stack">
          <strong>{data?.offerings.length ?? 0}</strong>
          <span className="muted">{t.services}</span>
        </div>
      </aside>

      <section className="main">
        {error !== null ? (
          <p className="card error" role="alert">
            {error}
          </p>
        ) : data === null || data.offerings.length === 0 ? (
          <p className="card muted">{t.noServices}</p>
        ) : (
          <ul className="grid">
            {data.offerings.map((offering) => (
              <li key={offering.id}>
                <Link className="card tile stack" href={`/${active}/offerings/${offering.id}`}>
                  <span className="row">
                    <span className="avatar" aria-hidden="true">
                      {initials(offering.doctor_name ?? '—')}
                    </span>
                    <span className="stack" style={{ marginBlockStart: 0 }}>
                      <strong className="block">
                        <bdi>{offering.doctor_name ?? t.doctor}</bdi>
                      </strong>
                      <span className="muted block" dir="auto">
                        <bdi>{offering.branch_name ?? ''}</bdi>
                      </span>
                    </span>
                  </span>
                  <strong>{serviceName(offering.service_id)}</strong>
                  <span className="row-between">
                    <span className="muted">
                      {offering.duration_minutes} {t.minutes}
                    </span>
                    <span className="pill">{formatMoney(offering.price_minor, offering.currency, active)}</span>
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
