'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

type Can = {
  check_in: boolean;
  start: boolean;
  complete: boolean;
  no_show: boolean;
  collect: boolean;
  receipt: boolean;
};

/**
 * The decisions the server says this caller may take on this visit.
 *
 * Nothing here decides by role: the buttons come from the row's own `can` block, and the
 * API is still the thing that accepts or refuses each one.
 */
export function VisitActions({
  locale,
  provider,
  appointment,
  can,
}: {
  locale: Locale;
  provider: string;
  appointment: string;
  can: Can;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);
  const [code, setCode] = useState<string | null>(null);

  const act = async (action: string) => {
    setBusy(action);
    setMessage(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${provider}/appointments/${appointment}/${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
      const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

      if (!answer.ok) {
        setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
      } else {
        setMessage({ kind: 'ok', text: t('visit.done') });
        router.refresh();
      }
    } catch {
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  const issueCode = async () => {
    setBusy('code');
    setMessage(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${provider}/appointments/${appointment}/check-in-code`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
      const body = (await answer.json().catch(() => ({}))) as { code?: string; message?: string };

      if (!answer.ok || typeof body.code !== 'string') {
        setMessage({ kind: 'bad', text: body.message ?? t('common.errorBody') });
      } else {
        setCode(body.code);
      }
    } catch {
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  const buttons: Array<{ key: string; label: string; primary: boolean }> = [];

  if (can.check_in) buttons.push({ key: 'check-in', label: t('visits.action.checkIn'), primary: true });
  if (can.start) buttons.push({ key: 'start', label: t('visits.action.start'), primary: true });
  if (can.complete) buttons.push({ key: 'complete', label: t('visits.action.complete'), primary: true });
  if (can.no_show) buttons.push({ key: 'no-show', label: t('visits.action.noShow'), primary: false });

  return (
    <div className="panel tight">
      <b>{t('visit.actions')}</b>
      <div className="act">
        {buttons.map((button) => (
          <button
            key={button.key}
            className={button.primary ? 'btn p' : 'btn'}
            type="button"
            disabled={busy !== null}
            onClick={() => act(button.key)}
          >
            {busy === button.key ? t('common.loading') : button.label}
          </button>
        ))}
        <button className="btn" type="button" disabled={busy !== null} onClick={issueCode}>
          {busy === 'code' ? t('common.loading') : t('visit.checkInCode')}
        </button>
        {can.receipt && (
          <a className="btn" href={`/api/proxy/providers/${provider}/appointments/${appointment}/receipt`} target="_blank" rel="noreferrer">
            {t('visits.action.receipt')}
          </a>
        )}
      </div>

      {code !== null && (
        <p className="form-ok">
          {t('visit.checkInCodeIssued')} <b className="ltr num">{code}</b>
        </p>
      )}
      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}
    </div>
  );
}
