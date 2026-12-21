import { notFound, redirect } from 'next/navigation';
import Link from 'next/link';
import { DoctorWeek } from '@/components/doctor-week';
import { DoctorOffering, type ServiceOption } from '@/components/doctor-offering';
import { api } from '@/lib/api';
import { membershipFor } from '@/lib/access';
import { isLocale, translator } from '@/lib/i18n';
import type { Branch } from '@/lib/types';

type Availability = {
  doctor_profile_id: string;
  doctor_name?: string | null;
  branches: Array<{
    branch_id: string;
    branch_name: string;
    days: Array<{ weekday: number; from: string; to: string }>;
  }>;
};

/**
 * One doctor's week, opened from the team list.
 *
 * The clinic sets the days a doctor is in once, on the doctor, and every service that
 * doctor sells takes its bookable slots from that week. The screen is the same read and
 * write the app uses, so what is saved here is exactly what a patient can book.
 */
export default async function DoctorPage({ params }: { params: Promise<{ locale: string; doctor: string }> }) {
  const { locale, doctor } = await params;

  if (!isLocale(locale)) notFound();

  const membership = await membershipFor('staff');

  if (membership === null) redirect(`/${locale}/visits`);

  const provider = membership.provider_id;
  const t = translator(locale);

  const [availability, branches, services] = await Promise.all([
    api<Availability>(`/providers/${provider}/doctors/${doctor}/availability`).catch(() => null),
    api<{ data: Branch[] }>(`/providers/${provider}/branches`).catch(() => ({ data: [] })),
    api<{ services: Array<{ id: string; name_ar: string; name_en: string; default_duration_minutes: number }> }>(
      `/providers/${provider}/services`,
    ).catch(() => ({ services: [] })),
  ]);

  if (availability === null) notFound();

  const openBranch = availability.branches[0];
  const initialDays = openBranch?.days ?? [];

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('doctor.title')}</h1>
          <p>{availability.doctor_name ?? t('doctor.subtitle')}</p>
        </div>
        <div className="r">
          <Link className="pill" href={`/${locale}/centre/team`}>
            {t('doctor.back')}
          </Link>
        </div>
      </div>

      {/* A doctor with no priced service in the branch has no week to publish, so the
          step that gives them one is here, before the week, and not in another tab. */}
      {availability.branches.length === 0 && (
        <DoctorOffering
          locale={locale}
          provider={provider}
          doctor={doctor}
          branch={branches.data[0]?.id ?? ''}
          currency="EGP"
          services={services.services.map((row): ServiceOption => ({
            id: row.id,
            name: locale === 'ar' ? row.name_ar : row.name_en,
            duration: row.default_duration_minutes,
          }))}
        />
      )}

      <DoctorWeek
        locale={locale}
        provider={provider}
        doctor={doctor}
        branches={branches.data.map((row) => ({ id: row.id ?? '', name: row.name ?? '' })).filter((row) => row.id !== '')}
        initialBranch={openBranch?.branch_id ?? branches.data[0]?.id ?? ''}
        initialDays={initialDays}
      />
    </div>
  );
}
