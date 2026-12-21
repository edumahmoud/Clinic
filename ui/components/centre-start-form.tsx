'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { translator, type Locale } from '@/lib/i18n';

/**
 * The centre a new account starts with.
 *
 * The account that finishes its first sign-in has no clinic behind it: this is the one
 * door that makes one, and the person who walks through it becomes its supervisor. The
 * type stays a free name because the data dictionary defines no closed set, so the list
 * here is a shortlist of the usual ones and not a rule the server enforces.
 */
export function CentreStartForm({ locale }: { locale: Locale }) {
  const t = translator(locale);
  const router = useRouter();
  const [type, setType] = useState('clinic');
  const [legalName, setLegalName] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [nameAr, setNameAr] = useState('');
  const [nameEn, setNameEn] = useState('');
  const [colour, setColour] = useState('#2d9189');
  const [logo, setLogo] = useState<File | null>(null);
  const [country, setCountry] = useState('EG');
  const [currency, setCurrency] = useState('EGP');
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  return (
    <form
      className="door-form"
      onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        setFailure(null);

        try {
          const answer = await fetch('/api/proxy/providers', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              provider_type: type,
              legal_name: legalName.trim(),
              display_name: displayName.trim(),
              name_ar: nameAr.trim() === '' ? undefined : nameAr.trim(),
              name_en: nameEn.trim() === '' ? undefined : nameEn.trim(),
              brand_color: colour,
              country_code: country,
              default_currency: currency,
            }),
          });

          const payload = (await answer.json().catch(() => ({}))) as {
            message?: string;
            errors?: Record<string, string[]>;
          };

          if (!answer.ok) {
            const first = payload.errors === undefined ? undefined : Object.values(payload.errors)[0]?.[0];
            setFailure(first ?? payload.message ?? t('start.error'));
            setBusy(false);

            return;
          }

          // The logo belongs to the centre that now exists: it goes up before the screen
          // moves on, and a logo the server refuses does not lose the centre itself.
          const created = (await answer.json().catch(() => ({}))) as { provider?: { id?: string } };
          const id = created.provider?.id;

          if (logo !== null && typeof id === 'string' && id !== '') {
            const form = new FormData();
            form.append('logo', logo);

            await fetch(`/api/proxy/providers/${id}/logo`, { method: 'POST', body: form }).catch(() => null);
          }

          router.replace(`/${locale}/centre/branches`);
          router.refresh();
        } catch {
          setFailure(t('start.error'));
          setBusy(false);
        }
      }}
    >
      <label>
        <span>{t('start.type')}</span>
        <select value={type} onChange={(event) => setType(event.target.value)}>
          <option value="clinic">{t('start.types.clinic')}</option>
          <option value="center">{t('start.types.center')}</option>
          <option value="hospital">{t('start.types.hospital')}</option>
          <option value="lab">{t('start.types.lab')}</option>
        </select>
      </label>

      <label>
        <span>{t('start.legalName')}</span>
        <input required value={legalName} onChange={(event) => setLegalName(event.target.value)} />
      </label>

      <label>
        <span>{t('start.displayName')}</span>
        <input required value={displayName} onChange={(event) => setDisplayName(event.target.value)} />
      </label>

      <div className="door-split">
        <label>
          <span>{t('start.nameAr')}</span>
          <input value={nameAr} onChange={(event) => setNameAr(event.target.value)} />
        </label>
        <label>
          <span>{t('start.nameEn')}</span>
          <input dir="ltr" value={nameEn} onChange={(event) => setNameEn(event.target.value)} />
        </label>
      </div>

      <label>
        <span>{t('start.colour')}</span>
        <span className="colour-row">
          <input type="color" dir="ltr" value={colour} onChange={(event) => setColour(event.target.value)} />
          <b className="ltr num">{colour}</b>
        </span>
      </label>

      {/* The picker is the screen's own, in the screen's own words: a browser's native
          file control speaks the browser's language, not the centre's. */}
      <div className="field">
        <span>{t('start.logo')}</span>
        <label className="file-pick" htmlFor="centre-logo">
          <input
            id="centre-logo"
            className="file-hidden"
            type="file"
            accept="image/png,image/jpeg,image/webp"
            onChange={(event) => setLogo(event.target.files?.[0] ?? null)}
          />
          <span className="btn">{t('start.logoChoose')}</span>
          <span className="file-name ltr">{logo === null ? t('start.logoNone') : logo.name}</span>
        </label>
        <span className="sub">{t('start.logoNote')}</span>
      </div>

      <div className="door-split">
        <label>
          <span>{t('start.country')}</span>
          <input dir="ltr" maxLength={2} value={country} onChange={(event) => setCountry(event.target.value.toUpperCase())} />
        </label>
        <label>
          <span>{t('start.currency')}</span>
          <input dir="ltr" maxLength={3} value={currency} onChange={(event) => setCurrency(event.target.value.toUpperCase())} />
        </label>
      </div>

      {failure !== null && <p className="door-fail" role="alert">{failure}</p>}

      <button className="btn p door-submit" type="submit" disabled={busy}>
        {busy ? t('start.saving') : t('start.submit')}
      </button>
    </form>
  );
}
