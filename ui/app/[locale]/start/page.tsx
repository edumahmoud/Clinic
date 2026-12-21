import { notFound, redirect } from 'next/navigation';
import Link from 'next/link';
import { CentreStartForm } from '@/components/centre-start-form';
import { api } from '@/lib/api';
import { isLocale, translator } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

type Me = {
  user: { name: string; email: string | null; password_change_required: boolean };
};

/**
 * The first screen after the first sign-in, and the only one that can start a centre.
 *
 * An account that has just chosen its password holds no membership, and every other
 * screen of the app is a screen of a clinic: this one names the three things that turn
 * an account into a centre - the centre itself, then its branches and services, then
 * the people - and takes the first step.
 */
export default async function StartPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const me = await api<Me>('/auth/me').catch(() => null);

  if (me === null) redirect(`/${locale}/login`);
  if (me.user.password_change_required) redirect(`/${locale}/onboarding`);

  const memberships = await api<{ data: Membership[] }>('/me/memberships').catch(() => ({ data: [] }));

  if (memberships.data.length > 0) redirect(`/${locale}/visits`);

  // A platform administrator with no centre of their own still has their own screens.
  const platform = await api('/platform/providers?per_page=1')
    .then(() => true)
    .catch(() => false);

  const t = translator(locale);

  return (
    <div className="door">
      <div className="door-card start-card">
        <div className="door-brand">
          <span className="logo">{t('app.name').slice(0, 1)}</span>
          <b>{t('start.title')}</b>
          <span>{t('start.welcome', { name: me.user.name })}</span>
        </div>

        <ol className="start-steps">
          <li className="on">{t('start.step.centre')}</li>
          <li>{t('start.step.branch')}</li>
          <li>{t('start.step.team')}</li>
        </ol>

        <CentreStartForm locale={locale} />

        {platform && (
          <p className="door-note">
            <Link className="rowlink" href={`/${locale}/platform`}>
              {t('nav.platform')}
            </Link>
          </p>
        )}

        <p className="door-note">{t('start.note')}</p>
      </div>
    </div>
  );
}
