'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

/**
 * The two things a supervisor does to a membership besides editing it.
 *
 * A temporary password is shown once, in this panel, and never fetched again: the server
 * hands it over at the moment of the reset and keeps only the hash.
 */
export function MemberActions({
  locale,
  provider,
  membership,
  status,
}: {
  locale: Locale;
  provider: string;
  membership: string;
  status: string;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);
  const [password, setPassword] = useState<string | null>(null);

  const call = async (action: string, key: string) => {
    setBusy(key);
    setMessage(null);
    setPassword(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${provider}/members/${membership}/${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
      const body = (await answer.json().catch(() => ({}))) as {
        temporary_password?: string;
        message?: string;
        reason?: string;
      };

      if (!answer.ok) {
        setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
      } else if (typeof body.temporary_password === 'string') {
        setPassword(body.temporary_password);
        router.refresh();
      } else {
        setMessage({ kind: 'ok', text: t('centre.saved') });
        router.refresh();
      }
    } catch {
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  return (
    <div className="member-actions">
      <div className="act">
        {status === 'active' ? (
          <button className="btn" type="button" disabled={busy !== null} onClick={() => call('suspend', 'suspend')}>
            {busy === 'suspend' ? t('common.loading') : t('centre.member.suspend')}
          </button>
        ) : (
          <button className="btn p" type="button" disabled={busy !== null} onClick={() => call('activate', 'activate')}>
            {busy === 'activate' ? t('common.loading') : t('centre.member.activate')}
          </button>
        )}
        <button className="btn" type="button" disabled={busy !== null} onClick={() => call('reset-password', 'reset')}>
          {busy === 'reset' ? t('common.loading') : t('centre.member.reset')}
        </button>
      </div>

      {password !== null && (
        <p className="form-ok">
          {t('centre.member.temporary')} <b className="ltr num">{password}</b> — {t('centre.member.temporaryOnce')}
        </p>
      )}
      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}
    </div>
  );
}
