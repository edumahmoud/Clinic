'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

type Failure = { reason?: string; step?: string };

/**
 * The door: an address, a password, and the reason it did not open.
 *
 * The API's own answer decides the message - a wrong password, a throttle, a suspended
 * account and an unreachable server are four different things, and saying "something went
 * wrong" for all four makes the person guess.
 */
export function LoginForm({ locale }: { locale: Locale }) {
  const t = translator(locale);
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<Failure | null>(null);

  const reasonText = (failure: Failure | null): string => {
    switch (failure?.reason) {
      case 'credentials':
        return t('login.reason.credentials');
      case 'throttled':
        return t('login.reason.throttled');
      case 'inactive':
        return t('login.reason.inactive');
      case 'onboarding':
        return failure.step === 'phone' ? t('login.reason.onboardingPhone') : t('login.reason.onboarding');
      case 'invalid':
        return t('login.reason.invalid');
      default:
        return t('login.reason.unreachable');
    }
  };

  return (
    <form
      className="door-form"
      onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        setFailure(null);

        try {
          const answer = await fetch('/api/session', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password }),
          });
          const payload = (await answer.json().catch(() => ({}))) as Failure & { ok?: boolean };

          if (payload.ok === true) {
            router.replace(`/${locale}/visits`);
            router.refresh();

            return;
          }

          // An account on its first sign-in is not refused: it is sent to the step it
          // owes, which is the only place its credential opens anything.
          if (payload.reason === 'onboarding') {
            router.replace(`/${locale}/onboarding`);
            router.refresh();

            return;
          }

          setFailure(payload);
        } catch {
          setFailure({ reason: 'unreachable' });
        }

        setBusy(false);
      }}
    >
      <label>
        <span>{t('login.email')}</span>
        <input
          type="email"
          name="email"
          dir="ltr"
          autoComplete="username"
          required
          value={email}
          onChange={(event) => setEmail(event.target.value)}
        />
      </label>

      <label>
        <span>{t('login.password')}</span>
        <input
          type="password"
          name="password"
          dir="ltr"
          autoComplete="current-password"
          required
          value={password}
          onChange={(event) => setPassword(event.target.value)}
        />
      </label>

      {failure !== null && (
        <p className="door-fail" role="alert">
          {reasonText(failure)}
        </p>
      )}

      <button className="btn p door-submit" type="submit" disabled={busy}>
        {busy ? t('login.submitting') : t('login.submit')}
      </button>
    </form>
  );
}
