import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { count, money } from '@/lib/format';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import { orRaw } from '@/lib/labels';
import type { MarketBranch, MarketOfferings, MarketProvider, MarketProviderPage, Specialty } from '@/lib/types';

const hours = (branch: MarketBranch): string | null => {
  if (branch.opening_hours === null) return null;

  const entries = Object.entries(branch.opening_hours);

  return entries.length === 0 ? null : entries.map(([day, window]) => `${day} ${window}`).join(' · ');
};

const Section = ({ title, children }: { title: string; children: React.ReactNode }) => (
  <div className="panel">
    <b>{title}</b>
    {children}
  </div>
);

/**
 * One clinic, for the person about to book: what it treats, who treats it, where, and
 * which combinations of the three can actually be booked.
 */
export default async function MarketProviderPage({
  params,
}: {
  params: Promise<{ locale: string; provider: string }>;
}) {
  const { locale, provider } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let clinic: MarketProvider | null = null;
  let offerings: MarketOfferings | null = null;
  let specialties: Specialty[] = [];
  let branches: MarketBranch[] = [];
  let forbidden = false;

  try {
    const [list, catalogue, specialities, places] = await Promise.all([
      api<MarketProviderPage>('/marketplace/providers?per_page=50'),
      api<MarketOfferings>(`/marketplace/providers/${provider}/offerings`),
      api<{ data: Specialty[] }>(`/marketplace/providers/${provider}/specialties`),
      api<{ data: MarketBranch[] }>(`/marketplace/providers/${provider}/branches`),
    ]);

    clinic = list.data.find((row) => row.id === provider) ?? null;
    offerings = catalogue;
    specialties = specialities.data;
    branches = places.data;
  } catch (error) {
    forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);
  }

  if (offerings === null || clinic === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const serviceNames = new Map(offerings.services.map((service) => [service.id, service.name_ar]));

  return (
    <div className="page">
      <div className="head">
        <div>
          <Link className="crumb" href={`/${locale}/marketplace`}>
            {t('market.back')}
          </Link>
          <h1>{clinic.display_name}</h1>
          <p>
            {orRaw(t, `platform.type.${clinic.provider_type}`, clinic.provider_type)}
            {' · '}
            {t('market.branches', { count: count(branches.length) })}
          </p>
        </div>
      </div>

      {specialties.length > 0 && (
        <Section title={t('market.specialties')}>
          <div className="tags">
            {specialties.map((specialty) => (
              <span className="tag" key={specialty.id}>
                {specialty.name}
                <b>{t('market.doctors', { count: count(specialty.doctors_count) })}</b>
              </span>
            ))}
          </div>
        </Section>
      )}

      <Section title={t('market.offerings')}>
        {offerings.offerings.length === 0 && <p className="none">{t('market.noOfferings')}</p>}

        {offerings.offerings.map((offering) => (
          <div className="rw rw-4 offer" key={offering.id}>
            <div>
              <b>{offering.service_name ?? serviceNames.get(offering.service_id) ?? '—'}</b>
              <span className="sub">{offering.doctor_name ?? t('market.noDoctor')}</span>
            </div>
            <div>
              <span>{offering.branch_name ?? t('market.noBranch')}</span>
              <span className="sub">{t('market.offering.duration', { count: count(offering.duration_minutes) })}</span>
            </div>
            <span className="num">{money(offering.price_minor, offering.currency)}</span>
            <div className="act">
              <Link
                className="btn p"
                href={`/${locale}/marketplace/${provider}/availability/${offering.id}`}
              >
                {t('market.offering.book')}
              </Link>
            </div>
          </div>
        ))}
      </Section>

      <Section title={t('market.branchesTitle')}>
        {branches.map((branch) => (
          <div className="rw rw-3 place" key={branch.id ?? branch.name ?? 'branch'}>
            <div>
              <b>{branch.name ?? '—'}</b>
              <span className="sub">{branch.address ?? branch.address_line ?? t('market.noAddress')}</span>
            </div>
            <span className="ltr">{branch.phone ?? t('market.noPhone')}</span>
            <span className="sub ltr">{hours(branch) ?? t('market.noHours')}</span>
          </div>
        ))}
      </Section>
    </div>
  );
}
