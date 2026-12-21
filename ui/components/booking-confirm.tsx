'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

type Answer = {
  status?: string;
  appointment_id?: string;
  booking_reference?: string;
  message?: string;
  reason?: string;
};

type Slot = { id: string; starts_at: string; ends_at: string };

const clockOf = (stamp: string): string => {
  const date = new Date(stamp.includes(' ') ? stamp.replace(' ', 'T') : stamp);

  return date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false });
};

const dayOf = (stamp: string): string => stamp.slice(0, 10);

const nextDay = (from: string): string => {
  const date = new Date(`${from}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);

  return date.toISOString().slice(0, 10);
};

/**
 * The one button that turns a chosen patient and a chosen time into a visit.
 *
 * The idempotency key is made here, once per attempt, so a double tap or a dropped
 * connection cannot book the same slot twice. When the time went while the desk was
 * deciding, the desk is not sent back to the start: the screen says the time is gone and
 * puts the next three bookable times beside it, one tap each.
 */
export function BookingConfirm({
  locale,
  provider,
  patientId,
  offeringId,
  slotId,
  date,
  summary,
}: {
  locale: Locale;
  provider: string;
  patientId: string;
  offeringId: string;
  slotId: string;
  date: string;
  summary: Array<{ label: string; value: string; sub?: string }>;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<Answer | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [alternatives, setAlternatives] = useState<Slot[] | null>(null);
  const [copied, setCopied] = useState(false);

  if (done !== null) {
    const code = (done.booking_reference ?? '').toUpperCase();

    return (
      <div className="ticket">
        <span className="ticket-label">{t('booking.reference')}</span>
        <b className="ticket-code ltr">{code === '' ? '—' : code}</b>
        <div className="ticket-summary">
          {summary.map((line) => (
            <div key={line.label}>
              <span>{line.label}</span>
              <b>{line.value}</b>
              {line.sub !== undefined && <span className="t-sub">{line.sub}</span>}
            </div>
          ))}
        </div>
        <div className="ticket-actions">
          <button
            className="btn"
            type="button"
            onClick={async () => {
              try {
                await navigator.clipboard.writeText(code);
                setCopied(true);
              } catch {
                setCopied(false);
              }
            }}
          >
            {copied ? t('booking.copied') : t('booking.copy')}
          </button>
          {done.appointment_id !== undefined && (
            <Link className="btn p" href={`/${locale}/visits/${done.appointment_id}`}>
              {t('booking.openVisit')}
            </Link>
          )}
        </div>
      </div>
    );
  }

  const book = async () => {
    setBusy(true);
    setFailure(null);
    setAlternatives(null);

    try {
      const answer = await fetch('/api/proxy/appointments', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Idempotency-Key':
            typeof crypto !== 'undefined' && 'randomUUID' in crypto
              ? crypto.randomUUID()
              : `${Date.now()}-${Math.random().toString(16).slice(2)}`,
        },
        body: JSON.stringify({ slot_id: slotId, patient_id: patientId }),
      });
      const body = (await answer.json().catch(() => ({}))) as Answer;

      if (answer.ok) {
        setDone(body);
        router.refresh();

        return;
      }

      setFailure(body.message ?? body.reason ?? t('common.errorBody'));

      // The time went: find the next three bookable times rather than make the desk
      // start the booking again.
      if (answer.status === 409 || answer.status === 422) {
        const from = dayOf(date);
        const reply = await fetch(
          `/api/proxy/providers/${provider}/availability?offering_id=${offeringId}&from=${from}&to=${nextDay(from)}`,
        );
        const times = (await reply.json().catch(() => ({}))) as { slots?: Slot[] };

        setAlternatives((times.slots ?? []).slice(0, 3));
      }
    } catch {
      setFailure(t('common.errorBody'));
    }

    setBusy(false);
  };

  return (
    <div className="confirm-wrap">
      <div className="confirmbar">
        <button className="btn danger" type="button" disabled={busy} onClick={book}>
          {busy ? t('booking.confirming') : t('booking.confirm')}
        </button>
        {failure !== null && <p className="form-bad">{failure}</p>}
      </div>

      {alternatives !== null && (
        <div className="alternatives">
          <b>{alternatives.length === 0 ? t('booking.noAlternatives') : t('booking.alternatives')}</b>
          {alternatives.length > 0 && (
            <div className="picks">
              {alternatives.map((slot) => (
                <Link
                  className="pick"
                  key={slot.id}
                  href={`/${locale}/visits/new?patient=${patientId}&offering=${offeringId}&date=${dayOf(slot.starts_at)}&slot=${slot.id}`}
                >
                  <span>
                    <b className="ltr">{clockOf(slot.starts_at)}</b>
                    <span className="sub ltr">{dayOf(slot.starts_at)}</span>
                  </span>
                </Link>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
