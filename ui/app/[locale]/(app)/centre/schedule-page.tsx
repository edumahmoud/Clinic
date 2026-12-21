import Link from 'next/link';
import { ApiForm } from '@/components/api-form';
import { ScheduleEditor } from '@/components/schedule-editor';
import { api } from '@/lib/api';
import { translator, type Locale } from '@/lib/i18n';
import type { Offering, OfferingCatalogue } from '@/lib/types';

type Leave = { id: string; starts_at: string; ends_at: string; reason?: string | null };

const when = (stamp: string, locale: Locale): string =>
  new Date(stamp.replace(' ', 'T')).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });

/**
 * One offering's week, and the days it is closed.
 *
 * Publishing a week and taking a leave are the two decisions that make the slots a
 * patient sees, so they sit on one screen with the offering they belong to named at the
 * top - never a schedule without the thing it schedules.
 */
export async function Schedule({
  provider,
  locale,
  offering,
}: {
  provider: string;
  locale: Locale;
  offering: string | undefined;
}) {
  const t = translator(locale);
  const catalogue = await api<OfferingCatalogue>(`/marketplace/providers/${provider}/offerings`);
  const chosen = catalogue.offerings.find((row: Offering) => row.id === offering);

  const leaves =
    chosen === undefined ? [] : (await api<{ data: Leave[] }>(`/providers/${provider}/offerings/${chosen.id}/leaves`)).data;

  return (
    <>
      <div className="card">
        <div className="hd hd-3">
          <span>{t('centre.form.doctor')}</span>
          <span>{t('centre.form.serviceName')}</span>
          <span>{t('schedule.open')}</span>
        </div>
        {catalogue.offerings.length === 0 && <div className="empty">{t('centre.empty')}</div>}
        {catalogue.offerings.map((row) => (
          <div className={row.id === offering ? 'rw rw-3 on' : 'rw rw-3'} key={row.id}>
            <Link href={`/${locale}/centre/schedule?offering=${row.id}`}>
              <b>{row.doctor_name ?? '—'}</b>
              <span className="sub">{row.branch_name ?? ''}</span>
            </Link>
            <span>{row.service_name ?? row.doctor_specialty ?? '—'}</span>
            <span className="num">{row.duration_minutes}′</span>
          </div>
        ))}
      </div>

      {chosen === undefined ? (
        <div className="panel">
          <p className="sub">{t('schedule.pick')}</p>
        </div>
      ) : (
        <>
          <ScheduleEditor locale={locale} provider={provider} offering={chosen.id} />

          <div className="card">
            <div className="hd hd-3">
              <span>{t('schedule.leaves')}</span>
              <span>{t('schedule.from')}</span>
              <span>{t('schedule.to')}</span>
            </div>
            {leaves.length === 0 && <div className="empty">{t('schedule.noLeaves')}</div>}
            {leaves.map((leave) => (
              <div className="rw rw-3" key={leave.id}>
                <b>{leave.reason ?? t('schedule.leave')}</b>
                <span className="ltr">{when(leave.starts_at, locale)}</span>
                <span className="ltr">{when(leave.ends_at, locale)}</span>
              </div>
            ))}
          </div>

          <div className="panel">
            <b>{t('schedule.addLeave')}</b>
            <ApiForm
              locale={locale}
              endpoint={`/api/proxy/providers/${provider}/offerings/${chosen.id}/leaves`}
              fields={[
                { name: 'starts_at', label: t('schedule.from'), dir: 'ltr', required: true },
                { name: 'ends_at', label: t('schedule.to'), dir: 'ltr', required: true },
                { name: 'reason', label: t('schedule.reason') },
              ]}
              submitLabel={t('schedule.addLeave')}
              successLabel={t('centre.saved')}
            />
          </div>
        </>
      )}
    </>
  );
}
