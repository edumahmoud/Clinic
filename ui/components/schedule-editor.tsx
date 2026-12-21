'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as const;

type Rule = { weekday: number; on: boolean; start: string; end: string };

/**
 * The week the clinic publishes for one offering.
 *
 * A rule is a day, a start and an end - nothing else is invented here. Publishing sends
 * the rules the person set, and the server's answer is what the screen reports.
 */
export function ScheduleEditor({ locale, provider, offering }: { locale: Locale; provider: string; offering: string }) {
  const t = translator(locale);
  const router = useRouter();
  const [timezone, setTimezone] = useState('Africa/Cairo');
  const [rules, setRules] = useState<Rule[]>(
    DAYS.map((_, index) => ({ weekday: index, on: index < 6, start: '09:00', end: '17:00' })),
  );
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const update = (weekday: number, change: Partial<Rule>) =>
    setRules((current) => current.map((rule) => (rule.weekday === weekday ? { ...rule, ...change } : rule)));

  return (
    <div className="panel">
      <b>{t('schedule.publish')}</b>
      <p className="sub">{t('schedule.intro')}</p>

      <label className="field">
        <span>{t('centre.form.timezone')}</span>
        <input value={timezone} dir="ltr" onChange={(event) => setTimezone(event.target.value)} />
      </label>

      <div className="week">
        {rules.map((rule) => (
          <div className={rule.on ? 'day-row on' : 'day-row'} key={rule.weekday}>
            <label className="choice">
              <input type="checkbox" checked={rule.on} onChange={(event) => update(rule.weekday, { on: event.target.checked })} />
              <span>{t(`schedule.day.${DAYS[rule.weekday]}`)}</span>
            </label>
            <input
              className="clock"
              dir="ltr"
              inputMode="numeric"
              maxLength={5}
              placeholder="09:00"
              pattern="[0-2][0-9]:[0-5][0-9]"
              value={rule.start}
              disabled={!rule.on}
              onChange={(event) => update(rule.weekday, { start: event.target.value })}
            />
            <input
              className="clock"
              dir="ltr"
              inputMode="numeric"
              maxLength={5}
              placeholder="17:00"
              pattern="[0-2][0-9]:[0-5][0-9]"
              value={rule.end}
              disabled={!rule.on}
              onChange={(event) => update(rule.weekday, { end: event.target.value })}
            />
          </div>
        ))}
      </div>

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <button
        className="btn p"
        type="button"
        disabled={busy || rules.every((rule) => !rule.on)}
        onClick={async () => {
          setBusy(true);
          setMessage(null);

          try {
            const answer = await fetch(`/api/proxy/providers/${provider}/offerings/${offering}/schedule`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({
                timezone,
                rules: rules
                  .filter((rule) => rule.on)
                  .map((rule) => ({ weekday: rule.weekday, local_start: rule.start, local_end: rule.end })),
              }),
            });
            const payload = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

            if (!answer.ok) {
              setMessage({ kind: 'bad', text: payload.message ?? payload.reason ?? t('common.errorBody') });
            } else {
              setMessage({ kind: 'ok', text: t('schedule.published') });
              router.refresh();
            }
          } catch {
            setMessage({ kind: 'bad', text: t('common.errorBody') });
          }

          setBusy(false);
        }}
      >
        {busy ? t('common.loading') : t('schedule.publish')}
      </button>
    </div>
  );
}
