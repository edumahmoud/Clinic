import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { ObligationPanel } from '@/components/obligation-panel';
import { api, ApiError } from '@/lib/api';
import { membershipFor } from '@/lib/access';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import type { Visit, VisitPage } from '@/lib/types';

const money = (minor: number, currency: string, locale: Locale): string =>
  (minor / 100).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
  ' ' +
  currency;

const today = (): string => new Date().toISOString().slice(0, 10);

const day = (value: string | string[] | undefined, fallback: string): string =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;

const Table = ({ visits, locale, t, currency }: { visits: Visit[]; locale: Locale; t: Translate; currency: string }) => (
  <div className="card">
    <div className="hd hd-4">
      <span>{t('finance.columns.patient')}</span>
      <span>{t('finance.columns.service')}</span>
      <span>{t('finance.columns.price')}</span>
      <span>{t('finance.columns.state')}</span>
    </div>
    {visits.length === 0 && <div className="empty">{t('finance.empty')}</div>}
    {visits.map((visit) => (
      <div className="rw rw-4" key={visit.id}>
        <div>
          <b>{visit.patient_name ?? '—'}</b>
          <span className="sub ltr">{visit.booking_reference ?? ''}</span>
        </div>
        <span>{visit.service_name ?? '—'}</span>
        <span className="num">{money(visit.price_minor, currency, locale)}</span>
        <span>{visit.payment_state === null || visit.payment_state === undefined ? t('finance.state.unbilled') : t(`finance.state.${visit.payment_state}`)}</span>
      </div>
    ))}
  </div>
);

export default async function FinancePage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);
  const from = day(query.from, today());
  const to = day(query.to, from);
  const visitId = typeof query.visit === 'string' ? query.visit : undefined;

  let provider: string | null = null;
  let page: VisitPage | null = null;
  let failure: 'error' | 'forbidden' = 'error';

  try {
    const membership = await membershipFor('finance');
    provider = membership?.provider_id ?? null;

    if (provider !== null) {
      page = await api<VisitPage>(`/providers/${provider}/appointments?from=${from}&to=${to}&per_page=100`);
    }
  } catch (error) {
    failure = error instanceof ApiError && (error.status === 401 || error.status === 403) ? 'forbidden' : 'error';
  }

  if (provider === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden />
      </div>
    );
  }

  if (page === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={failure === 'forbidden'} />
      </div>
    );
  }

  const visits = page.data;
  const currency = visits[0]?.currency ?? 'EGP';
  const priced = visits.reduce((sum, visit) => sum + visit.price_minor, 0);
  const unbilled = visits.filter((visit) => visit.payment_state === null || visit.payment_state === undefined).length;

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('finance.title')}</h1>
          <p>{t('finance.intro')}</p>
        </div>
        <div className="r">
          <form className="range" method="get">
            <input type="date" name="from" dir="ltr" defaultValue={from} />
            <input type="date" name="to" dir="ltr" defaultValue={to} />
            <button className="btn p" type="submit">
              {t('finance.show')}
            </button>
          </form>
        </div>
      </div>

      <div className="kpis">
        <div className="kpi">
          <span>{t('finance.figures.visits')}</span>
          <b className="num">{page.meta.total}</b>
        </div>
        <div className="kpi">
          <span>{t('finance.figures.priced')}</span>
          <b className="num">{money(priced, currency, locale)}</b>
        </div>
        <div className="kpi">
          <span>{t('finance.figures.unbilled')}</span>
          <b className="num">{unbilled}</b>
        </div>
      </div>

      <Table visits={visits} locale={locale} t={t} currency={currency} />

      <div className="card">
        <div className="ft">
          <span>{t('finance.pickVisit')}</span>
        </div>
        {visits.map((visit) => (
          <div className={visit.id === visitId ? 'rw rw-2 on' : 'rw rw-2'} key={`p-${visit.id}`}>
            <Link href={`/${locale}/finance?from=${from}&to=${to}&visit=${visit.id}`}>
              <b>{visit.patient_name ?? '—'}</b>
              <span className="sub ltr">{visit.booking_reference ?? ''}</span>
            </Link>
            <span className="num">{money(visit.price_minor, currency, locale)}</span>
          </div>
        ))}
      </div>

      {visitId !== undefined && <ObligationPanel locale={locale} provider={provider} appointment={visitId} />}
    </div>
  );
}
