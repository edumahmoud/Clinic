import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { SignInForm } from '@/components/SignInForm';
import { SESSION_COOKIE } from '@/lib/api';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';

export default async function SignInPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  // Already signed in: the sign-in screen has nothing to offer, so go to the list.
  const cookieStore = await cookies();

  if (cookieStore.get(SESSION_COOKIE) !== undefined) {
    redirect(`/${active}/providers`);
  }

  return (
    <main className="stack">
      <h1 className="title">{t.signIn}</h1>
      <SignInForm locale={active} labels={t} />
    </main>
  );
}
