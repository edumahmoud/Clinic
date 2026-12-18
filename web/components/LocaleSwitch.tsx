'use client';

import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { otherLocale, type Locale } from '@/lib/i18n';

/**
 * Switches the locale by rewriting the first path segment, so the reader stays on
 * the screen they were reading.
 */
export function LocaleSwitch({ locale }: { locale: Locale }) {
  const pathname = usePathname();
  const target = otherLocale(locale);
  const segments = pathname.split('/');
  segments[1] = target;
  const href = segments.join('/') === '' ? `/${target}` : segments.join('/');

  return (
    <nav className="topbar">
      <Link href={href} className="pill" aria-label={target === 'ar' ? 'العربية' : 'English'}>
        {target === 'ar' ? 'عربي' : 'EN'}
      </Link>
    </nav>
  );
}
