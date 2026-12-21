'use client';

import Link from 'next/link';
import { useEffect, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import { translator, type Locale } from '@/lib/i18n';

const CAPABILITIES = ['operations', 'finance', 'collection', 'clinical', 'staff', 'reports'] as const;
const ROLES = ['provider_supervisor', 'doctor', 'booking_employee', 'accountant'] as const;

/**
 * Everything the clinic does to one member, behind one button.
 *
 * A row that carries three stacked buttons per person is a wall of controls, not a list
 * of people: the status is a badge beside the name, and the actions live in a menu that
 * opens on demand, closes on Escape or a click outside, and reads the same at 390 as it
 * does on a desk.
 */
export function MemberMenu({
  locale,
  provider,
  membership,
  status,
  role,
  capabilities,
  doctorHref,
}: {
  locale: Locale;
  provider: string;
  membership: string;
  status: string;
  role: string;
  capabilities: string[];
  doctorHref: string | null;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [panel, setPanel] = useState<'none' | 'permissions'>('none');
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ kind: 'ok' | 'bad'; text: string } | null>(null);
  const [temporary, setTemporary] = useState<string | null>(null);
  const [nextRole, setNextRole] = useState(role);
  const [held, setHeld] = useState<string[]>(capabilities);
  const box = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!open) return;

    const away = (event: MouseEvent): void => {
      if (box.current !== null && !box.current.contains(event.target as Node)) setOpen(false);
    };
    const escape = (event: KeyboardEvent): void => {
      if (event.key === 'Escape') setOpen(false);
    };

    document.addEventListener('mousedown', away);
    document.addEventListener('keydown', escape);

    return () => {
      document.removeEventListener('mousedown', away);
      document.removeEventListener('keydown', escape);
    };
  }, [open]);

  const call = async (action: string): Promise<void> => {
    setBusy(action);
    setMessage(null);
    setTemporary(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${provider}/members/${membership}/${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
      const body = (await answer.json().catch(() => ({}))) as { temporary_password?: string; message?: string; reason?: string };

      if (!answer.ok) {
        setMessage({ kind: 'bad', text: body.message ?? body.reason ?? t('common.errorBody') });
      } else if (typeof body.temporary_password === 'string') {
        setTemporary(body.temporary_password);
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

  const savePermissions = async (): Promise<void> => {
    setBusy('permissions');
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
        setPanel('none');
        router.refresh();
      }
    } catch {
      setMessage({ kind: 'bad', text: t('common.errorBody') });
    }

    setBusy(null);
  };

  const toggle = (capability: string) =>
    setHeld((current) =>
      current.includes(capability) ? current.filter((item) => item !== capability) : [...current, capability],
    );

  return (
    <div className="kebab-wrap" ref={box}>
      <button
        className="kebab"
        type="button"
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={t('centre.member.actions')}
        onClick={() => setOpen((current) => !current)}
      >
        <span aria-hidden="true">⋯</span>
      </button>

      {open && (
        <div className="menu-pop" role="menu">
          {panel === 'none' ? (
            <>
              <button
                type="button"
                role="menuitem"
                disabled={busy !== null}
                onClick={() => void call(status === 'active' ? 'suspend' : 'activate')}
              >
                {status === 'active' ? t('centre.member.suspend') : t('centre.member.activate')}
              </button>
              <button type="button" role="menuitem" disabled={busy !== null} onClick={() => void call('reset-password')}>
                {t('centre.member.reset')}
              </button>
              <button
                type="button"
                role="menuitem"
                onClick={() => {
                  setPanel('permissions');
                  setMessage(null);
                }}
              >
                {t('centre.member.permissions')}
              </button>
              {doctorHref !== null && (
                <Link role="menuitem" href={doctorHref} onClick={() => setOpen(false)}>
                  {t('centre.member.days')}
                </Link>
              )}
            </>
          ) : (
            <div className="menu-form">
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

              <div className="act">
                <button className="btn p" type="button" disabled={busy !== null} onClick={() => void savePermissions()}>
                  {busy === 'permissions' ? t('common.loading') : t('common.save')}
                </button>
                <button className="btn" type="button" onClick={() => setPanel('none')}>
                  {t('common.cancel')}
                </button>
              </div>
            </div>
          )}

          {temporary !== null && (
            <p className="form-ok">
              {t('centre.member.temporary')} <b className="ltr num">{temporary}</b> — {t('centre.member.temporaryOnce')}
            </p>
          )}
          {message !== null && <p className={message.kind === 'ok' ? 'form-ok' : 'form-bad'}>{message.text}</p>}
        </div>
      )}
    </div>
  );
}
