import { notFound, redirect } from 'next/navigation';
import { OnboardingFlow } from '@/components/onboarding-flow';
import { api } from '@/lib/api';
import { isLocale, translator } from '@/lib/i18n';

type Me = {
  user: {
    name: string;
    email: string | null;
    phone: string | null;
    phone_verified?: boolean;
    password_change_required: boolean;
  };
};

/**
 * The first sign-in, in three steps.
 *
 * The account is held until the number on it answers a code and the password the clinic
 * typed is replaced. Which step is due is read from the account itself, so a link that
 * points at this page after the work is done simply moves on.
 */
export default async function OnboardingPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const me = await api<Me>('/auth/me').catch(() => null);

  if (me === null) redirect(`/${locale}/login`);
  if (!me.user.password_change_required) redirect(`/${locale}/start`);

  const t = translator(locale);
  const phone = me.user.phone ?? '';
  const proved = me.user.phone_verified === true;
  const start = phone === '' || !proved ? 'phone' : 'password';

  return (
    <div className="door">
      <div className="door-card">
        <div className="door-brand">
          <span className="logo">{t('app.name').slice(0, 1)}</span>
          <b>{me.user.name}</b>
          <span>{t('onboarding.tagline')}</span>
        </div>

        <OnboardingFlow locale={locale} start={start} phone={phone} email={me.user.email ?? ''} />
      </div>
    </div>
  );
}
