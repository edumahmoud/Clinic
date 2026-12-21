"use client";

import { CalendarRange, Clock3, Pencil } from "lucide-react";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { Avatar, EmptyState, PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue, useDoctorWeek } from "@/lib/centre";

const DAYS = ["الأحد", "الاثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"];

/**
 * The week the clinic published for one doctor.
 *
 * `providers/{provider}/doctors/{doctor}/availability` answers the same rules the slots
 * are generated from: which branch, which weekdays, the window on each, and the break
 * inside it. The screen draws those and nothing else - a day with no rule is a day off,
 * which is what the API means by leaving it out.
 */
export default function SchedulePage() {
  const { providerId } = useSession();
  const { data: catalogue, state: catalogueState } = useCatalogue(providerId);
  const [doctorId, setDoctorId] = useState<string | null>(null);
  // The address names a doctor by the number people read, not by the UUID: the number is
  // resolved against the centre's own catalogue, and a number that is not in it is an
  // answer of its own rather than a quiet fall back to whoever happens to be first.
  const [askedFor, setAskedFor] = useState<string | null>(null);

  useEffect(() => {
    const fromUrl = new URLSearchParams(window.location.search).get("doctor");

    if (fromUrl !== null && fromUrl !== "") {
      setAskedFor(fromUrl);
      setDoctorId(fromUrl);
    }
  }, []);

  const doctors = catalogue.doctors;
  const byReference = useMemo(() => {
    const found = doctors.find((row) => row.reference !== null && String(row.reference) === askedFor);

    return found?.id ?? null;
  }, [doctors, askedFor]);

  const missing = askedFor !== null && catalogueState === "ready" && byReference === null;

  const selected = useMemo(() => {
    if (byReference !== null) return byReference;
    if (missing) return null;
    if (doctorId !== null && doctors.some((doctor) => doctor.id === doctorId)) return doctorId;

    return doctors[0]?.id ?? null;
  }, [byReference, missing, doctorId, doctors]);

  const { data: week, state } = useDoctorWeek(providerId, selected);
  const doctor = doctors.find((row) => row.id === selected);

  // Picking another doctor rewrites the address with that doctor's number, so what is in
  // the bar is what somebody can read back and share.
  const choose = (id: string): void => {
    setDoctorId(id);
    setAskedFor(null);

    const picked = doctors.find((row) => row.id === id);

    if (picked?.reference === null || picked?.reference === undefined) return;

    const url = new URL(window.location.href);
    url.searchParams.set("doctor", String(picked.reference));
    window.history.replaceState(null, "", url.toString());
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الجدول الأسبوعي"
        title="أسبوع الطبيب"
        subtitle="الأيام والساعات التي يعمل فيها كل طبيب، من نفس القواعد التي تُولَّد منها المواعيد."
      />

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {doctors.map((row) => (
          <button
            key={row.id}
            type="button"
            onClick={() => choose(row.id)}
            className={
              row.id === selected
                ? "rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white"
                : "rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
            }
          >
            {row.name}
          </button>
        ))}
        {catalogueState === "ready" && doctors.length === 0 ? (
          <span className="text-[12px] font-semibold text-[#a3432c]">لا أطباء في كتالوج المركز.</span>
        ) : null}
      </div>

      {missing ? (
        <div className="panel p-6 text-center">
          <p className="text-[14px] font-bold text-[#0b2321]">لا طبيب بهذا الرقم</p>
          <p className="mt-1 text-[12px] text-[#77837d]">الرقم في العنوان ليس من أطباء هذا المركز. اختر طبيبًا من القائمة أعلاه.</p>
          <Link href="/app/doctors" className="mt-3 inline-flex text-[12.5px] font-semibold text-[var(--brand)]">
            كل الأطباء
          </Link>
        </div>
      ) : null}

      {doctor === undefined ? null : (
        <div className="panel p-4 sm:p-5">
          <div className="mb-4 flex flex-wrap items-center gap-3">
            <Avatar name={doctor.name} color="var(--brand)" size={40} />
            <div>
              <p className="text-[15px] font-bold text-[#0b2321]">{doctor.name}</p>
              <p className="text-[11.5px] text-[#77837d]">
                {week === null ? "…" : `مدة الزيارة ${week.durationMinutes} دقيقة`}
              </p>
            </div>
            {state === "error" ? (
              <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">تعذّر تحميل الأسبوع</span>
            ) : null}
          </div>

          {week !== null && week.branches.length === 0 ? (
            <EmptyState
              icon={<CalendarRange size={20} />}
              title="لا أسبوع منشور"
              body="لم يُنشر لهذا الطبيب جدول في أي فرع بعد. النشر من تطبيق المركز."
            />
          ) : (
            <div className="space-y-4">
              {(week?.branches ?? []).map((branch) => (
                <div key={branch.branchId} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                  <div className="mb-2.5 flex items-center gap-2">
                    <ToneBadge tone="green" dot>
                      {branch.branchName}
                    </ToneBadge>
                    <span className="text-[11.5px] text-[#8b9690]">{branch.days.length} أيام عمل</span>
                  </div>
                  <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-4 xl:grid-cols-7">
                    {DAYS.map((label, index) => {
                      const day = branch.days.find((row) => row.weekday === index);

                      return (
                        <div
                          key={label}
                          className={
                            day === undefined
                              ? "rounded-xl border border-dashed border-[#e6ebe6] px-2 py-2.5 text-center"
                              : "rounded-xl bg-[var(--brand-soft)] px-2 py-2.5 text-center"
                          }
                        >
                          <p className={`text-[11.5px] font-bold ${day === undefined ? "text-[#a6b1ab]" : "text-[#0b2321]"}`}>
                            {label}
                          </p>
                          {day === undefined ? (
                            <p className="mt-1 text-[10.5px] text-[#a6b1ab]">راحة</p>
                          ) : (
                            <>
                              <p className="mt-1 flex items-center justify-center gap-1 text-[10.5px] font-semibold text-[var(--brand)]">
                                <Clock3 size={10} />
                                {day.from} – {day.to}
                              </p>
                              {day.breakFrom === null ? null : (
                                <p className="mt-0.5 text-[10px] text-[#8b9690]">
                                  راحة {day.breakFrom}–{day.breakTo}
                                </p>
                              )}
                            </>
                          )}
                        </div>
                      );
                    })}
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      <div className="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] px-3 py-2 text-[11.5px] leading-5 text-[#8a6a1f]">
        <span>هذه الشاشة تعرض الأسبوع. تعديله يكتب نفس القواعد التي تُولَّد منها المواعيد.</span>
        <Link href="/app/doctors" className="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 font-semibold text-[var(--brand)]">
          <Pencil size={12} />
          عدّل الأسبوع من شاشة الأطباء
        </Link>
      </div>
    </div>
  );
}
