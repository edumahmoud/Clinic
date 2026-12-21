'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

const CAPABILITIES = ['operations', 'finance', 'collection', 'clinical', 'staff', 'reports'] as const;
const ROLES = ['provider_supervisor', 'doctor', 'booking_employee', 'accountant'] as const;

/**
 * What one member may do, changed on the member alone.
 *
 * The role and the grants are the whole of a person's access, so the panel sends both:
 * the role replaces the old one, and the capability set replaces the old set - an empty
 * set is a real answer and clears it.
 */
export function MemberEdit({
  locale,
  provider,
  membership,
  role,
  capabilities,
}: {
  locale: Locale;
  provider: string;
  membership: string;
  role: string;
  capabilities: string[];
}) {
  const t = translator(locale);
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [nextRole, setNextRole] = useState(role);
  const [held, setHeld] = useState<string[]>(capabilities);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const toggle = (capability: string) =>
    setHeld((current) =>
      current.includes(capability) ? current.filter((item) => item !== capability) : [...current, capability],
    );

  if (!open) {
    return (
      <button className="btn" type="button" onClick={() => setOpen(true)}>
        {t('centre.member.permissions')}
      </button>
    );
  }

  return (
    <div className="member-edit">
      <label className="field">
        <span>{t('centre.form.role')}</span>
        <select value={nextRole} onChange={(event) => setNextRole(event.target.value)}>
          {ROLES.map((value) => (
            <option key={value} value={value}>
              {t(`centre.role.${value}`)}
            </option>
          ))}
        </select>
      </label>

      <div className="choices">
        {CAPABILITIES.map((capability) => (
          <label className="choice" key={capability}>
            <input type="checkbox" checked={held.includes(capability)} onChange={() => toggle(capability)} />
            <span>{t(`centre.capability.${capability}`)}</span>
          </label>
        ))}
      </div>

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <div className="act">
        <button
          className="btn p"
          type="button"
          disabled={busy}
          onClick={async () => {
            setBusy(true);
            setMessage(null);

            try {
              const answer = await fetch(`/api/proxy/providers/${provider}/members/${membership}`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ role: nextRole, capabilities: held }),
              });
              const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

              if (!answer.ok) {
                setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
              } else {
                setMessage({ kind: 'ok', text: t('centre.saved') });
                router.refresh();
              }
            } catch {
              setMessage({ kind: 'bad', text: t('common.errorBody') });
            }

            setBusy(false);
          }}
        >
          {busy ? t('common.loading') : t('common.save')}
        </button>
        <button className="btn" type="button" disabled={busy} onClick={() => setOpen(false)}>
          {t('common.close')}
        </button>
      </div>
    </div>
  );
}

/**
 * What a job may open, decided once for everyone who holds it.
 *
 * The set is written onto every active member in the role in one call; a member whose
 * own grants were adjusted is adjusted again by the next change to the job, which is the
 * meaning of a job-level rule.
 */
export function RolePermissions({ locale, provider }: { locale: Locale; provider: string }) {
  const t = translator(locale);
  const router = useRouter();
  const [role, setRole] = useState('booking_employee');
  const [held, setHeld] = useState<string[]>(['operations', 'finance']);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);

  const toggle = (capability: string) =>
    setHeld((current) =>
      current.includes(capability) ? current.filter((item) => item !== capability) : [...current, capability],
    );

  return (
    <div className="panel">
      <b>{t('centre.role.permissions')}</b>
      <p className="sub">{t('centre.role.permissionsNote')}</p>

      <div className="role-row">
        <label className="field">
          <span>{t('centre.form.role')}</span>
          <select
            value={role}
            onChange={(event) => {
              const value = event.target.value;
              setRole(value);
              setHeld(value === 'doctor' ? ['clinical'] : value === 'accountant' ? ['finance', 'collection'] : ['operations', 'finance']);
              setMessage(null);
            }}
          >
            {ROLES.filter((value) => value !== 'provider_supervisor').map((value) => (
              <option key={value} value={value}>
                {t(`centre.role.${value}`)}
              </option>
            ))}
          </select>
        </label>

        <div className="choices">
          {CAPABILITIES.map((capability) => (
            <label className="choice" key={capability}>
              <input type="checkbox" checked={held.includes(capability)} onChange={() => toggle(capability)} />
              <span>{t(`centre.capability.${capability}`)}</span>
            </label>
          ))}
        </div>
      </div>

      {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}

      <button
        className="btn p"
        type="button"
        disabled={busy}
        onClick={async () => {
          setBusy(true);
          setMessage(null);

          try {
            const answer = await fetch(`/api/proxy/providers/${provider}/roles/${role}/capabilities`, {
              method: 'PUT',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ capabilities: held }),
            });
            const body = (await answer.json().catch(() => ({}))) as { updated?: number; reason?: string; message?: string };

            if (!answer.ok) {
              setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
            } else {
              setMessage({ kind: 'ok', text: t('centre.role.updated', { count: body.updated ?? 0 }) });
              router.refresh();
            }
          } catch {
            setMessage({ kind: 'bad', text: t('common.errorBody') });
          }

          setBusy(false);
        }}
      >
        {busy ? t('common.loading') : t('centre.role.apply')}
      </button>
    </div>
  );
}
