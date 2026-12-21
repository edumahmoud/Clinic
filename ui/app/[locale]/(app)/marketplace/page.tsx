import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { nounCount } from '@/lib/format';
import { isLocale, translator } from '@/lib/i18n';
import { orRaw } from '@/lib/labels';
import type { MarketProvider, MarketProviderPage } from '@/lib/types';

/**
 * The marketplace, as the person booking sees it: the clinics that are open now.
 *
 * A suspended or closed clinic is not a greyed row here - the API does not send it at
 * all - so what is drawn is what can actually be booked, and an empty answer says so.
 */
export default async function MarketplacePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let page: MarketProviderPage | null = null;
  let forbidden = false;

  try {
    page = await api<MarketProviderPage>('/marketplace/providers?per_page=50');
  } catch (error) {
    forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);
  }

  if (page === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('market.title')}</h1>
          <p>{t('market.intro')}</p>
        </div>
        <div className="r">
          <span className="pill">
            {nounCount(t, locale, page.meta.total, 'market.centre')}
          </span>
        </div>
      </div>

      {page.data.length === 0 && <div className="card"><div className="empty">{t('market.empty')}</div></div>}

      <div className="mkt">
        {page.data.map((provider: MarketProvider) => (
          <div className="mk" key={provider.id}>
            <div className="top">
              <span className="logo">{provider.display_name.slice(0, 1)}</span>
              <div>
                <b>{provider.display_name}</b>
                <span>
                  {orRaw(t, `platform.type.${provider.provider_type}`, provider.provider_type)}
                  {' · '}
                  {nounCount(t, locale, provider.branches.length, 'market.branches')}
                </span>
              </div>
            </div>

            <div className="meta">
              <span>
                {t('market.address')}: {provider.address ?? t('market.noAddress')}
              </span>
              <span>
                {t('market.phone')}: <b className="ltr">{provider.phone ?? t('market.noPhone')}</b>
              </span>
            </div>

            <Link className="go" href={`/${locale}/marketplace/${provider.id}`}>
              {t('market.open')}
            </Link>
          </div>
        ))}
      </div>
    </div>
  );
}
