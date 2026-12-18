import Link from 'next/link';
import { ApiError, apiFetch } from '@/lib/api';
import { dictionary, isLocale, type Locale } from '@/lib/i18n';
import type { Paginated, Provider } from '@/lib/types';

function initials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0))
    .join('');
}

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
    error = caught instanceof ApiError ? (t.loadError ?? 'error') : (t.loadError ?? 'error');
  }

  return (
    <>
      <aside className="sidebar">
        <h1 className="page-title">{t.providers}</h1>
        <p className="muted">{t.tagline}</p>
        <div className="card stack">
          <p className="muted">{providers.length}</p>
          <span className="pill">{t.providers}</span>
        </div>
      </aside>

      <section className="main">
        {error !== null ? (
          <p className="card error" role="alert">
            {error}
          </p>
        ) : providers.length === 0 ? (
          <p className="card muted">{t.noProviders}</p>
        ) : (
          <ul className="grid">
            {providers.map((provider) => (
              <li key={provider.id}>
                <Link className="card tile stack" href={`/${active}/providers/${provider.id}`}>
                  <span className="row">
                    <span className="avatar" aria-hidden="true">
                      {initials(provider.display_name)}
                    </span>
                    <strong>{provider.display_name}</strong>
                  </span>
                  <span className="row-between">
                    <span className="muted">{provider.provider_type}</span>
                    <span className="pill">{provider.default_currency}</span>
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
