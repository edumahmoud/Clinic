"use client";

import {
  AlertCircle,
  ArrowRight,
  CalendarClock,
  CalendarDays,
  CheckCircle2,
  FileHeart,
  Phone,
  RefreshCw,
  ShieldCheck,
  Stethoscope,
  UserX,
  Users,
} from "lucide-react";
import Link from "next/link";
import { Avatar, EmptyState, Figures, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { PhotoView } from "@/components/photo-view";
import { useSession } from "@/components/session";
import { isDoctor } from "@/lib/permissions";
import { STATUS_LABEL } from "@/lib/format";
import { useProviderPatient, type PatientVisit } from "@/lib/visits";
import { FOLLOW_UP_LABEL, FOLLOW_UP_TONE, usePatientFollowUps } from "@/lib/follow-ups";

/** A timestamp written by the API as UTC, printed in the branch's own clock. */
function instantIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: timezone,
  }).format(date);
}

function dayIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", { dateStyle: "full", timeZone: timezone }).format(date);
}

function clockIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", { hour: "numeric", minute: "2-digit", timeZone: timezone }).format(date);
}

const TONE: Record<string, "green" | "amber" | "coral" | "sky" | "violet" | "gray"> = {
  pending_approval: "amber",
  awaiting_payment: "amber",
  confirmed: "sky",
  checked_in: "violet",
  in_progress: "sky",
  completed: "green",
  cancelled: "gray",
  no_show: "coral",
  needs_reschedule: "amber",
};

/**
 * What the call centre decided, which is not what the visit is doing.
 *
 * A booked visit is not a confirmed one: the desk books it, the phone line rings the
 * patient, and only then is it مؤكد or لم يرد or ملغي. The visit's own status carries
 * the day (حاضر، في العيادة، مكتمل), so a row that showed the status where the
 * confirmation belongs claimed a call nobody made.
 */
const CONFIRMATION_LABEL: Record<string, string> = {
  booked: "محجوز",
  confirmed: "مؤكد",
  confirmed_in_person: "مؤكد في المركز",
  not_confirmed: "لم يرد",
  cancelled: "ملغي",
};

const CONFIRMATION_TONE: Record<string, "green" | "amber" | "coral" | "gray"> = {
  booked: "gray",
  confirmed: "green",
  confirmed_in_person: "green",
  not_confirmed: "amber",
  cancelled: "coral",
};

