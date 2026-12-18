import { SignInForm } from '@/components/SignInForm';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';

export default async function SignInPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  return (
    <main className="stack">
      <h1 className="title">{t.signIn}</h1>
      <SignInForm locale={active} labels={t} />
    </main>
  );
}
