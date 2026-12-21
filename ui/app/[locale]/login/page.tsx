import { notFound, redirect } from 'next/navigation';
import { LoginForm } from '@/components/login-form';
import { api } from '@/lib/api';
import { brandColor, brandName, brandingFor } from '@/lib/branding';
import { isLocale, translator } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

export default async function LoginPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  // A session that still works does not see the door: it goes to the desk.
  try {
    const memberships = await api<{ data: Membership[] }>('/me/memberships');
    if (memberships.data.length > 0) redirect(`/${locale}/visits`);
  } catch {
    // No session, or none that can read memberships: the form is the right screen.
  }

  const t = translator(locale);

  // The door belongs to a centre when one exists: its name, its logo, its colour. Before
  // a centre exists the screen carries the neutral label and no logo.
  const branding = await brandingFor();
  const name = brandName(branding, locale);
  const colour = brandColor(branding);
  const title = name ?? t('app.name');

  return (
    <div className="door" style={colour === null ? undefined : ({ ['--teal' as string]: colour } as Record<string, string>)}>
      <div className="door-card">
        <div className="door-brand">
          {branding?.logo_url == null ? (
            <span className="logo">{title.slice(0, 1)}</span>
          ) : (
            // eslint-disable-next-line @next/next/no-img-element
            <img className="brand-logo" src={branding.logo_url} alt={title} />
          )}
          <b>{title}</b>
          <span>{t('app.tagline')}</span>
        </div>
        <LoginForm locale={locale} />
      </div>
    </div>
  );
}
