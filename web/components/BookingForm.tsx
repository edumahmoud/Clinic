'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import type { Locale } from '@/lib/i18n';

type State = { kind: 'idle' } | { kind: 'busy' } | { kind: 'error'; message: string };

type Result = { appointment_id: string | null; booking_reference: string | null; status: string | null; reason?: string };

const messages: Record<string, { ar: string; en: string }> = {
  slot_already_reserved: { ar: 'هذا الموعد لم يبق متاحًا. اختر موعدًا آخر.', en: 'That slot is no longer available. Pick another one.' },
  slot_unavailable: { ar: 'هذا الموعد لم يبق متاحًا. اختر موعدًا آخر.', en: 'That slot is no longer available. Pick another one.' },
  daily_limit_reached: { ar: 'اكتمل عدد الكشوف لهذا اليوم عند هذا الطبيب. اختر يومًا آخر.', en: "This doctor's day is full. Pick another day." },
  patient_profile_required: { ar: 'ملف المريض غير مكتمل بعد.', en: 'Your patient profile is not set up yet.' },
  not_signed_in: { ar: 'سجّل الدخول أولًا.', en: 'Sign in first.' },
};

/**
 * One click, one booking.
 *
 * The idempotency key is minted once per page load and reused on every retry, so a
 * double click or a network retry replays the first result instead of booking twice.
 */
export function BookingForm({ locale, slotId }: { locale: Locale; slotId: string }) {
  const router = useRouter();
  const [state, setState] = useState<State>({ kind: 'idle' });
  const [key] = useState(() => crypto.randomUUID());

  async function submit(): Promise<void> {
    setState({ kind: 'busy' });

    const response = await fetch('/api/book', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slot_id: slotId, idempotency_key: key }),
    });

    const body = (await response.json()) as Result;

    if (!response.ok || body.appointment_id === null) {
      const reason = body.reason ?? 'booking_failed';
      const known = messages[reason];
      setState({
        kind: 'error',
        message:
          known === undefined
            ? locale === 'ar'
              ? 'تعذّر إتمام الحجز.'
              : 'The booking could not be completed.'
            : known[locale],
      });

      return;
    }

    router.push(`/${locale}/confirmed/${body.appointment_id}`);
    router.refresh();
  }

  return (
    <div className="stack">
      {state.kind === 'error' ? (
        <p className="error" role="alert">
          {state.message}
        </p>
      ) : null}
      <button className="button" type="button" onClick={submit} disabled={state.kind === 'busy'}>
        {state.kind === 'busy'
          ? locale === 'ar'
            ? 'جارٍ الحجز…'
            : 'Booking…'
          : locale === 'ar'
            ? 'تأكيد الحجز'
            : 'Confirm booking'}
      </button>
    </div>
  );
}