export default function PatientPageClient({ patientId }: { patientId: string }) {
  const { providerId, profile, branchId: sessionBranch } = useSession();
  const { patient, state, error, reload } = useProviderPatient(providerId, patientId, sessionBranch === "" ? null : sessionBranch);
  // The days a doctor asked this patient to come back, read where the desk already is:
  // the call centre works them from the record, not from a queue it has to remember.
  const { followUps } = usePatientFollowUps(providerId, patientId);

  const backLink = (
    <Link href="/app/patients" className="btn btn-ghost">
      <ArrowRight size={15} /> المرضى
    </Link>
  );

  if (state === "loading" || state === "idle") {
    return (
      <div className="page-enter">
        <PageHeader eyebrow="ملف المريض" title="جارٍ فتح ملف المريض…" actions={backLink} />
        <div className="grid gap-4">
          <div className="panel h-[148px] animate-pulse bg-[var(--wash)]" />
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {[0, 1, 2, 3].map((key) => (
              <div key={key} className="panel h-[96px] animate-pulse bg-[var(--wash)]" />
            ))}
          </div>
          <div className="panel h-[260px] animate-pulse bg-[var(--wash)]" />
        </div>
      </div>
    );
  }

  if (state === "error" || patient === null) {
    const forbidden = error === "forbidden";
    const missing = error === "missing";

    return (
      <div className="page-enter">
        <PageHeader eyebrow="ملف المريض" title={forbidden ? "لا صلاحية لعرض هذا الملف" : "ملف المريض"} actions={backLink} />
        <div className="panel">
          <EmptyState
            icon={forbidden ? <ShieldCheck size={20} /> : <AlertCircle size={20} />}
            title={forbidden ? "دورك لا يملك صلاحية قراءة ملفات المرضى" : missing ? "هذا المريض ليس من مرضى المركز" : "تعذّر تحميل ملف المريض"}
            body={
              forbidden
                ? "قراءة ملف المريض تحتاج صلاحية العمليات أو الحجز أو السجل الطبي. اطلب من مدير المركز منحك الصلاحية إن كان عملك يحتاجها."
                : missing
                  ? "الرابط لا يشير إلى مريض له زيارة أو ارتباط موثّق بهذا المركز. تأكد من الرابط أو ابحث عنه في قائمة المرضى."
                  : "تعذّر تحميل بيانات المريض. تحقّق من الاتصال وحاول تاني."
            }
            action={
              missing ? (
                <Link href="/app/patients" className="btn btn-primary">
                  <Users size={15} /> العودة إلى المرضى
                </Link>
              ) : forbidden ? (
                <Link href="/app" className="btn btn-ghost">
                  <ArrowRight size={15} /> الرئيسية
                </Link>
              ) : (
                <button type="button" onClick={reload} className="btn btn-primary">
                  <RefreshCw size={15} /> إعادة المحاولة
                </button>
              )
            }
          />
        </div>
      </div>
    );
  }

  const { stats } = patient;
  const nextVisit = patient.visits.find((visit) => visit.startsAt === stats.nextVisitAt) ?? null;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="ملف المريض"
        title={patient.name}
        subtitle="بيانات المريض التشغيلية وزياراته في هذا المركز. المحتوى السريري يبقى خلف باب الملف الطبي وصلاحياته."
        actions={
          <>
            {backLink}
            <button type="button" onClick={reload} className="btn btn-ghost" aria-label="تحديث">
              <RefreshCw size={15} /> تحديث
            </button>
          </>
        }
      />

      <section className="panel mb-4 overflow-hidden">
        <div className="flex flex-wrap items-center gap-4 p-5">
          {patient.photoUrl === null ? (
            <Avatar name={patient.name} size={64} photoUrl={null} />
          ) : (
            <PhotoView name={patient.name} photoUrl={patient.photoUrl} size={64}>
              <Avatar name={patient.name} size={64} photoUrl={patient.photoUrl} />
            </PhotoView>
          )}
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              {nextVisit ? <span className="badge badge-green">موعد قادم</span> : <span className="badge badge-gray">لا موعد قادم</span>}
              <span className="text-[12px] text-[var(--muted)]">{stats.visits} زيارة في هذا المركز</span>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-[12px] text-[var(--muted)]">
              {patient.phone !== "" ? (
                <a href={`tel:${patient.phone}`} className="inline-flex items-center gap-1.5 font-semibold text-[var(--brand)] hover:underline">
                  <Phone size={13} /> <span dir="ltr">{patient.phone}</span>
                </a>
              ) : (
                <span className="inline-flex items-center gap-1.5 text-[var(--muted)]">
                  <Phone size={13} /> لا رقم مسجّل
                </span>
              )}
              {patient.dateOfBirth !== null ? (
                <span className="inline-flex items-center gap-1.5">
                  <CalendarDays size={13} /> تاريخ الميلاد: <span dir="ltr">{patient.dateOfBirth}</span>
                </span>
              ) : null}
              {patient.since !== null ? (
                <span className="inline-flex items-center gap-1.5">
                  <CheckCircle2 size={13} /> مسجّل منذ {dayIn(patient.since, "Africa/Cairo")}
                </span>
              ) : null}
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {patient.medicalFileAllowed ? (
              <Link href={`/app/patients/${patient.id}/medical-file`} className="btn btn-primary">
                <FileHeart size={15} /> الملف الطبي الممتد
              </Link>
            ) : profile !== null && isDoctor(profile) ? (
              /* Only the clinician is told the clinical file is the treating doctor's.
                 To the desk, the call centre, the accountant or the manager the file is
                 not a door they could ever open, so a locked notice is noise about a
                 thing that does not concern them: absent, not disabled. The rule is the
                 console's own capability check, not a role list written here. */
              <span className="inline-flex items-center gap-2 rounded-xl border border-[var(--line)] bg-[var(--wash)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)]">
                <ShieldCheck size={14} /> الملف الطبي للطبيب المعالج فقط
              </span>
            ) : null}
          </div>
        </div>
      </section>

      <Figures
        items={[
          { label: "زيارات في المركز", value: String(stats.visits) },
          { label: "زيارات مكتملة", value: String(stats.completed) },
          { label: "زيارات فائتة", value: String(stats.noShows), tone: stats.noShows > 0 ? "coral" : undefined },
          {
            label: "الزيارة القادمة",
            value:
              nextVisit === null
                ? "—"
                : `${dayIn(nextVisit.startsAt, nextVisit.timezone)} · ${clockIn(nextVisit.startsAt, nextVisit.timezone)}`,
          },
        ]}
      />

      {/* The day the doctor asked the patient to come back, above the visits: it is the
          next thing the desk acts on, and it sat under a long visit list where nobody
          scrolled to it. A follow-up that became a visit shows the visit it became. */}
      <section className="panel mb-4 p-4 sm:p-5">
        <div className="mb-3 flex items-center justify-between gap-2">
          <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[var(--ink)]">
            <CalendarClock size={17} className="text-[var(--brand)]" /> المتابعة
          </h2>
          <span className="text-[12px] font-semibold text-[var(--muted)]">
            {followUps.length === 0 ? "لا متابعات" : `${followUps.length} متابعة`}
          </span>
        </div>

        {followUps.length === 0 ? (
          <p className="rounded-xl bg-[var(--wash)] px-3 py-3 text-[12px] leading-5 text-[var(--muted)]">
            لم يطلب طبيب متابعة لهذا المريض بعد. الطبيب يحدد يوم المتابعة من الزيارة، والكول سنتر يحوّلها إلى موعد.
          </p>
        ) : (
          <ul className="grid gap-2">
            {followUps.map((one) => (
              <li
                key={one.id}
                className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-xl border border-[var(--line-soft)] px-3 py-2.5"
              >
                <div className="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-0.5">
                  <p className="text-[12.5px] font-semibold tabular-nums text-[var(--ink)]">{dayIn(one.dueOn, "Africa/Cairo")}</p>
                  <p className="text-[12px] text-[var(--muted)]">{one.doctorName === "" ? "طبيب غير محدد" : one.doctorName}</p>
                  {one.note === null || one.note === "" ? null : (
                    <p className="text-[12px] text-[var(--muted-strong)]">{one.note}</p>
                  )}
                  {one.bookedAt === null ? null : (
                    <p className="text-[12px] font-semibold text-[var(--brand)]">
                      الموعد: {dayIn(one.bookedAt, "Africa/Cairo")} · {clockIn(one.bookedAt, "Africa/Cairo")}
                      {one.bookedReference === null || one.bookedReference === "" ? "" : ` · ${one.bookedReference}`}
                    </p>
                  )}
                  {one.cancelReason === null || one.cancelReason === "" ? null : (
                    <p className="text-[12px] text-[var(--muted)]">سبب الإلغاء: {one.cancelReason}</p>
                  )}
                </div>
                <ToneBadge tone={FOLLOW_UP_TONE[one.state]}>{FOLLOW_UP_LABEL[one.state]}</ToneBadge>
              </li>
            ))}
          </ul>
        )}
      </section>
      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-8">
          <div className="mb-4 flex items-center justify-between gap-2">
            <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[var(--ink)]">
              <Stethoscope size={17} className="text-[var(--brand)]" /> سجل الزيارات
            </h2>
            <span className="text-[12px] font-semibold text-[var(--muted)]">{patient.visits.length} زيارة معروضة</span>
          </div>

          {patient.visits.length === 0 ? (
            <EmptyState icon={<CalendarDays size={20} />} title="لا زيارات بعد" body="لم يسجّل هذا المركز أي موعد لهذا المريض حتى الآن." />
          ) : (
            <ol className="relative space-y-3 border-s-2 border-[var(--line-soft)] ps-4">
              {patient.visits.map((visit) => (
                <VisitRow key={visit.id} visit={visit} upcoming={visit.id === nextVisit?.id} />
              ))}
            </ol>
          )}
        </section>

        <aside className="space-y-4 xl:col-span-4">
          <section className="panel p-5">
            <h2 className="text-[14.5px] font-bold text-[var(--ink)]">الموعد القادم</h2>
            {nextVisit === null ? (
              <p className="mt-2 rounded-xl bg-[var(--wash)] px-3 py-3 text-[12px] leading-5 text-[var(--muted)]">
                لا يوجد موعد قادم مسجّل لهذا المريض في المركز. يمكن حجز موعد جديد من شاشة الحجز.
              </p>
            ) : (
              <div className="mt-3 rounded-2xl border border-[var(--brand-soft)] bg-[var(--brand-tint)] p-3.5">
                <p className="text-[13.5px] font-bold text-[var(--ink)]">{dayIn(nextVisit.startsAt, nextVisit.timezone)}</p>
                <p className="mt-1 text-[12px] font-semibold text-[var(--brand)]">{clockIn(nextVisit.startsAt, nextVisit.timezone)}</p>
                <p className="mt-2 text-[12px] leading-5 text-[var(--muted)]">
                  {nextVisit.serviceName === "" ? "خدمة غير محددة" : nextVisit.serviceName}
                  {nextVisit.doctorName === "" ? "" : ` · ${nextVisit.doctorName}`}
                </p>
                {nextVisit.reference !== "" ? (
                  <p className="mt-1 font-mono text-[12px] font-semibold text-[var(--muted)]">{nextVisit.reference}</p>
                ) : null}
              </div>
            )}
            <Link
              href={`/app/book?patient=${patient.id}`}
              className="mt-3 inline-flex items-center gap-1.5 text-[12px] font-medium text-[var(--muted)] transition hover:text-[var(--brand)]"
            >
              <CalendarClock size={14} /> حجز موعد جديد
            </Link>
          </section>

          <p className="mt-4 border-t border-[var(--line-soft)] pt-3 text-[12px] leading-5 text-[var(--muted)]">
            هذه الصفحة تعرض الحضور والمواعيد. التشخيص والملاحظات لا تظهر هنا.
          </p>
        </aside>
      </div>

    </div>
  );
}

