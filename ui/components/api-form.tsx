'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

export type FormField = {
  name: string;
  label: string;
  type?: 'text' | 'email' | 'number' | 'textarea' | 'select' | 'choices' | 'checkbox';
  required?: boolean;
  dir?: 'ltr' | 'rtl';
  options?: Array<{ value: string; label: string }>;
  initial?: string;
};

/**
 * One form, one endpoint, and the server's own reason when it refuses.
 *
 * The fields are data, so a screen declares what it collects instead of repeating the
 * same markup; the answer decides the message, and a refusal is shown, never swallowed.
 */
export function ApiForm({
  locale,
  endpoint,
  method = 'POST',
  fields,
  submitLabel,
  successLabel,
  compact = false,
}: {
  locale: Locale;
  endpoint: string;
  method?: 'POST' | 'PATCH';
  fields: FormField[];
  submitLabel: string;
  successLabel: string;
  compact?: boolean;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [values, setValues] = useState<Record<string, string | string[]>>(() => {
    const initial: Record<string, string | string[]> = {};
    for (const field of fields) initial[field.name] = field.type === 'choices' ? [] : (field.initial ?? '');

    return initial;
  });
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const set = (name: string, value: string | string[]) => setValues((current) => ({ ...current, [name]: value }));

  return (
    <form
      className={compact ? 'api-form compact' : 'api-form'}
      onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        setMessage(null);

        const payload: Record<string, unknown> = {};

        for (const field of fields) {
          const value = values[field.name];

          if (field.type === 'choices') {
            if (Array.isArray(value) && value.length > 0) payload[field.name] = value;
            continue;
          }

          if (field.type === 'checkbox') {
            if (value === 'yes') payload[field.name] = true;
            continue;
          }

          const text = typeof value === 'string' ? value.trim() : '';
          if (text === '') continue;
          payload[field.name] = field.type === 'number' ? Number(text) : text;
        }

        try {
          const answer = await fetch(endpoint, {
            method,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
          });
          const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

          if (!answer.ok) {
            setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
          } else {
            setMessage({ kind: 'ok', text: successLabel });
            // The confirmation answers this save, not the next one: it goes away on its
            // own, so the panel does not sit under a green line nobody just earned.
            window.setTimeout(() => setMessage((current) => (current?.kind === 'ok' ? null : current)), 4000);
            router.refresh();
          }
        } catch {
          setMessage({ kind: 'bad', text: t('common.errorBody') });
        }

        setBusy(false);
      }}
    >
      {fields.map((field) => (
        <label key={field.name} className={field.type === 'choices' || field.type === 'textarea' ? 'wide' : undefined}>
          <span>{field.label}</span>

          {field.type === 'select' ? (
            <select value={String(values[field.name] ?? '')} onChange={(event) => set(field.name, event.target.value)} required={field.required}>
              <option value="">—</option>
              {(field.options ?? []).map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          ) : field.type === 'choices' ? (
            <div className="choices">
              {(field.options ?? []).map((option) => {
                const held = Array.isArray(values[field.name]) ? (values[field.name] as string[]) : [];
                const on = held.includes(option.value);

                return (
                  <label key={option.value} className="choice">
                    <input
                      type="checkbox"
                      checked={on}
                      onChange={() =>
                        set(field.name, on ? held.filter((item) => item !== option.value) : [...held, option.value])
                      }
                    />
                    <span>{option.label}</span>
                  </label>
                );
              })}
            </div>
          ) : field.type === 'checkbox' ? (
            <span className="choice">
              <input
                type="checkbox"
                checked={values[field.name] === 'yes'}
                onChange={(event) => set(field.name, event.target.checked ? 'yes' : '')}
              />
              <span>{field.label}</span>
            </span>
          ) : field.type === 'textarea' ? (
            <textarea
              dir={field.dir}
              value={String(values[field.name] ?? '')}
              onChange={(event) => set(field.name, event.target.value)}
              required={field.required}
            />
          ) : (
            <input
              type={field.type ?? 'text'}
              dir={field.dir}
              value={String(values[field.name] ?? '')}
              onChange={(event) => set(field.name, event.target.value)}
              required={field.required}
            />
          )}
        </label>
      ))}

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <button className="btn p" type="submit" disabled={busy}>
        {busy ? t('common.loading') : submitLabel}
      </button>
    </form>
  );
}
