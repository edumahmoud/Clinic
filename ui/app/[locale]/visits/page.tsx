import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import type { Membership, Visit, VisitPage } from '@/lib/types';

const money = (minor: number, currency: string, locale: Locale): string =>
  (minor / 100).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }) +
  ' ' +
  currency;

const stateKey = (status: string): string => {
  switch (status) {
    case 'confirmed':
      return 'visits.state.confirmed';
    case 'checked_in':
      return 'visits.state.waiting';
    case 'in_progress':
      return 'visits.state.inProgress';
    case 'no_show':
      return 'visits.state.noShow';
    case 'completed':
      return 'visits.state.completed';
    default:
      return 'visits.state.awaitingArrival';
  }
};

const stateClass = (status: string): string => {
  switch (status) {
    case 'checked_in':
      return 'st ok';
    case 'in_progress':
      return 'st run';
    case 'no_show':
      return 'st no';
    default:
      return 'st info';
  }
};

const clock = (iso: string, locale: Locale): string =>
  new Date(iso).toLocaleTimeString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });

const dayBounds = (): { from: string; to: string } => {
  const now = new Date();
  const pad = (value: number) => String(value).padStart(2, '0');
  const day = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

  return { from: day, to: day };
};

/** The desk's own actions, from the server's answer and never from a role name. */
const Actions = ({ visit, t }: { visit: Visit; t: Translate }) => {
  const buttons: Array<{ key: string; label: string; primary: boolean }> = [];

  if (visit.can.check_in) buttons.push({ key: 'check_in', label: t('visits.action.checkIn'), primary: true });
  if (visit.can.start) buttons.push({ key: 'start', label: t('visits.action.start'), primary: true });
  if (visit.can.complete) buttons.push({ key: 'complete', label: t('visits.action.complete'), primary: true });
  if (visit.can.no_show) buttons.push({ key: 'no_show', label: t('visits.action.noShow'), primary: false });
  if (visit.can.collect) buttons.push({ key: 'collect', label: t('visits.action.collect'), primary: false });
  if (visit.can.receipt) buttons.push({ key: 'receipt', label: t('visits.action.receipt'), primary: false });

  if (buttons.length === 0) return <span className="none">{t('visits.action.none')}</span>;

  return (
    <div className="act">
      {buttons.slice(0, 2).map((button) => (
        <button key={button.key} className={button.primary ? 'btn p' : 'btn'} type="button">
          {button.label}
        </button>
      ))}
    </div>
  );
};

export default async function VisitsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let provider: Membership | undefined;
  let page: VisitPage;

  try {
    const memberships = await api<{ data: Membership[] }>('/me/memberships');
    provider = memberships.data.find((membership) => membership.capabilities.includes('operations'));

    if (provider === undefined) {
      return (
        <div className="page">
          <ErrorPanel t={t} forbidden />
        </div>
      );
    }

    const { from, to } = dayBounds();
    page = await api<VisitPage>(
      `/providers/${provider.provider_id}/appointments?from=${from}&to=${to}&per_page=100`,
    );
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel t={t} forbidden={forbidden} />
      </div>
    );
  }

  const visits = page.data;
  const currency = visits[0]?.currency ?? 'EGP';
  const total = page.meta.total;
  const awaiting = visits.filter((visit) => visit.status === 'confirmed').length;
  const waiting = visits.filter((visit) => visit.status === 'checked_in').length;
  const inProgress = visits.filter((visit) => visit.status === 'in_progress').length;
  const noShow = visits.filter((visit) => visit.status === 'no_show').length;

  // The money reconciles on its face: what the ledger holds, what is still owed, and
  // the two added up - read from the same rows the table draws.
  const remaining = visits.reduce((sum, visit) => sum + visit.amount_due_minor, 0);
  const collected = visits.reduce((sum, visit) => sum + (visit.price_minor - visit.amount_due_minor), 0);

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('visits.title')}</h1>
          <p>
            {new Date().toLocaleDateString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
            })}{' '}
            · {provider?.provider_name ?? ''}
          </p>
        </div>
        <div className="r">
          <div className="search">{t('visits.search')}</div>
        </div>
      </div>

      <div className="kpis">
        <div className="kpi">
          <span>{t('visits.figures.today')}</span>
          <b className="num">{total}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.awaitingArrival')}</span>
          <b className="num">{awaiting}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.waiting')}</span>
          <b className="num">{waiting + inProgress}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.noShow')}</span>
          <b className="num">{noShow}</b>
        </div>
      </div>

      <div className="fbar">
        <div className="seg">
          <span className="on">
            {t('visits.filter.all')} <span className="num">{total}</span>
          </span>
          <span>
            {t('visits.state.awaitingArrival')} <span className="num">{awaiting}</span>
          </span>
          <span>
            {t('visits.state.waiting')} <span className="num">{waiting}</span>
          </span>
          <span>
            {t('visits.state.noShow')} <span className="num">{noShow}</span>
          </span>
        </div>
        <span className="grow" />
        <span className="pill">{t('visits.filter.doctor')}</span>
        <span className="pill">{t('visits.filter.branch')}</span>
      </div>

      <div className="card">
        <div className="hd">
          <span>{t('visits.columns.time')}</span>
          <span>{t('visits.columns.patient')}</span>
          <span>{t('visits.columns.service')}</span>
          <span>{t('visits.columns.doctor')}</span>
          <span>{t('visits.columns.state')}</span>
          <span>{t('visits.columns.money')}</span>
          <span>{t('visits.columns.actions')}</span>
        </div>

        {visits.map((visit) => (
          <div className="rw" key={visit.id}>
            <span className="tm num">{clock(visit.starts_at, locale)}</span>
            <div className="pt">
              <span className="av">{(visit.patient_name ?? '؟').slice(0, 1)}</span>
              <div>
                <b>{visit.patient_name ?? '—'}</b>
                <span className="ltr">
                  {visit.booking_reference ?? ''} {visit.patient_phone ?? ''}
                </span>
              </div>
            </div>
            <span className="svc">{visit.service_name ?? '—'}</span>
            <span className="dr">{visit.doctor_name ?? '—'}</span>
            <span className={stateClass(visit.status)}>
              <i />
              {t(stateKey(visit.status))}
            </span>
            <div className="mn">
              <b className="num">{money(visit.amount_due_minor > 0 ? visit.amount_due_minor : visit.price_minor, currency, locale)}</b>
              <span>
                {visit.amount_due_minor > 0 ? t('visits.money.due') : t('visits.money.paid')}
              </span>
            </div>
            <Actions visit={visit} t={t} />
          </div>
        ))}

        <div className="ft">
          <span>{t('visits.footer.showing', { shown: visits.length, total })}</span>
          <div className="sums">
            <span>
              {t('visits.footer.collected')} <b className="num">{money(collected, currency, locale)}</b>
            </span>
            <span className="sep" />
            <span>
              {t('visits.footer.remaining')} <b className="num">{money(remaining, currency, locale)}</b>
            </span>
            <span className="sep" />
            <span>
              {t('visits.footer.total')} <b className="num">{money(collected + remaining, currency, locale)}</b>
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}
