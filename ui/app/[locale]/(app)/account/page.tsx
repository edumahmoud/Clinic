import { notFound } from 'next/navigation';
import { translator, isLocale } from '@/lib/i18n';

export default async function AccountPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('settings.title')}</h1>
          <p>{t('settings.notificationsIntro')}</p>
        </div>
      </div>
    </div>
  );
}
