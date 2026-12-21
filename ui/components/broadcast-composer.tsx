'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

const AUDIENCES = ['all', 'patients', 'doctors', 'staff', 'appointments'] as const;

/**
 * A message to a group of people, counted before it is sent.
 *
 * Sending to a hundred patients is not undoable, so the count comes first and the send
 * button says how many people it will reach: the composer asks the server who would hear
 * it, shows that number, and will not send until the writer has seen it.
 */
export function BroadcastComposer({ locale, provider }: { locale: Locale; provider: string }) {
  const t = translator(locale);
  const router = useRouter();
  const [audience, setAudience] = useState<string>('patients');
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [count, setCount] = useState<number | null>(null);
  const [confirmed, setConfirmed] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const countAudience = async () => {
    setBusy('count');
    setMessage(null);
    setConfirmed(false);

    try {
      const answer = await fetch(
        `/api/proxy/providers/${provider}/broadcast/audience?audience=${encodeURIComponent(audience)}`,
      );
      const payload = (await answer.json().catch(() => ({}))) as { count?: number; message?: string };

      if (!answer.ok || typeof payload.count !== 'number') {
        setCount(null);
        setMessage({ kind: 'bad', text: payload.message ?? t('common.errorBody') });
      } else {
        setCount(payload.count);
      }
    } catch {
      setCount(null);
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  const send = async () => {
    if (count === null) return;

    setBusy('send');
    setMessage(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${provider}/broadcast`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ title, body, audience, confirmed: true, expected_count: count }),
      });
      const payload = (await answer.json().catch(() => ({}))) as {
        recipients?: number;
        message?: string;
        reason?: string;
      };

      if (!answer.ok) {
        setMessage({ kind: 'bad', text: payload.message ?? payload.reason ?? t('common.errorBody') });
      } else {
        setMessage({ kind: 'ok', text: t('broadcast.sent', { count: payload.recipients ?? count }) });
        setTitle('');
        setBody('');
        setConfirmed(false);
        setCount(null);
        router.refresh();
      }
    } catch {
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  return (
    <div className="panel">
      <b>{t('broadcast.title')}</b>
      <p className="sub">{t('broadcast.intro')}</p>

      <div className="api-form">
        <label>
          <span>{t('broadcast.audience')}</span>
          <select value={audience} onChange={(event) => { setAudience(event.target.value); setCount(null); setConfirmed(false); }}>
            {AUDIENCES.map((entry) => (
              <option key={entry} value={entry}>
                {t(`broadcast.audienceName.${entry}`)}
              </option>
            ))}
          </select>
        </label>
        <label>
          <span>{t('broadcast.count')}</span>
          <button className="btn" type="button" disabled={busy !== null} onClick={countAudience}>
            {busy === 'count' ? t('common.loading') : t('broadcast.countAction')}
          </button>
        </label>
        <label className="wide">
          <span>{t('broadcast.subject')}</span>
          <input value={title} onChange={(event) => setTitle(event.target.value)} maxLength={160} />
        </label>
        <label className="wide">
          <span>{t('broadcast.body')}</span>
          <textarea value={body} onChange={(event) => setBody(event.target.value)} maxLength={2000} />
        </label>
      </div>

      {count !== null && (
        <p className={count === 0 ? 'form-bad' : 'form-ok'}>
          {count === 0 ? t('broadcast.nobody') : t('broadcast.willReach', { count })}
        </p>
      )}

      {count !== null && count > 0 && (
        <label className="choice confirm">
          <input type="checkbox" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
          <span>{t('broadcast.confirm', { count })}</span>
        </label>
      )}

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <button
        className="btn p"
        type="button"
        disabled={busy !== null || count === null || count === 0 || !confirmed || title.trim() === '' || body.trim() === ''}
        onClick={send}
      >
        {busy === 'send' ? t('common.loading') : count === null ? t('broadcast.send', { count: 0 }) : t('broadcast.send', { count })}
      </button>
    </div>
  );
}
