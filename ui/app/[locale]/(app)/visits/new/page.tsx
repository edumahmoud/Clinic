import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiForm } from '@/components/api-form';
import { BookingConfirm } from '@/components/booking-confirm';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import { clock, count, dateLong, nounCount, weekdayName } from '@/lib/format';
import { isLocale, translator } from '@/lib/i18n';
import type { Membership, Offering, OfferingCatalogue, Slot } from '@/lib/types';

type Patient = { patient_id: string; display_name: string; phone: string | null; appointment_count: number };
type PatientPage = { data: Patient[]; meta: { total: number } };
type Times = {
  offering_id: string;
  timezone: string;
  from: string;
  to: string;
  slots: Slot[];
  unavailable_slots: Slot[];
};

const today = (): string => new Date().toISOString().slice(0, 10);

const Check = () => (
  <svg width="11" height="11" viewBox="0 0 12 12" aria-hidden="true">
    <path d="M2 6.4 4.6 9 10 3.2" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" />
  </svg>
);

const Lock = () => (
  <svg width="10" height="11" viewBox="0 0 12 13" aria-hidden="true">
    <rect x="1.5" y="5.5" width="9" height="6.5" rx="1.6" fill="none" stroke="currentColor" strokeWidth="1.3" />
    <path d="M3.7 5.5V3.9a2.3 2.3 0 0 1 4.6 0v1.6" fill="none" stroke="currentColor" strokeWidth="1.3" />
  </svg>
);

const plusDays = (from: string, days: number): string => {
  const date = new Date(`${from}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);

  return date.toISOString().slice(0, 10);
};

const nextDay = (from: string): string => {
  const date = new Date(`${from}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);

  return date.toISOString().slice(0, 10);
};

const day = (value: string | string[] | undefined, fallback: string): string =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;

const text = (value: string | string[] | undefined): string | null =>
  typeof value === 'string' && value.trim() !== '' ? value : null;

/**
 * A booking, the way the desk actually makes one: who is coming, for what, with whom,
 * where, and at which time - in that order, each answer narrowing the next.
 *
 * Every choice is a link, so the desk can go back one step by going back one link, and
 * nothing depends on JavaScript until the single moment the booking is confirmed.
 */
