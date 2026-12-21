'use client';

import { useEffect, useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

type Obligation = {
  obligation_id?: string;
  amount_due_minor?: number;
  amount_paid_minor?: number;
  currency?: string;
  state?: string;
  payments?: Array<{ id: string; amount_minor: number; method?: string | null; occurred_at?: string | null }>;
};

/**
 * What is owed on one visit, and what the ledger already holds.
 *
 * The panel reads the obligation the server reports and nothing else: when a deployment
 * has no obligation for the visit, it says that instead of showing a zero.
 */
export function ObligationPanel({ locale, provider, appointment }: { locale: Locale; provider: string; appointment: string }) {
  const t = translator(locale);
  const [state, setState] = useState<{ status: 'loading' | 'ready' | 'missing' | 'failed'; body?: Obligation }>({ status: 'loading' });

  useEffect(() => {
    let alive = true;

    fetch(`/api/proxy/providers/${provider}/appointments/${appointment}/obligation`)
      .then(async (answer) => {
        if (!alive) return;

        if (answer.status === 404) {
          setState({ status: 'missing' });

          return;
        }

        if (!answer.ok) {
          setState({ status: 'failed' });

          return;
        }

        setState({ status: 'ready', body: (await answer.json()) as Obligation });
      })
      .catch(() => alive && setState({ status: 'failed' }));

    return () => {
      alive = false;
    };
  }, [provider, appointment]);

  const money = (minor: number, currency: string) =>
    (minor / 100).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
    ' ' +
    currency;

  return (
    <div className="panel">
      <b>{t('finance.obligation.title')}</b>

      {state.status === 'loading' && <p className="sub">{t('common.loading')}</p>}
      {state.status === 'missing' && <p className="form-bad">{t('finance.obligation.missing')}</p>}
      {state.status === 'failed' && <p className="form-bad">{t('common.errorBody')}</p>}

      {state.status === 'ready' && state.body !== undefined && (
        <div className="ft">
          <span>
            {t('finance.obligation.due')}{' '}
            <b className="num">{money(state.body.amount_due_minor ?? 0, state.body.currency ?? 'EGP')}</b>
          </span>
          <span>
            {t('finance.obligation.paid')}{' '}
            <b className="num">{money(state.body.amount_paid_minor ?? 0, state.body.currency ?? 'EGP')}</b>
          </span>
          <span>
            {t('finance.obligation.state')} <b>{state.body.state ?? '—'}</b>
          </span>
        </div>
      )}
    </div>
  );
}
