'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as const;

type Rule = { weekday: number; on: boolean; from: string; to: string };

/**
 * The days a doctor works, on the doctor's own row.
 *
 * The week belongs to the doctor, not to one service: the clinic sets it once here and
 * every offering that doctor sells takes its days from it. A day is a window with a
 * start and an end, and a day left unticked is a day off.
 */
export function DoctorWeek({
  locale,
  provider,
  doctor,
  branches,
  initialBranch,
  initialDays,
}: {
  locale: Locale;
  provider: string;
  doctor: string;
  branches: Array<{ id: string; name: string }>;
  initialBranch: string;
  initialDays: Array<{ weekday: number; from: string; to: string }>;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [branch, setBranch] = useState(initialBranch);
  const [rules, setRules] = useState<Rule[]>(() =>
    DAYS.map((_, weekday) => {
      const saved = initialDays.find((day) => Number(day.weekday) === weekday);

      return {
        weekday,
        on: saved !== undefined,
        from: saved?.from ?? '09:00',
        to: saved?.to ?? '17:00',
      };
    }),
  );
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const update = (weekday: number, change: Partial<Rule>) =>
    setRules((current) => current.map((rule) => (rule.weekday === weekday ? { ...rule, ...change } : rule)));

  return (
    <div className="panel">
      <b>{t('doctor.week')}</b>
      <p className="sub">{t('doctor.weekNote')}</p>

      {branches.length > 1 && (
        <label className="field">
          <span>{t('centre.form.branchName')}</span>
          <select value={branch} onChange={(event) => setBranch(event.target.value)}>
            {branches.map((row) => (
              <option key={row.id} value={row.id}>
                {row.name}
              </option>
            ))}
          </select>
        </label>
      )}

      <div className="week">
        {rules.map((rule) => (
          <div className={rule.on ? 'day-row on' : 'day-row'} key={rule.weekday}>
            <label className="choice">
              <input
                type="checkbox"
                checked={rule.on}
                onChange={(event) => update(rule.weekday, { on: event.target.checked })}
              />
              <span>{t(`schedule.day.${DAYS[rule.weekday]}`)}</span>
            </label>
            <input
              className="clock"
              dir="ltr"
              inputMode="numeric"
              maxLength={5}
              placeholder="09:00"
              pattern="[0-2][0-9]:[0-5][0-9]"
              value={rule.from}
              disabled={!rule.on}
              onChange={(event) => update(rule.weekday, { from: event.target.value })}
            />
            <input
              className="clock"
              dir="ltr"
              inputMode="numeric"
              maxLength={5}
              placeholder="17:00"
              pattern="[0-2][0-9]:[0-5][0-9]"
              value={rule.to}
              disabled={!rule.on}
              onChange={(event) => update(rule.weekday, { to: event.target.value })}
            />
          </div>
        ))}
      </div>

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <button
        className="btn p"
        type="button"
        disabled={busy || rules.every((rule) => !rule.on) || branch === ''}
        onClick={async () => {
          setBusy(true);
          setMessage(null);

          try {
            const answer = await fetch(`/api/proxy/providers/${provider}/doctors/${doctor}/availability`, {
              method: 'PUT',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({
                branch_id: branch,
                days: rules
                  .filter((rule) => rule.on)
                  .map((rule) => ({ weekday: rule.weekday, from: rule.from, to: rule.to })),
              }),
            });
            const body = (await answer.json().catch(() => ({}))) as {
              message?: string;
              reason?: string;
              errors?: Record<string, string[]>;
            };

            if (!answer.ok) {
              const refusal = body.errors?.days?.[0] ?? body.reason ?? '';

              setMessage({
                kind: 'bad',
                text:
                  refusal === 'doctor_has_no_offering_in_that_branch'
                    ? t('doctor.noOffering')
                    : (body.message ?? body.reason ?? t('common.errorBody')),
              });
            } else {
              setMessage({ kind: 'ok', text: t('doctor.saved') });
              router.refresh();
            }
          } catch {
            setMessage({ kind: 'bad', text: t('common.errorBody') });
          }

          setBusy(false);
        }}
      >
        {busy ? t('common.loading') : t('doctor.save')}
      </button>
    </div>
  );
}
