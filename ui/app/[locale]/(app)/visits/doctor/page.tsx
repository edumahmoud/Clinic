import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { groupDays, SlotPicker } from '@/components/slot-picker';
import { api, ApiError } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import { dateLong, nounCount } from '@/lib/format';
import { isLocale, translator } from '@/lib/i18n';
import type { Membership, Offering, OfferingCatalogue, Slot } from '@/lib/types';

type Times = {
  offering_id: string;
  timezone: string;
  from: string;
  to: string;
  slots: Slot[];
  unavailable_slots: Slot[];
};

const today = (): string => new Date().toISOString().slice(0, 10);

const day = (value: string | string[] | undefined, fallback: string): string =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;

/**
 * A doctor's day, as the desk reads it.
 *
 * The same ten days and the same grid the call centre books from - one component, so the
 * two places can never disagree about what is free. The desk looks and does not take:
 * booking is the call centre's, and a time that is gone is drawn as taken, not hidden.
 */
export default async function DoctorSchedulePage({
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

  const offeringId = typeof query.offering === 'string' ? query.offering : null;
  const chosenDay = day(query.date, today());

  let providerId = '';
  let catalogue: OfferingCatalogue | null = null;
  let times: Times | null = null;

  try {
    const memberships = await api<{ data: Membership[] }>('/me/memberships');
    const membership = memberships.data.find((row) => capabilitiesOf(row).includes('operations'));

    if (membership === undefined) {
      return (
        <div className="page">
          <ErrorPanel locale={locale} forbidden />
        </div>
      );
    }

    providerId = membership.provider_id;
    catalogue = await api<OfferingCatalogue>(`/marketplace/providers/${providerId}/offerings`);

    if (offeringId !== null) {
      const window = new Date(`${today()}T12:00:00Z`);
      window.setUTCDate(window.getUTCDate() + 9);

      times = await api<Times>(
        `/providers/${providerId}/availability?offering_id=${offeringId}&from=${today()}&to=${window.toISOString().slice(0, 10)}`,
      );
    }
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const serviceNames = new Map((catalogue?.services ?? []).map((service) => [service.id, service.name_ar]));
  const chosen = catalogue?.offerings.find((row: Offering) => row.id === offeringId) ?? null;
  const days = groupDays(times?.slots, times?.unavailable_slots, today());
  const openDays = days.filter((cell) => cell.open > 0);
  const chosenCell = openDays.find((cell) => cell.day === chosenDay) ?? openDays[0] ?? null;

  return (
    <div className="page">
      <div className="head">
        <div>
          <Link className="crumb" href={`/${locale}/visits`}>
            {t('booking.backToDay')}
          </Link>
          <h1>{t('doctorSchedule.title')}</h1>
          <p>{t('doctorSchedule.intro')}</p>
        </div>
        <div className="r">
          <Link className="btn" href={`/${locale}/visits/new`}>
            {t('visits.action.newBooking')}
          </Link>
        </div>
      </div>

      <div className="panel">
        <b>{t('doctorSchedule.pick')}</b>

        <div className="picks wide">
          {(catalogue?.offerings ?? []).map((offering: Offering) => (
            <Link
              className={offering.id === offeringId ? 'pick on' : 'pick'}
              key={offering.id}
              href={`/${locale}/visits/doctor?offering=${offering.id}`}
            >
              <span>
                <b>{offering.service_name ?? serviceNames.get(offering.service_id) ?? '—'}</b>
                <span className="sub">
                  {offering.doctor_name ?? '—'}
                  {' · '}
                  {offering.branch_name ?? '—'}
                  {' · '}
                  {nounCount(t, locale, offering.duration_minutes, 'market.duration')}
                </span>
              </span>
            </Link>
          ))}
        </div>
      </div>

      <div className="panel">
        <b>{t('doctorSchedule.day')}</b>

        {chosen === null ? (
          <p className="none">{t('doctorSchedule.pickFirst')}</p>
        ) : (
          <>
            <SlotPicker
              locale={locale}
              t={t}
              days={days}
              chosenDay={chosenCell?.day ?? chosenDay}
              chosenSlot={null}
              hrefFor={(target) => `/${locale}/visits/doctor?offering=${chosen.id}&date=${target}`}
              title={chosen.service_name ?? serviceNames.get(chosen.service_id) ?? '—'}
              subtitle={`${chosen.doctor_name ?? '—'} · ${chosen.branch_name ?? '—'}`}
              timezone={times?.timezone ?? null}
              readOnly
            />

            <p className="sub read-note">
              {dateLong(chosenCell?.day ?? chosenDay, locale)}
              {' · '}
              {chosenCell === null
                ? t('doctorSchedule.closed')
                : nounCount(t, locale, chosenCell.open, 'market.slots')}
              {' · '}
              {t('doctorSchedule.readOnly')}
            </p>
          </>
        )}
      </div>
    </div>
  );
}
