'use client';

import { useRouter, useSearchParams } from 'next/navigation';
import { useState, type FormEvent } from 'react';
import type { Locale } from '@/lib/i18n';

type State = { kind: 'idle' } | { kind: 'busy' } | { kind: 'error'; message: string };

/** Only a path on this site is a safe place to return to after signing in. */
function safeReturnTo(value: string | null, locale: Locale): string {
  if (value === null || !value.startsWith('/') || value.startsWith('//')) {
    return `/${locale}/providers`;
  }

  return value;
}

export function SignInForm({ locale, labels }: { locale: Locale; labels: Record<string, string> }) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const [state, setState] = useState<State>({ kind: 'idle' });

  async function onSubmit(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault();
    setState({ kind: 'busy' });

    const form = new FormData(event.currentTarget);
    const response = await fetch('/api/session', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        email: String(form.get('email') ?? ''),
        password: String(form.get('password') ?? ''),
      }),
    });

    if (!response.ok) {
      const body = (await response.json()) as { message?: string };
      setState({ kind: 'error', message: body.message ?? 'Sign in failed.' });

      return;
    }

    router.push(safeReturnTo(searchParams.get('returnTo'), locale));
    router.refresh();
  }

  return (
    <form className="card stack" onSubmit={onSubmit}>
      <label>
        <span className="muted">{labels.email}</span>
        <input
          name="email"
          type="email"
          required
          autoComplete="email"
          style={{ width: '100%', padding: 12, marginTop: 4, borderRadius: 12, border: '1px solid var(--color-border)' }}
        />
      </label>
      <label>
        <span className="muted">{labels.password}</span>
        <input
          name="password"
          type="password"
          required
          minLength={8}
          autoComplete="current-password"
          style={{ width: '100%', padding: 12, marginTop: 4, borderRadius: 12, border: '1px solid var(--color-border)' }}
        />
      </label>
      {state.kind === 'error' ? (
        <p className="muted" role="alert" style={{ color: '#b42318' }}>
          {state.message}
        </p>
      ) : null}
      <button className="button" type="submit" disabled={state.kind === 'busy'}>
        {state.kind === 'busy' ? '…' : labels.signIn}
      </button>
    </form>
  );
}