function VisitRow({ visit, upcoming }: { visit: PatientVisit; upcoming: boolean }) {
  return (
    <li className="relative border-b border-[var(--line-soft)] py-2 last:border-b-0">
      <span
        className={`absolute -start-[22px] top-4 size-2 rounded-full ${upcoming ? "bg-[var(--brand)]" : "bg-[var(--wash)]"}`}
        aria-hidden
      />
      <div className="flex items-baseline justify-between gap-3">
        <div className="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5">
          <p className="text-[12px] font-semibold text-[var(--ink)]">
            {visit.kind === "followup" ? "متابعة" : visit.serviceName === "" ? "خدمة غير محددة" : visit.serviceName}
          </p>
          <p className="text-[12px] text-[var(--muted)]">{visit.doctorName === "" ? "طبيب غير محدد" : visit.doctorName}</p>
          <p className="text-[12px] text-[var(--muted)]">{dayIn(visit.startsAt, visit.timezone)}</p>
          <p className="text-[12px] font-semibold text-[var(--muted-strong)]">{clockIn(visit.startsAt, visit.timezone)}</p>
          {visit.reference === "" ? null : (
            <p className="font-mono text-[12px] text-[var(--muted)]">{visit.reference}</p>
          )}
          {visit.branchName === "" ? null : <p className="text-[12px] text-[var(--muted)]">{visit.branchName}</p>}
        </div>
        <span className="shrink-0">
          <StatusBadge status={visit.status} confirmation={visit.confirmation} />
        </span>
      </div>
    </li>
  );
}
