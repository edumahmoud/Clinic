import Link from 'next/link';
import { BookingForm } from '@/components/BookingForm';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { ApiError, apiFetch } from '@/lib/api';
import { dictionary, formatDateTime, isLocale, type Locale } from '@/lib/i18n';
import type { Slot } from '@/lib/types';

type AvailabilityResponse = { offering_id: string; timezone: string; slots: Slot[] };

/**
 * The confirmation step: the slot the reader picked, read from the API, with one
 * button that books it.
 */
export default async function BookPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; slot: string }>;
  searchParams: Promise<{ offering?: string }>;
}) {
  const { locale, slot } = await params;
  const query = await searchParams;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);
  const offering = query.offering ?? '';

  let chosen: Slot | null = null;
  let timezone = 'Africa/Cairo';
  let error: string | null = null;
  const loadError: string = t.loadError ?? 'error';

  if (offering === '') {
    error = loadError;
  } else {
    try {
      const today = new Date().toISOString().slice(0, 10);
      const later = new Date(Date.now() + 60 * 24 * 3600 * 1000).toISOString().slice(0, 10);
      const data = await apiFetch<AvailabilityResponse>(
        `/api/v1/marketplace/offerings/${offering}/availability?from=${today}&to=${later}`,
      );
      timezone = data.timezone;
      chosen = data.slots.find((candidate) => candidate.id === slot) ?? null;
    } catch (caught) {
      error = loadError;
    }
  }

  return (
    <main className="stack">
      <header className="topbar">
        <Link href={`/${active}/providers`} className="pill">
          ←
        </Link>
        <LocaleSwitch locale={active} />
      </header>
      <h1 className="title">{t.confirmBooking}</h1>

      {error !== null ? (
        <p className="card error" role="alert">
          {error}
        </p>
      ) : chosen === null ? (
        <p className="card muted">{t.noSlots}</p>
      ) : (
        <section className="card stack">
          <p className="muted">{t.when}</p>
          <strong>{formatDateTime(chosen.starts_at, active, timezone)}</strong>
          <BookingForm locale={active} slotId={chosen.id} />
        </section>
      )}
    </main>
  );
}
