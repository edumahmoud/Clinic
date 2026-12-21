import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiForm } from '@/components/api-form';
import { ErrorPanel } from '@/components/error-panel';
import { VisitActions } from '@/components/visit-actions';
import { api, ApiError } from '@/lib/api';
import { membershipFor } from '@/lib/access';
import { isLocale, translator, type Locale } from '@/lib/i18n';
import type { Visit } from '@/lib/types';

type MedicalNote = { data?: globalThis.Record<string, unknown> | null };
type Order = { id: string; type?: string; title?: string; notes?: string | null; status?: string | null };

const money = (minor: number, currency: string, locale: Locale): string =>
  (minor / 100).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
  ' ' +
  currency;

const clock = (iso: string, locale: Locale): string =>
  new Date(iso.replace(' ', 'T')).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });

export default async function VisitPage({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale, id } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let provider: string | null = null;
  let visit: Visit | null = null;
  let record: MedicalNote['data'] = null;
  let orders: Order[] = [];
  let forbidden = false;

  try {
    const membership = await membershipFor('operations');
    provider = membership?.provider_id ?? null;

    if (provider !== null) {
      const answer = await api<{ data: Visit }>(`/providers/${provider}/appointments/${id}`);
      visit = answer.data;

      try {
        const medical = await api<MedicalNote>(`/providers/${provider}/appointments/${id}/medical-record`);
        record = medical.data ?? null;
      } catch {
        record = null;
      }

      try {
        orders = (await api<{ data: Order[] }>(`/providers/${provider}/appointments/${id}/orders`)).data;
      } catch {
        orders = [];
      }
    }
  } catch (error) {
    forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);
    visit = null;
  }

  if (provider === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden />
      </div>
    );
  }

  if (visit === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const due = typeof visit.amount_due_minor === 'number' ? visit.amount_due_minor : null;
  const currency = visit.currency ?? 'EGP';

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{visit.patient_name ?? t('visit.title')}</h1>
          <p>
            {clock(visit.starts_at, locale)} · {visit.doctor_name ?? ''} · {visit.branch_name ?? ''}
          </p>
        </div>
        <div className="r">
          <Link className="btn" href={`/${locale}/visits`}>
            {t('visit.back')}
          </Link>
        </div>
      </div>

      <div className="kpis">
        <div className="kpi">
          <span>{t('visits.columns.service')}</span>
          <b>{visit.service_name ?? '—'}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.money.price')}</span>
          <b className="num">{money(visit.price_minor, currency, locale)}</b>
        </div>
        <div className="kpi">
          <span>{t('visits.money.dueLabel')}</span>
          <b className={due === null ? 'unreported' : 'num'}>
            {due === null ? t('visits.money.notReported') : money(due, currency, locale)}
          </b>
        </div>
        <div className="kpi">
          <span>{t('visit.reference')}</span>
          <b className="ltr num">{visit.booking_reference ?? '—'}</b>
        </div>
      </div>

      <VisitActions
        locale={locale}
        provider={provider}
        appointment={visit.id}
        can={visit.can ?? { check_in: false, start: false, complete: false, no_show: false, collect: false, receipt: false }}
      />

      <div className="panel">
        <b>{t('visit.record')}</b>
        {record === null ? (
          <p className="sub">{t('visit.noRecord')}</p>
        ) : (
          <div className="chips">
            {Object.entries(record).map(([key, value]) => (
              <span key={key} className="chip">
                {key}: {String(value ?? '—')}
              </span>
            ))}
          </div>
        )}
      </div>

      <div className="card">
        <div className="hd hd-2">
          <span>{t('visit.order.title')}</span>
          <span>{t('visit.order.type')}</span>
        </div>
        {orders.length === 0 && <div className="empty">{t('visit.order.empty')}</div>}
        {orders.map((order) => (
          <div className="rw rw-2" key={order.id}>
            <div>
              <b>{order.title ?? '—'}</b>
              {order.notes !== null && order.notes !== undefined && <span className="sub">{order.notes}</span>}
            </div>
            <span>{order.type ?? '—'}</span>
          </div>
        ))}
      </div>

      <div className="panel">
        <b>{t('visit.order.add')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}/appointments/${visit.id}/orders`}
          fields={[
            {
              name: 'type',
              label: t('visit.order.type'),
              type: 'select',
              required: true,
              options: [
                { value: 'lab', label: t('visit.order.lab') },
                { value: 'imaging', label: t('visit.order.imaging') },
                { value: 'procedure', label: t('visit.order.procedure') },
              ],
            },
            { name: 'title', label: t('visit.order.name'), required: true },
            { name: 'notes', label: t('visit.order.notes'), type: 'textarea' },
          ]}
          submitLabel={t('visit.order.add')}
          successLabel={t('centre.saved')}
        />
      </div>
    </div>
  );
}
