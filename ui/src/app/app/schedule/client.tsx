"use client";

import { CalendarRange, Clock3, Pencil } from "lucide-react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { Avatar, EmptyState, Modal, PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue, useDoctorWeek } from "@/lib/centre";
import { DayGrid } from "@/components/day-grid";
import { useWeekVisits } from "@/lib/visits";
import { shiftDay, todayInBranch } from "@/lib/days";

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
  const { providerId, branchId } = useSession();
  const router = useRouter();
  // Two answers to "what does this doctor's week look like": what is booked, and what the
  // clinic published. The grid answers the first; the published rules answer the second.
  const [mode, setMode] = useState<"bookings" | "published">("bookings");
  const weekStart = todayInBranch();
  const weekRead = useWeekVisits(providerId, weekStart, branchId ?? "");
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
  // Withdrawing the week: a centre that published one must be able to take it back, and
  // the same grant that writes it is the one that withdraws it. What is already booked
  // stays booked; what was on sale stops being on sale.
  const [retiring, setRetiring] = useState(false);
  const [retireNote, setRetireNote] = useState<string | null>(null);
  // Withdrawing a published week is asked in the console's own words, not the browser's:
  // a native confirm cannot be styled, cannot be read in Arabic, and looks like a page
  // error rather than the centre's own decision.
  const [askingRetire, setAskingRetire] = useState(false);

  const retireWeek = async (): Promise<void> => {
    if (selected === null || providerId === null) return;

    setAskingRetire(false);
    setRetiring(true);
    setRetireNote(null);

    const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${selected}/availability`, {
      method: "DELETE",
    }).catch(() => null);

    setRetiring(false);

    if (answer === null || !answer.ok) {
      // The API's own sentence, not a bare failure: the reason is what tells the desk
      // whether to fix a permission or a week.
      const body = answer === null ? null : ((await answer.json().catch(() => null)) as { message?: string } | null);

      setRetireNote(body?.message ?? "تعذّر سحب الأسبوع. حاول مرة أخرى.");

      return;
    }

    setRetireNote("سُحب الأسبوع: لا يُحجز للطبيب وقت جديد، والمواعيد المحجوزة كما هي.");

    // The week the screen shows is read once; re-reading is what makes the change visible.
    window.setTimeout(() => window.location.reload(), 900);
  };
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
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <h1 className="text-[20px] font-semibold text-[var(--ink)]">الجدول الأسبوعي</h1>
        <div className="flex items-center gap-1">
          {[
            { id: "bookings" as const, label: "الحجوزات" },
            { id: "published" as const, label: "الأسبوع المنشور" },
          ].map((entry) => (
            <button
              key={entry.id}
              type="button"
              onClick={() => setMode(entry.id)}
              aria-pressed={mode === entry.id}
              className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold ${
                mode === entry.id ? "bg-[var(--line-soft)] text-[var(--ink)]" : "text-[var(--muted-strong)] hover:bg-[var(--wash)]"
              }`}
            >
              {entry.label}
            </button>
          ))}
        </div>
      </header>

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {doctors.map((row) => (
          <button
            key={row.id}
            type="button"
            onClick={() => choose(row.id)}
            className={
              row.id === selected
                ? "rounded-[4px] bg-[var(--line-soft)] px-2.5 py-1 text-[12px] font-semibold text-[var(--ink)]"
                : "rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:bg-[var(--wash)]"
            }
          >
            {row.name}
          </button>
        ))}
        {catalogueState === "ready" && doctors.length === 0 ? (
          <span className="text-[12px] font-semibold text-[var(--alert)]">لا أطباء في كتالوج المركز.</span>
        ) : null}
      </div>

      {missing ? (
        <div className="panel p-6 text-center">
          <p className="text-[14px] font-bold text-[var(--ink)]">لا طبيب بهذا الرقم</p>
          <p className="mt-1 text-[12px] text-[var(--muted)]">الرقم في العنوان ليس من أطباء هذا المركز. اختر طبيبًا من القائمة أعلاه.</p>
          <Link href="/app/doctors" className="mt-3 inline-flex text-[12px] font-semibold text-[var(--brand)]">
            كل الأطباء
          </Link>
        </div>
      ) : null}

      {mode === "bookings" ? (
        <div className="mt-4">
          <DayGrid
            doctors={doctor === undefined ? [] : [{ id: doctor.id, name: doctor.name }]}
            days={Array.from({ length: 7 }, (_, index) => {
              const key = shiftDay(weekStart, index);
              const label = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { weekday: "short", day: "numeric" }).format(
                new Date(`${key}T12:00:00Z`),
              );

              return { key, label };
            })}
            visits={weekRead.visits.filter((visit) => selected === null || visit.doctorId === selected)}
            timezone="Africa/Cairo"
            now={-1}
            onVisit={() => router.push("/app/appointments")}
          />
        </div>
      ) : null}

      {doctor === undefined || mode === "published" ? null : null}

      {doctor === undefined || mode !== "published" ? null : (
        <div className="panel p-4 sm:p-5">
          <div className="mb-4 flex flex-wrap items-center gap-3">
            <Avatar name={doctor.name} size={40} />
            <div>
              <p className="text-[15px] font-bold text-[var(--ink)]">{doctor.name}</p>
              <p className="text-[12px] text-[var(--muted)]">
                {week === null
                  ? "…"
                  : typeof week.durationMinutes === "number"
                    ? `مدة الزيارة ${week.durationMinutes} دقيقة`
                    : "الأسبوع المنشور" }
              </p>
            </div>
            {state === "error" ? (
              <span className="ms-auto text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل الأسبوع</span>
            ) : (
              <button
                type="button"
                onClick={() => setAskingRetire(true)}
                disabled={retiring || week === null || week.branches.length === 0}
                className="ms-auto rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted-strong)] disabled:opacity-40"
              >
                {retiring ? "جارٍ السحب…" : "سحب الأسبوع"}
              </button>
            )}
          </div>

          {retireNote === null ? null : (
            <p className="mb-3 text-[12px] font-semibold text-[var(--muted-strong)]">{retireNote}</p>
          )}

          {week !== null && week.branches.length === 0 ? (
            <EmptyState
              icon={<CalendarRange size={20} />}
              title="لا أسبوع منشور"
              body="لم يُنشر لهذا الطبيب جدول في أي فرع بعد. النشر من تطبيق المركز."
            />
          ) : (
            <div className="space-y-4">
              {(week?.branches ?? []).map((branch) => (
                <div key={branch.branchId} className="rounded-[4px] border border-[var(--line)] bg-[var(--surface)] p-3.5">
                  <div className="mb-2.5 flex items-center gap-2">
                    <ToneBadge tone="green" dot>
                      {branch.branchName}
                    </ToneBadge>
                    <span className="text-[12px] text-[var(--muted)]">{branch.days.length} أيام عمل</span>
                  </div>
                  <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-4 xl:grid-cols-7">
                    {DAYS.map((label, index) => {
                      const day = branch.days.find((row) => row.weekday === index);

                      return (
                        <div
                          key={label}
                          className={
                            day === undefined
                              ? "rounded-[4px] border border-dashed border-[var(--line-soft)] px-2 py-2.5 text-center"
                              : "rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-2 py-2.5 text-center"
                          }
                        >
                          <p className={`text-[12px] font-bold ${day === undefined ? "text-[var(--muted-light)]" : "text-[var(--ink)]"}`}>
                            {label}
                          </p>
                          {day === undefined ? (
                            <p className="mt-1 text-[12px] text-[var(--muted-light)]">راحة</p>
                          ) : (
                            <>
                              <p className="mt-1 flex items-center justify-center gap-1 text-[12px] tabular-nums text-[var(--muted-strong)]">
                                <Clock3 size={10} />
                                {day.from} – {day.to}
                              </p>
                              {day.breakFrom === null ? null : (
                                <p className="mt-0.5 text-[12px] text-[var(--muted)]">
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

      <Modal
        open={askingRetire}
        onClose={() => setAskingRetire(false)}
        title="سحب الأسبوع"
        subtitle={doctor === undefined ? undefined : `${doctor.name} · ${doctor.specialty}`}
        footer={
          <>
            <button type="button" onClick={() => setAskingRetire(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={retiring} onClick={() => void retireWeek()} className="btn btn-primary btn-sm">
              {retiring ? "جارٍ السحب…" : "اسحب الأسبوع"}
            </button>
          </>
        }
      >
        <p className="text-[13px] leading-6 text-[var(--ink-soft)]">
          سحب الأسبوع يعني ألا يُحجز للطبيب وقت جديد من الآن. المواعيد المحجوزة تبقى كما هي.
        </p>
      </Modal>

      <p className="mt-4">
        <Link
          href="/app/doctors"
          className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--brand)]"
        >
          <Pencil size={11} />
          عدّل الأسبوع من شاشة الأطباء
        </Link>
      </p>
    </div>
  );
}
