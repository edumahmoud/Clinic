import { redirect } from 'next/navigation';
import { isLocale, type Locale } from '@/lib/i18n';

/** The web entry point is the clinic list; the header carries the brand. */
export default async function HomePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';

  redirect(`/${active}/providers`);
}
