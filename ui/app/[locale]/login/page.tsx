import { notFound, redirect } from 'next/navigation';
import { LoginForm } from '@/components/login-form';
import { api } from '@/lib/api';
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

  return (
    <div className="door">
      <div className="door-card">
        <div className="door-brand">
          <span className="logo">{t('app.name').slice(0, 1)}</span>
          <b>{t('app.name')}</b>
          <span>{t('app.tagline')}</span>
        </div>
        <LoginForm locale={locale} />
      </div>
    </div>
  );
}
