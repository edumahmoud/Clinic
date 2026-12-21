'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

type Step = 'phone' | 'code' | 'password';

type Answer = {
  ok: boolean;
  status: number;
  payload: {
    message?: string;
    reason?: string;
    errors?: Record<string, string[]>;
    demo_code?: string;
    token?: string;
  };
};

/**
 * The first sign-in of an account somebody else created.
 *
 * Three steps, in the server's order: the number, the code it answers, then a password
 * only the holder knows. Each step is the API's to allow - the screen only draws the one
 * the account still owes - so a browser walked to a later step is sent back by the
 * server rather than trusted here.
 */
export function OnboardingFlow({
  locale,
  start,
  phone: initialPhone,
  email: initialEmail,
}: {
  locale: Locale;
  start: Step;
  phone: string;
  email: string;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [step, setStep] = useState<Step>(start);
  const [phone, setPhone] = useState(initialPhone);
  const [code, setCode] = useState('');
  const [email, setEmail] = useState(initialEmail);
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const call = async (path: string, body: Record<string, unknown>): Promise<Answer> => {
    try {
      const answer = await fetch(`/api/proxy/${path}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });

      return { ok: answer.ok, status: answer.status, payload: (await answer.json().catch(() => ({}))) as Answer['payload'] };
    } catch {
      return { ok: false, status: 0, payload: {} };
    }
  };

  // The server's own reason, said in the reader's language where the code is one this
  // screen knows, and passed through untouched where it is not.
  const reason = (answer: Answer, field: string): string => {
    const first = answer.payload.errors?.[field]?.[0];
    const code = typeof first === 'string' ? first : (answer.payload.reason ?? '');
    const known: Record<string, string> = {
      phone_taken: t('onboarding.phoneTaken'),
      phone_invalid: t('onboarding.phoneInvalid'),
      code_invalid: t('onboarding.codeInvalid'),
      phone_unverified: t('onboarding.phoneFirst'),
    };

    if (known[code] !== undefined) return known[code];
    if (typeof answer.payload.message === 'string' && answer.payload.message !== '') return answer.payload.message;

    return t('onboarding.error');
  };

  const sendCode = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);
    setNotice(null);

    // The number first: the clinic may have made the account without one, and this is
    // the step that puts the holder's own number on it.
    const attached = await call('auth/onboarding/phone', { phone });

    if (!attached.ok && attached.status !== 404 && attached.status !== 405) {
      setFailure(reason(attached, 'phone'));
      setBusy(false);

      return;
    }

    const sent = await call('auth/onboarding/code', { phone });

    if (!sent.ok) {
      setFailure(reason(sent, 'phone'));
      setBusy(false);

      return;
    }

    setStep('code');
    setNotice(
      typeof sent.payload.demo_code === 'string' && sent.payload.demo_code !== ''
        ? t('onboarding.demoCode', { code: sent.payload.demo_code })
        : t('onboarding.codeSent'),
    );
    setBusy(false);
  };

  const verify = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);

    const answer = await call('auth/onboarding/verify', { phone, code });

    if (!answer.ok) {
      setFailure(reason(answer, 'code'));
      setBusy(false);

      return;
    }

    setStep('password');
    setNotice(t('onboarding.phoneConfirmed'));
    setBusy(false);
  };

  const save = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);
    setNotice(null);

    const answer = await call('auth/onboarding/password', {
      email,
      password,
      password_confirmation: confirmation,
    });

    if (!answer.ok) {
      setFailure(reason(answer, 'password'));
      setBusy(false);

      return;
    }

    const token = typeof answer.payload.token === 'string' ? answer.payload.token : '';

    if (token === '') {
      setFailure(t('onboarding.error'));
      setBusy(false);

      return;
    }

    // The working token is kept by the server, in the session cookie, and never by the page.
    const kept = await fetch('/api/session/onboarding', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
    }).catch(() => null);

    if (kept === null || !kept.ok) {
      setFailure(t('onboarding.error'));
      setBusy(false);

      return;
    }

    router.replace(`/${locale}/start`);
    router.refresh();
  };

  const position = step === 'phone' ? 0 : step === 'code' ? 1 : 2;

  return (
    <>
      <div className="steps" aria-hidden="true">
        <span className={position === 0 ? 's on' : 's done'} />
        <span className={position === 1 ? 's on' : position > 1 ? 's done' : 's'} />
        <span className={position === 2 ? 's on' : 's'} />
      </div>

      {step === 'phone' && (
        <form
          className="door-form"
          onSubmit={(event) => {
            event.preventDefault();
            void sendCode();
          }}
        >
          <div className="step-head">
            <b>{t('onboarding.phone.title')}</b>
            <p>{t('onboarding.phone.body')}</p>
          </div>

          <label>
            <span>{t('onboarding.phone.label')}</span>
            <input
              type="tel"
              dir="ltr"
              inputMode="tel"
              autoComplete="tel"
              placeholder="+20 100 000 0000"
              required
              value={phone}
              onChange={(event) => setPhone(event.target.value)}
            />
          </label>

          {failure !== null && <p className="door-fail" role="alert">{failure}</p>}

          <button className="btn p door-submit" type="submit" disabled={busy}>
            {busy ? t('onboarding.sending') : t('onboarding.phone.submit')}
          </button>
        </form>
      )}

      {step === 'code' && (
        <form
          className="door-form"
          onSubmit={(event) => {
            event.preventDefault();
            void verify();
          }}
        >
          <div className="step-head">
            <b>{t('onboarding.code.title')}</b>
            <p>{t('onboarding.code.body', { phone })}</p>
          </div>

          <label>
            <span>{t('onboarding.code.label')}</span>
            <input
              className="code-input"
              dir="ltr"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={8}
              required
              value={code}
              onChange={(event) => setCode(event.target.value)}
            />
          </label>

          {notice !== null && <p className="door-ok">{notice}</p>}
          {failure !== null && <p className="door-fail" role="alert">{failure}</p>}

          <button className="btn p door-submit" type="submit" disabled={busy}>
            {busy ? t('onboarding.checking') : t('onboarding.code.submit')}
          </button>

          <div className="door-links">
            <button type="button" disabled={busy} onClick={() => void sendCode()}>
              {t('onboarding.code.resend')}
            </button>
            <button
              type="button"
              disabled={busy}
              onClick={() => {
                setStep('phone');
                setCode('');
                setFailure(null);
                setNotice(null);
              }}
            >
              {t('onboarding.code.change')}
            </button>
          </div>
        </form>
      )}

      {step === 'password' && (
        <form
          className="door-form"
          onSubmit={(event) => {
            event.preventDefault();
            void save();
          }}
        >
          <div className="step-head">
            <b>{t('onboarding.password.title')}</b>
            <p>{t('onboarding.password.body')}</p>
          </div>

          <label>
            <span>{t('onboarding.password.email')}</span>
            <input
              type="email"
              dir="ltr"
              autoComplete="email"
              required
              value={email}
              onChange={(event) => setEmail(event.target.value)}
            />
          </label>

          <label>
            <span>{t('onboarding.password.new')}</span>
            <input
              type="password"
              dir="ltr"
              autoComplete="new-password"
              minLength={12}
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          </label>

          <label>
            <span>{t('onboarding.password.confirm')}</span>
            <input
              type="password"
              dir="ltr"
              autoComplete="new-password"
              minLength={12}
              required
              value={confirmation}
              onChange={(event) => setConfirmation(event.target.value)}
            />
          </label>

          {notice !== null && <p className="door-ok">{notice}</p>}
          {failure !== null && <p className="door-fail" role="alert">{failure}</p>}

          <button className="btn p door-submit" type="submit" disabled={busy}>
            {busy ? t('onboarding.saving') : t('onboarding.password.submit')}
          </button>
        </form>
      )}

      <p className="door-note">{t('onboarding.note')}</p>
    </>
  );
}
