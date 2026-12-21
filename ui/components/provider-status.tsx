'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

const STATUSES = ['pending', 'active', 'suspended', 'closed'] as const;

/**
 * Opening or closing a clinic, on the row it belongs to.
 *
 * The list itself is what proves the grant: this form only exists on a screen the
 * platform endpoint answered. The button stays disabled until the choice differs from
 * the status on screen, so a stray click cannot rewrite a provider to what it already is.
 */
export function ProviderStatus({ locale, provider, current }: { locale: Locale; provider: string; current: string }) {
  const t = translator(locale);
  const router = useRouter();
  // Empty until the reader chooses: the badge on the row already says what the provider
  // is, so a select preloaded with the same word would say it twice.
  const [status, setStatus] = useState('');
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  return (
    <form
      className="stform"
      onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        setNote(null);

        try {
          const answer = await fetch(`/api/proxy/providers/${provider}/status`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ status }),
          });
          const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

          if (!answer.ok) {
            setNote({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
          } else {
            setNote({ kind: 'ok', text: t('platform.applied') });
            router.refresh();
          }
        } catch {
          setNote({ kind: 'bad', text: t('common.errorBody') });
        }

        setBusy(false);
      }}
    >
      <select value={status} onChange={(event) => setStatus(event.target.value)} disabled={busy}>
        <option value="">{t('platform.choose')}</option>
        {STATUSES.map((option) => (
          <option key={option} value={option}>
            {t(`platform.status.${option}`)}
          </option>
        ))}
      </select>
      <button className="btn" type="submit" disabled={busy || status === '' || status === current}>
        {busy ? t('common.loading') : t('platform.apply')}
      </button>
      {note !== null && <span className={note.kind === 'ok' ? 'form-ok' : 'form-bad'}>{note.text}</span>}
    </form>
  );
}