export default async function NewBookingPage({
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

  const term = text(query.q) ?? '';
  const patientId = text(query.patient);
  const offeringId = text(query.offering);
  const chosenDay = day(query.date, today());
  const slotId = text(query.slot);

  let providerId = '';
  let patients: Patient[] = [];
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

    const searched = term === '' ? '' : `&q=${encodeURIComponent(term)}`;
    const [found, catalogueAnswer] = await Promise.all([
      api<PatientPage>(`/providers/${providerId}/patients?per_page=100${searched}`),
      api<OfferingCatalogue>(`/marketplace/providers/${providerId}/offerings`),
    ]);

    patients = found.data;
    catalogue = catalogueAnswer;

    if (offeringId !== null) {
      // One call for the whole strip: ten days, so each day cell can say what it holds
      // before the desk taps it.
      times = await api<Times>(
        `/providers/${providerId}/availability?offering_id=${offeringId}&from=${today()}&to=${plusDays(today(), 9)}`,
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

  // An offering names its service by id, so the name comes from the services list.
  const serviceNames = new Map((catalogue?.services ?? []).map((service) => [service.id, service.name_ar]));
  const nameOf = (offering: Offering): string =>
    offering.service_name ?? serviceNames.get(offering.service_id) ?? '—';

  type DayCell = { day: string; open: number; slots: Slot[]; taken: Slot[]; dead: Slot[] };
  const days: DayCell[] = [];

  for (let offset = 0; offset < 10; offset += 1) {
    const key = plusDays(today(), offset);
    const of = (list: Slot[] | undefined): Slot[] => (list ?? []).filter((slot) => slot.starts_at.slice(0, 10) === key);

    days.push({
      day: key,
      open: of(times?.slots).length,
      slots: of(times?.slots),
      taken: of(times?.unavailable_slots).filter((slot) => slot.state === 'booked'),
      dead: of(times?.unavailable_slots).filter((slot) => slot.state !== 'booked'),
    });
  }

  const chosenCell = days.find((cell) => cell.day === chosenDay) ?? null;

  const chosenPatient = patients.find((row) => row.patient_id === patientId) ?? null;
  const chosenOffering = catalogue?.offerings.find((row) => row.id === offeringId) ?? null;
  const chosenSlot = times?.slots.find((slot) => slot.id === slotId) ?? null;

  // One link builder for every choice: each step keeps what was already decided and
  // clears what that choice makes stale - a new time means the old time is gone.
  const href = (changes: Record<string, string | null>): string => {
    const state: Record<string, string | null> = {
      q: term,
      patient: patientId,
      offering: offeringId,
      date: chosenDay,
      slot: slotId,
      ...changes,
    };
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(state)) {
      if (value !== null && value !== '') search.set(key, value);
    }

    const queryString = search.toString();

    return `/${locale}/visits/new${queryString === '' ? '' : `?${queryString}`}`;
  };

  return (
    <div className="page">
      <div className="head">
        <div>
          <Link className="crumb" href={`/${locale}/visits`}>
            {t('booking.backToDay')}
          </Link>
          <h1>{t('booking.title')}</h1>
          <p>{t('booking.intro')}</p>
        </div>
      </div>

      <div className="panel">
        <b>
          <span className="n">1</span>
          {t('booking.step.patient')}
        </b>

        <form className="inline-search" action={`/${locale}/visits/new`} method="get">
          <input
            className="search"
            type="search"
            name="q"
            defaultValue={term}
            placeholder={t('booking.search')}
            aria-label={t('booking.search')}
          />
          <button className="btn" type="submit">
            {t('booking.searchAction')}
          </button>
        </form>

        {patients.length === 0 && <p className="none">{t('booking.noPatients')}</p>}

        <div className="picks">
          {patients.map((patient) => (
            <Link
              className={patient.patient_id === patientId ? 'pick on' : 'pick'}
              key={patient.patient_id}
              href={href({ patient: patient.patient_id })}
            >
              <span className="av">{patient.display_name.slice(0, 1)}</span>
              <span>
                <b>{patient.display_name}</b>
                <span className="sub ltr">{patient.phone ?? '—'}</span>
              </span>
            </Link>
          ))}
        </div>

        <div className="register">
          <b>{t('booking.newPatient')}</b>
          <p className="sub">{t('booking.newPatientIntro')}</p>
          <ApiForm
            locale={locale}
            endpoint={`/api/proxy/providers/${providerId}/patients`}
            fields={[
              { name: 'display_name', label: t('booking.name'), required: true },
              { name: 'phone', label: t('booking.phone'), dir: 'ltr' },
            ]}
            submitLabel={t('booking.register')}
            successLabel={t('booking.registered')}
          />
        </div>
      </div>

      <div className="panel">
        <b>
          <span className="n">2</span>
          {t('booking.step.service')}
        </b>

        {catalogue !== null && catalogue.offerings.length === 0 && <p className="none">{t('booking.noOfferings')}</p>}

        <div className="picks wide">
          {(catalogue?.offerings ?? []).map((offering: Offering) => (
            <Link
              className={offering.id === offeringId ? 'pick on' : 'pick'}
              key={offering.id}
              href={href({ offering: offering.id, slot: null })}
            >
              <span>
                <b>{nameOf(offering)}</b>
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
        <b>
          <span className="n">3</span>
          {t('booking.step.time')}
        </b>

        {chosenOffering === null ? (
          <p className="none">{t('booking.pickServiceFirst')}</p>
        ) : (
          <>
            {/* The chosen service, the way the desk reads it back to the caller. */}
            <div className="svccard">
              <div>
                <b>{nameOf(chosenOffering)}</b>
                <span>
                  {chosenOffering.doctor_name ?? '—'}
                  {' · '}
                  {chosenOffering.branch_name ?? '—'}
                </span>
              </div>
              <span className="tz">
                {t('market.availability.timezone', { timezone: times?.timezone ?? '—' })}
              </span>
            </div>

            {/* Ten days, each saying what it holds: the date strip is a choice of day,
                not a menu, so it stays here and does not become a branch of the rail. */}
            <div className="daystrip">
              {days.map((cell) => (
                <Link
                  key={cell.day}
                  className={
                    cell.day === chosenDay ? 'dcell on' : cell.open === 0 ? 'dcell off' : 'dcell'
                  }
                  href={cell.open === 0 ? href({ date: cell.day, slot: null }) : href({ date: cell.day, slot: null })}
                  aria-disabled={cell.open === 0}
                >
                  <span>{weekdayName(cell.day, locale)}</span>
                  <b className="num">{cell.day.slice(8, 10)}</b>
                  <span>{cell.open === 0 ? t('booking.closed') : t('booking.availableCount', { count: count(cell.open) })}</span>
                </Link>
              ))}
            </div>

            {chosenCell !== null && (
              <>
                <div className="slots slotgrid six">
                  {chosenCell.slots.map((slot) => (
                    <Link
                      className={slot.id === slotId ? 'slot on chosen' : 'slot on'}
                      key={slot.id}
                      href={href({ slot: slot.id })}
                    >
                      {slot.id === slotId && <Check />}
                      {clock(slot.starts_at)}
                    </Link>
                  ))}
                  {chosenCell.taken.map((slot) => (
                    <span className="slot booked" key={slot.id}>
                      {clock(slot.starts_at)}
                      <Lock />
                    </span>
                  ))}
                  {chosenCell.dead.map((slot) => (
                    <span className="slot dead" key={slot.id}>
                      {clock(slot.starts_at)}
                    </span>
                  ))}
                </div>

                {chosenCell.slots.length === 0 && chosenCell.taken.length === 0 && (
                  <p className="none">{t('booking.noSlots')}</p>
                )}

                <div className="legend">
                  <span>
                    <i className="sw on" />
                    {t('booking.legend.available')}
                  </span>
                  <span>
                    <i className="sw booked" />
                    {t('booking.legend.booked')}
                  </span>
                  <span>
                    <i className="sw chosen" />
                    {t('booking.legend.chosen')}
                  </span>
                </div>
              </>
            )}

            <form className="inline-search more-days" action={`/${locale}/visits/new`} method="get">
              <input type="hidden" name="offering" value={chosenOffering.id} />
              {patientId !== null && <input type="hidden" name="patient" value={patientId} />}
              {term !== '' && <input type="hidden" name="q" value={term} />}
              <input type="date" name="date" dir="ltr" defaultValue={chosenDay} aria-label={t('booking.pickDate')} />
              <button className="btn" type="submit">
                {t('booking.show')}
              </button>
            </form>
          </>
        )}
      </div>

      <div className="panel">
        <b>
          <span className="n">4</span>
          {t('booking.step.confirm')}
        </b>

        {chosenPatient === null || chosenOffering === null || chosenSlot === null ? (
          <p className="none">{t('booking.pickAll')}</p>
        ) : (
          <>
            <div className="summary">
              <div>
                <span>{t('booking.summary.patient')}</span>
                <b>{chosenPatient.display_name}</b>
              </div>
              <div>
                <span>{t('booking.summary.service')}</span>
                <b>{nameOf(chosenOffering)}</b>
              </div>
              <div>
                <span>{t('booking.summary.doctor')}</span>
                <b>{chosenOffering.doctor_name ?? '—'}</b>
              </div>
              <div>
                <span>{t('booking.summary.branch')}</span>
                <b>{chosenOffering.branch_name ?? '—'}</b>
              </div>
              <div>
                <span>{t('booking.summary.when')}</span>
                <b>{dateLong(chosenDay, locale)}</b>
                <span className="sub num">{clock(chosenSlot.starts_at)}</span>
              </div>
            </div>

            <BookingConfirm
              locale={locale}
              provider={providerId}
              summary={[
                { label: t('booking.summary.patient'), value: chosenPatient.display_name },
                { label: t('booking.summary.service'), value: nameOf(chosenOffering) },
                { label: t('booking.summary.doctor'), value: chosenOffering.doctor_name ?? '—' },
                { label: t('booking.summary.branch'), value: chosenOffering.branch_name ?? '—' },
                { label: t('booking.summary.when'), value: `${dateLong(chosenDay, locale)} ${clock(chosenSlot.starts_at)}` },
              ]}
              patientId={chosenPatient.patient_id}
              offeringId={chosenOffering.id}
              slotId={chosenSlot.id}
              date={chosenDay}
            />
          </>
        )}
      </div>
    </div>
  );
}
