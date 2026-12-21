import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import type { Membership, Visit, VisitPage } from '@/lib/types';
import { clock, count, dateLong } from '@/lib/format';

const stateKey = (status: string): string => {
  switch (status) {
    // A booking that has not been acted on yet is a person expected today, whether the
    // booking is fresh or was moved: the desk reads one word for it.
    case 'confirmed':
    case 'rescheduled':
      return 'visits.state.awaitingArrival';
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


const isDay = (value: string | undefined): value is string =>
  value !== undefined && /^\d{4}-\d{2}-\d{2}$/.test(value);

const today = (): string => {
  const now = new Date();
  const pad = (value: number) => String(value).padStart(2, '0');

  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};

/** The day, and the two beside it: a desk looks back at yesterday and forward to tomorrow. */
const shift = (day: string, by: number): string => {
  const date = new Date(`${day}T12:00:00`);
  date.setDate(date.getDate() + by);
  const pad = (value: number) => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

/** The desk's own actions, from the server's answer and never from a role name. */
const NO_ACTIONS = { check_in: false, start: false, complete: false, no_show: false, collect: false, receipt: false };

const Actions = ({ visit, t }: { visit: Visit; t: Translate }) => {
  const buttons: Array<{ key: string; label: string; primary: boolean }> = [];
  // An older API does not send the block; no block means no action, never a crash.
  const can = visit.can ?? NO_ACTIONS;

  if (can.check_in) buttons.push({ key: 'check_in', label: t('visits.action.checkIn'), primary: true });
  if (can.start) buttons.push({ key: 'start', label: t('visits.action.start'), primary: true });
  if (can.complete) buttons.push({ key: 'complete', label: t('visits.action.complete'), primary: true });
  if (can.no_show) buttons.push({ key: 'no_show', label: t('visits.action.noShow'), primary: false });
  if (can.collect) buttons.push({ key: 'collect', label: t('visits.action.collect'), primary: false });
  if (can.receipt) buttons.push({ key: 'receipt', label: t('visits.action.receipt'), primary: false });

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

export default async function VisitsPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;
  const asked = typeof query.date === 'string' ? query.date : undefined;
  const day = isDay(asked) ? asked : today();

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let provider: Membership | undefined;
  let page: VisitPage;

  try {
    const memberships = await api<{ data: Membership[] }>('/me/memberships');
    provider = memberships.data.find((membership) => capabilitiesOf(membership).includes('operations'));

    if (provider === undefined) {
      return (
        <div className="page">
          <ErrorPanel locale={locale} forbidden />
        </div>
      );
    }

    page = await api<VisitPage>(
      `/providers/${provider.provider_id}/appointments?from=${day}&to=${day}&per_page=100`,
    );
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const visits = page.data;
  const total = page.meta.total;
  const awaiting = visits.filter((visit) => visit.status === 'confirmed' || visit.status === 'rescheduled').length;
  const waiting = visits.filter((visit) => visit.status === 'checked_in').length;
  const inProgress = visits.filter((visit) => visit.status === 'in_progress').length;
  const noShow = visits.filter((visit) => visit.status === 'no_show').length;

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('visits.title')}</h1>
          <p>
            {dateLong(day, locale)}{' '}
            · {provider?.provider_name ?? ''}
          </p>
        </div>
        <div className="r">
          <Link className="btn p new-booking" href={`/${locale}/visits/new`}>
            {t('visits.action.newBooking')}
          </Link>
          <div className="days">
            <Link className="day" href={`/${locale}/visits?date=${shift(day, -1)}`}>
              {t('visits.day.previous')}
            </Link>
            <Link className={day === today() ? 'day on' : 'day'} href={`/${locale}/visits`}>
              {t('visits.day.today')}
            </Link>
            <Link className="day" href={`/${locale}/visits?date=${shift(day, 1)}`}>
              {t('visits.day.next')}
            </Link>
          </div>
          <div className="search">{t('visits.search')}</div>
        </div>
      </div>

      <div className="kpis five">
        <div className="kpi">
          <span>{t('visits.figures.today')}</span>
          <b className="num">{count(total)}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.awaitingArrival')}</span>
          <b className="num">{count(awaiting)}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.waiting')}</span>
          <b className="num">{count(waiting)}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.inProgress')}</span>
          <b className="num">{count(inProgress)}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.figures.noShow')}</span>
          <b className="num">{count(noShow)}</b>
        </div>
      </div>

      <div className="fbar">
        <div className="seg">
          <span className="on">
            {t('visits.filter.all')} <span className="num">{count(total)}</span>
          </span>
          <span>
            {t('visits.state.awaitingArrival')} <span className="num">{count(awaiting)}</span>
          </span>
          <span>
            {t('visits.state.waiting')} <span className="num">{count(waiting)}</span>
          </span>
          <span>
            {t('visits.state.noShow')} <span className="num">{count(noShow)}</span>
          </span>
        </div>
        <span className="grow" />
        <span className="pill">{t('visits.filter.doctor')}</span>
        <span className="pill">{t('visits.filter.branch')}</span>
      </div>

      <div className="card">
        <div className="hd hd-6">
          <span>{t('visits.columns.time')}</span>
          <span>{t('visits.columns.patient')}</span>
          <span>{t('visits.columns.doctor')}</span>
          <span>{t('visits.columns.service')}</span>
          <span>{t('visits.columns.state')}</span>
          <span>{t('visits.columns.actions')}</span>
        </div>

        {visits.map((visit) => (
          <div className="rw rw-6" key={visit.id}>
            <span className="tm num">{clock(visit.starts_at)}</span>
            <div className="pt">
              <span className="av">{(visit.patient_name ?? '؟').slice(0, 1)}</span>
              <div>
                <Link className="rowlink" href={`/${locale}/visits/${visit.id}`}>
                  {visit.patient_name ?? '—'}
                </Link>
                <span className="ltr">
                  {visit.booking_reference ?? ''} {visit.patient_phone ?? ''}
                </span>
              </div>
            </div>
            <span className="dr">{visit.doctor_name ?? '—'}</span>
            <span className="svc">{visit.service_name ?? '—'}</span>
            <span className={stateClass(visit.status)}>
              <i />
              {t(stateKey(visit.status))}
            </span>
            <Actions visit={visit} t={t} />
          </div>
        ))}

        <div className="ft">
          <span>{t('visits.footer.showing', { shown: visits.length, total })}</span>
        </div>
      </div>
    </div>
  );
}
