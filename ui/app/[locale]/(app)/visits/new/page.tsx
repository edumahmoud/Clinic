import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiForm } from '@/components/api-form';
import { BookingConfirm } from '@/components/booking-confirm';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import { clock, dateLong, nounCount } from '@/lib/format';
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
      times = await api<Times>(
        `/providers/${providerId}/availability?offering_id=${offeringId}&from=${chosenDay}&to=${chosenDay}`,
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
            <div className="seg days">
              <Link className={chosenDay === today() ? 'on' : undefined} href={href({ date: today(), slot: null })}>
                {t('booking.today')}
              </Link>
              <Link
                className={chosenDay === nextDay(today()) ? 'on' : undefined}
                href={href({ date: nextDay(today()), slot: null })}
              >
                {t('booking.tomorrow')}
              </Link>
            </div>

            <form className="inline-search" action={`/${locale}/visits/new`} method="get">
              <input type="hidden" name="offering" value={chosenOffering.id} />
              {patientId !== null && <input type="hidden" name="patient" value={patientId} />}
              {term !== '' && <input type="hidden" name="q" value={term} />}
              <input type="date" name="date" dir="ltr" defaultValue={chosenDay} aria-label={t('booking.pickDate')} />
              <button className="btn" type="submit">
                {t('booking.show')}
              </button>
            </form>

            {times !== null && (
              <>
                <p className="sub">
                  {dateLong(chosenDay, locale)}
                  {' · '}
                  {nounCount(t, locale, times.slots.length, 'market.slots')}
                </p>

                {times.slots.length === 0 && times.unavailable_slots.length === 0 && (
                  <p className="none">{t('booking.noSlots')}</p>
                )}

                <div className="slots">
                  {times.slots.map((slot) => (
                    <Link
                      className={slot.id === slotId ? 'slot on chosen' : 'slot on'}
                      key={slot.id}
                      href={href({ slot: slot.id })}
                    >
                      {clock(slot.starts_at)}
                    </Link>
                  ))}
                  {times.unavailable_slots.map((slot) => (
                    <span className="slot taken" key={slot.id}>
                      {clock(slot.starts_at)}
                      <small>{slot.state === 'booked' ? t('market.availability.taken') : t('booking.busy')}</small>
                    </span>
                  ))}
                </div>
              </>
            )}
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
                <b>
                  {dateLong(chosenDay, locale)} · <span className="num">{clock(chosenSlot.starts_at)}</span>
                </b>
              </div>
            </div>

            <BookingConfirm
              locale={locale}
              provider={providerId}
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
