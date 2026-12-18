import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';
import type { Paginated, Provider } from '@/lib/types';

export default async function ProvidersPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  let providers: Provider[] = [];
  let error: string | null = null;

  try {
    const page = await apiFetch<Paginated<Provider>>('/api/v1/marketplace/providers');
    providers = page.data;
  } catch (caught) {
    error = caught instanceof ApiError ? `API ${caught.status}` : 'Network error';
  }

  return (
    <main className="stack">
      <header className="topbar">
        <Link href={`/${active}`} className="pill">
          ←
        </Link>
        <LocaleSwitch locale={active} />
      </header>
      <h1 className="title">{t.providers}</h1>

      {error !== null ? (
        <p className="card muted" role="alert">
          {error}
        </p>
      ) : providers.length === 0 ? (
        <p className="card muted">—</p>
      ) : (
        <ul className="stack" style={{ listStyle: 'none', padding: 0 }}>
          {providers.map((provider) => (
            <li key={provider.id}>
              <Link className="card stack" href={`/${active}/providers/${provider.id}`} style={{ display: 'block', textDecoration: 'none' }}>
                <strong>{provider.display_name}</strong>
                <span className="pill">{provider.default_currency}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </main>
  );
}
