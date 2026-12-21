'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

export type ServiceOption = { id: string; name: string; duration: number };

/**
 * The service a doctor sells in one branch, priced.
 *
 * A doctor with no priced service in the branch has no week to publish and nothing a
 * patient can book, so this step sits inside the doctor's own screen: pick the service,
 * set the price and the visit length, and the week that follows becomes real. The
 * pricing tab still exists for everything else; this is the one step the flow cannot
 * leave out.
 */
export function DoctorOffering({
  locale,
  provider,
  doctor,
  branch,
  services,
  currency,
}: {
  locale: Locale;
  provider: string;
  doctor: string;
  branch: string;
  services: ServiceOption[];
  currency: string;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [service, setService] = useState(services[0]?.id ?? '');
  const [price, setPrice] = useState('250');
  const [duration, setDuration] = useState(String(services[0]?.duration ?? 30));
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  return (
    <div className="panel">
      <b>{t('doctor.offering.title')}</b>
      <p className="sub">{t('doctor.offering.body')}</p>

      <div className="role-row">
        <label className="field">
          <span>{t('doctor.offering.service')}</span>
          <select
            value={service}
            onChange={(event) => {
              setService(event.target.value);
              const chosen = services.find((row) => row.id === event.target.value);
              if (chosen !== undefined) setDuration(String(chosen.duration));
            }}
          >
            {services.map((row) => (
              <option key={row.id} value={row.id}>
                {row.name}
              </option>
            ))}
          </select>
        </label>

        <label className="field">
          <span>{t('doctor.offering.price', { currency })}</span>
          <input dir="ltr" inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
        </label>

        <label className="field">
          <span>{t('doctor.offering.duration')}</span>
          <input dir="ltr" inputMode="numeric" value={duration} onChange={(event) => setDuration(event.target.value)} />
        </label>
      </div>

      {failure !== null && <p className="form-bad">{failure}</p>}

      <button
        className="btn p"
        type="button"
        disabled={busy || service === '' || branch === ''}
        onClick={async () => {
          setBusy(true);
          setFailure(null);

          const minor = Math.round(Number(price.replace(',', '.')) * 100);

          if (!Number.isFinite(minor) || minor < 0) {
            setFailure(t('doctor.offering.priceInvalid'));
            setBusy(false);

            return;
          }

          try {
            const answer = await fetch(`/api/proxy/providers/${provider}/offerings`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({
                branch_id: branch,
                doctor_profile_id: doctor,
                provider_service_id: service,
                duration_minutes: Number(duration),
                price_minor: minor,
                currency,
                collection_policy: 'pay_at_clinic',
              }),
            });
            const body = (await answer.json().catch(() => ({}))) as {
              message?: string;
              reason?: string;
              errors?: Record<string, string[]>;
            };

            if (!answer.ok) {
              const first = body.errors === undefined ? undefined : Object.values(body.errors)[0]?.[0];
              setFailure(first ?? body.message ?? body.reason ?? t('common.errorBody'));
            } else {
              router.refresh();
            }
          } catch {
            setFailure(t('common.errorBody'));
          }

          setBusy(false);
        }}
      >
        {busy ? t('common.loading') : t('doctor.offering.save')}
      </button>
    </div>
  );
}
