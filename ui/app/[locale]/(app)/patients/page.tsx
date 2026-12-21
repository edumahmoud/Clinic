import { notFound } from 'next/navigation';
import { ApiForm } from '@/components/api-form';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import { isLocale, translator } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

type Patient = {
  patient_id: string;
  display_name: string;
  phone: string | null;
  appointment_count: number;
};

type PatientPage = {
  data: Patient[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
};

export default async function PatientsPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ q?: string }>;
}) {
  const { locale } = await params;
  const { q } = await searchParams;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let page: PatientPage;
  let providerId = '';

  try {
    const memberships = await api<{ data: Membership[] }>('/me/memberships');
    const provider = memberships.data.find((membership) => capabilitiesOf(membership).includes('operations'));
    providerId = provider?.provider_id ?? '';

    if (provider === undefined) {
      return (
        <div className="page">
          <ErrorPanel locale={locale} forbidden />
        </div>
      );
    }

    // The search is the server's: the term goes to the API, which matches the name or
    // either phone the clinic holds. Nothing is filtered in the browser.
    const query = q === undefined || q.trim() === '' ? '' : `&q=${encodeURIComponent(q.trim())}`;
    page = await api<PatientPage>(`/providers/${provider.provider_id}/patients?per_page=100${query}`);
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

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
          <h1>{t('patients.title')}</h1>
          <p>{t('patients.subtitle')}</p>
        </div>
        <div className="r">
          <form action={`/${locale}/patients`} method="get">
            <input
              className="search"
              type="search"
              name="q"
              defaultValue={q ?? ''}
              placeholder={t('patients.search')}
              aria-label={t('patients.search')}
            />
          </form>
        </div>
      </div>

      <div className="card">
        <div className="hd" style={{ gridTemplateColumns: '1.6fr 1fr 120px' }}>
          <span>{t('patients.columns.name')}</span>
          <span>{t('patients.columns.phone')}</span>
          <span>{t('patients.columns.visits')}</span>
        </div>

        {page.data.length === 0 && (
          <div className="rw" style={{ gridTemplateColumns: '1fr', height: 'auto', padding: '18px 20px' }}>
            <span className="none">{t('patients.empty')}</span>
          </div>
        )}

        {page.data.map((patient) => (
          <div className="rw" key={patient.patient_id} style={{ gridTemplateColumns: '1.6fr 1fr 120px' }}>
            <div className="pt">
              <span className="av">{patient.display_name.slice(0, 1)}</span>
              <div>
                <b>{patient.display_name}</b>
              </div>
            </div>
            <span className="dr ltr">{patient.phone ?? '—'}</span>
            <span className="num">{patient.appointment_count}</span>
          </div>
        ))}

        <div className="ft">
          <span>{t('patients.footer.showing', { shown: page.data.length, total: page.meta.total })}</span>
        </div>
      </div>

      <div className="panel">
        <b>{t('patients.add.title')}</b>
        <p className="sub">{t('patients.add.intro')}</p>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${providerId}/patients`}
          fields={[
            { name: 'display_name', label: t('patients.add.name'), required: true },
            { name: 'phone', label: t('patients.add.phone'), dir: 'ltr' },
            { name: 'date_of_birth', label: t('patients.add.birth'), dir: 'ltr' },
            { name: 'email', label: t('patients.add.email'), type: 'email', dir: 'ltr' },
          ]}
          submitLabel={t('patients.add.submit')}
          successLabel={t('centre.saved')}
        />
      </div>

      <div className="panel">
        <b>{t('patients.link.title')}</b>
        <p className="sub">{t('patients.link.intro')}</p>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${providerId}/patients/link`}
          fields={[
            { name: 'phone', label: t('patients.add.phone'), dir: 'ltr', required: true },
            { name: 'confirmed', label: t('patients.link.confirm'), type: 'checkbox' },
          ]}
          submitLabel={t('patients.link.submit')}
          successLabel={t('centre.saved')}
        />
      </div>
    </div>
  );
}
