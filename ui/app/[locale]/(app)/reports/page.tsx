import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { membershipFor } from '@/lib/access';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import { count } from '@/lib/format';
import { brandName, brandingFor } from '@/lib/branding';

type AppointmentsReport = {
  totals: { appointments: number; by_status: Record<string, number>; by_payment_state: Record<string, number> };
  by_day: Record<string, number>;
  by_doctor: Record<string, number>;
};

type RevenueReport = {
  totals: Array<Record<string, unknown>>;
  rows: Array<Record<string, unknown>>;
  basis?: string;
};

type RatesReport = {
  counts: { total: number; completed: number; no_show: number; cancelled: number; other: number };
  no_show_rate: number | null;
  cancellation_rate: number | null;
  definitions?: Record<string, string>;
};

const KINDS = ['appointments', 'revenue', 'rates'] as const;
type Kind = (typeof KINDS)[number];

const today = (): string => new Date().toISOString().slice(0, 10);
const firstOfMonth = (): string => `${today().slice(0, 8)}01`;
const day = (value: string | string[] | undefined, fallback: string): string =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;

const Tabs = ({ locale, kind, from, to, t }: { locale: Locale; kind: Kind; from: string; to: string; t: Translate }) => (
  <div className="tabs">
    {KINDS.map((entry) => (
      <Link
        key={entry}
        className={entry === kind ? 'tab on' : 'tab'}
        href={`/${locale}/reports?report=${entry}&from=${from}&to=${to}`}
      >
        {t(`reports.tab.${entry}`)}
      </Link>
    ))}
  </div>
);

export default async function ReportsPage({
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
  const kind: Kind = KINDS.includes(query.report as Kind) ? (query.report as Kind) : 'appointments';
  const from = day(query.from, firstOfMonth());
  const to = day(query.to, today());

  let provider: string | null = null;
  let failure: 'error' | 'forbidden' = 'error';
  let body: React.ReactNode = null;

  try {
    const membership = await membershipFor('reports');
    provider = membership?.provider_id ?? null;

    if (provider !== null) {
      const base = `/providers/${provider}/reports`;

      if (kind === 'appointments') {
        const report = await api<AppointmentsReport>(`${base}/appointments?from=${from}&to=${to}`);
        const days = Object.entries(report.by_day ?? {});

        body = (
          <>
            <div className="kpis">
              <div className="kpi">
                <span>{t('reports.figures.appointments')}</span>
                <b className="num">{count(report.totals.appointments)}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.confirmed')}</span>
                <b className="num">{count(report.totals.by_status.confirmed ?? 0)}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.rescheduled')}</span>
                <b className="num">{count(report.totals.by_status.rescheduled ?? 0)}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.unpaid')}</span>
                <b className="num">{count(report.totals.by_payment_state.unpaid ?? 0)}</b>
              </div>
            </div>

            <div className="card">
              <div className="hd hd-2">
                <span>{t('reports.columns.day')}</span>
                <span>{t('reports.columns.count')}</span>
              </div>
              {days.length === 0 && <div className="empty">{t('reports.empty')}</div>}
              {days.map(([date, count_of]) => (
                <div className="rw rw-2" key={date}>
                  <b className="ltr">{date}</b>
                  <span className="num">{count_of}</span>
                </div>
              ))}
            </div>
          </>
        );
      } else if (kind === 'revenue') {
        const report = await api<RevenueReport>(`${base}/revenue?from=${from}&to=${to}`);

        body = (
          <>
            <div className="card">
              <div className="hd hd-2">
                <span>{t('reports.columns.row')}</span>
                <span>{t('reports.columns.count')}</span>
              </div>
              {report.rows.length === 0 && <div className="empty">{t('reports.emptyRevenue')}</div>}
              {report.rows.map((row, index) => (
                <div className="rw rw-2" key={index}>
                  <b className="ltr">{String(row.currency ?? row.method ?? index)}</b>
                  <span className="num">{String(row.amount_minor ?? row.total_minor ?? '—')}</span>
                </div>
              ))}
              {report.basis !== undefined && <div className="ft">{report.basis}</div>}
            </div>
          </>
        );
      } else {
        const report = await api<RatesReport>(`${base}/rates?from=${from}&to=${to}`);

        body = (
          <>
            <div className="kpis">
              <div className="kpi">
                <span>{t('reports.figures.total')}</span>
                <b className="num">{count(report.counts.total)}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.completed')}</span>
                <b className="num">{count(report.counts.completed)}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.noShowRate')}</span>
                <b className="num">{report.no_show_rate === null ? '—' : `${Math.round(report.no_show_rate * 100)}%`}</b>
              </div>
              <div className="kpi">
                <span>{t('reports.figures.cancellationRate')}</span>
                <b className="num">
                  {report.cancellation_rate === null ? '—' : `${Math.round(report.cancellation_rate * 100)}%`}
                </b>
              </div>
            </div>
            {report.definitions !== undefined && (
              <div className="panel">
                <b>{t('reports.definitions')}</b>
                <ul className="defs">
                  {Object.entries(report.definitions).map(([key, value]) => (
                    <li key={key}>
                      <span className="ltr">{key}</span> — {value}
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </>
        );
      }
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

  if (body === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={failure === 'forbidden'} />
      </div>
    );
  }

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('reports.title')}</h1>
          {/* Whose numbers these are: the centre's own name, on its own report. */}
          <p>{brandName(await brandingFor(), locale) ?? t('reports.intro')}</p>
        </div>
        <div className="r">
          <form className="range" method="get">
            <input type="hidden" name="report" value={kind} />
            <input type="date" name="from" dir="ltr" defaultValue={from} />
            <input type="date" name="to" dir="ltr" defaultValue={to} />
            <button className="btn p" type="submit">
              {t('reports.show')}
            </button>
          </form>
        </div>
      </div>
      <Tabs locale={locale} kind={kind} from={from} to={to} t={t} />
      {body}
    </div>
  );
}
