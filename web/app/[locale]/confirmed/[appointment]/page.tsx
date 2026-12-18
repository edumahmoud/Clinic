import Link from 'next/link';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { ApiError, apiFetch } from '@/lib/api';
import { dictionary, formatDateTime, isLocale, type Locale } from '@/lib/i18n';

type Appointment = {
  appointment: {
    id: string;
    status: string;
    starts_at: string;
    ends_at: string;
    booking_reference: string | null;
    branch_id: string;
  };
};

/**
 * The confirmation screen: the booking reference the clinic will ask for, read back
 * from the API rather than echoed from the form.
 */
export default async function ConfirmedPage({
  params,
}: {
  params: Promise<{ locale: string; appointment: string }>;
}) {
  const { locale, appointment } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  let data: Appointment | null = null;
  let error: string | null = null;
  const loadError: string = t.loadError ?? 'error';

  try {
    data = await apiFetch<Appointment>(`/api/v1/me/appointments/${appointment}`);
  } catch (caught) {
    error = loadError;
  }

  return (
    <main className="stack">
      <header className="topbar">
        <Link href={`/${active}/providers`} className="pill">
          ←
        </Link>
        <LocaleSwitch locale={active} />
      </header>

      {error !== null || data === null ? (
        <p className="card error" role="alert">
          {error ?? loadError}
        </p>
      ) : (
        <>
          <h1 className="title">{t.confirmedTitle}</h1>
          <section className="card stack">
            <p className="muted">{t.reference}</p>
            <p className="reference">{data.appointment.booking_reference ?? '—'}</p>
            <p className="muted">{t.when}</p>
            <strong>{formatDateTime(data.appointment.starts_at, active)}</strong>
            <p className="muted">{t.status}</p>
            <span className="pill">
              {data.appointment.status === 'confirmed' ? t.statusConfirmed : data.appointment.status}
            </span>
          </section>
          <p className="muted">{t.confirmedBody}</p>
        </>
      )}
    </main>
  );
}
