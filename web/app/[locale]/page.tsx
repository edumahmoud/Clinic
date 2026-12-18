import Link from 'next/link';
import { hasSession } from '@/lib/api';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';

export default async function HomePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);
  const signedIn = await hasSession();

  return (
    <main className="stack">
      <div className="locale-switch">
        <Link href={`/${active === 'ar' ? 'en' : 'ar'}`}>{active === 'ar' ? 'EN' : 'عربي'}</Link>
      </div>
      <h1 className="title">{t.brand}</h1>
      <p className="muted">{t.tagline}</p>
      <div className="card stack">
        {signedIn ? (
          <Link className="button" href={`/${active}/providers`}>
            {t.providers}
          </Link>
        ) : (
          <Link className="button" href={`/${active}/sign-in`}>
            {t.signIn}
          </Link>
        )}
      </div>
    </main>
  );
}
