"use client";

import { CalendarDays, Clock, Plus, Stethoscope, UserPlus } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { Avatar, EmptyState, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { useCatalogue, useMarketCatalogue } from "@/lib/centre";
import { money } from "@/lib/format";
import { addMember } from "@/lib/team";
import {
  readWeek,
  refusalText,
  saveWeek,
  WEEKDAYS,
  type AvailabilityDay,
  type DoctorWeek,
} from "@/lib/availability";

/**
 * The doctors who work here.
 *
 * The list is the centre's own catalogue: the doctors the API names for this provider,
 * with the speciality the centre filed them under, the licence the platform recorded, how
 * many services each one offers and the lowest price they start from. A doctor is added
 * through the members route - the same route the team screen uses - and their week is read
 * and written through the availability route the app generates its slots from.
 */
export default function DoctorsPage() {
  const { providerId } = useSession();
  const { toast } = useToast();
  const { data, state, forbidden, reload } = useCatalogue(providerId);
  const { specialties, branches } = useMarketCatalogue(providerId);
  const [query, setQuery] = useState("");

  const [adding, setAdding] = useState(false);
  const [busy, setBusy] = useState(false);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [specialty, setSpecialty] = useState("");
  const [syndicate, setSyndicate] = useState("");
  const [branch, setBranch] = useState("");

  const [weekFor, setWeekFor] = useState<{ id: string; name: string } | null>(null);
  const [week, setWeek] = useState<DoctorWeek | null>(null);
  const [weekState, setWeekState] = useState<"idle" | "loading" | "ready" | "error">("idle");
  const [weekBranch, setWeekBranch] = useState("");
  const [duration, setDuration] = useState(30);
  const [days, setDays] = useState<Record<number, AvailabilityDay>>({});

  const needle = query.trim();
  const rows = data.doctors.map((doctor) => {
    const offerings = data.offerings.filter((offering) => offering.doctorId === doctor.id);
    const prices = offerings.map((offering) => offering.priceMinor);
    const services = new Set(offerings.map((offering) => offering.serviceId));
    const branchIds = new Set(offerings.map((offering) => offering.branchId).filter((id): id is string => id !== null));

    return {
      ...doctor,
      services: services.size,
      branches: branchIds.size,
      from: prices.length === 0 ? null : Math.min(...prices),
      currency: offerings[0]?.currency ?? "",
    };
  });
  const shown = needle === "" ? rows : rows.filter((row) => `${row.name} ${row.specialty ?? ""}`.includes(needle));

  const openAdd = () => {
    setName("");
    setEmail("");
    setPhone("");
    setPassword("");
    setSpecialty("");
    setSyndicate("");
    setBranch("");
    setAdding(true);
  };

  const saveDoctor = async () => {
    if (providerId === null) return;

    if (name.trim() === "" || email.trim() === "") {
      toast("ناقص", "اسم الطبيب وبريده مطلوبان.", "warning");

      return;
    }

    if (syndicate.trim() === "") {
      toast("رقم النقابة مطلوب", "بدون رقم النقابة يُضاف العضو دون ملف طبيب، فلا يظهر في هذه القائمة.", "warning");

      return;
    }

    if (password !== "" && password.length < 12) {
      toast("كلمة المرور قصيرة", "كلمة المرور المؤقتة ١٢ حرفًا على الأقل.", "warning");

      return;
    }

    setBusy(true);
    try {
      await addMember(providerId, {
        email: email.trim(),
        name: name.trim(),
        password: password === "" ? undefined : password,
        phone: phone.trim() === "" ? undefined : phone.trim(),
        role: "doctor",
        preset: "doctor",
        specialty_id: specialty === "" ? null : specialty,
        syndicate_number: syndicate.trim(),
        branch_id: branch === "" ? null : branch,
      });
      toast("أُضيف الطبيب", name.trim(), "success");
      setAdding(false);
      reload();
    } catch {
      toast(
        "لم يُضف",
        "رفض الخادم الإضافة: راجع البريد (قد يكون مستخدمًا) ورقم النقابة، ولا تُمنح صلاحية أعلى من صلاحياتك.",
        "warning",
      );
    } finally {
      setBusy(false);
    }
  };

  const openWeek = async (doctor: { id: string; name: string }) => {
    if (providerId === null) return;

    setWeekFor(doctor);
    setWeek(null);
    setWeekState("loading");

    try {
      const read = await readWeek(providerId, doctor.id);

      setWeek(read);
      setDuration(read.durationMinutes);

      const first = read.branches[0];

      setWeekBranch(first?.branchId ?? "");
      setDays(daysOf(first?.days ?? []));
      setWeekState("ready");
    } catch {
      setWeekState("error");
    }
  };

  const pickBranch = (branchId: string) => {
    setWeekBranch(branchId);
    setDays(daysOf(week?.branches.find((one) => one.branchId === branchId)?.days ?? []));
  };

  const toggleDay = (weekday: number) => {
    setDays((current) => {
      const next = { ...current };

      if (next[weekday] === undefined) {
        next[weekday] = { weekday, from: "09:00", to: "17:00", breakFrom: null, breakTo: null };
      } else {
        delete next[weekday];
      }

      return next;
    });
  };

  const editDay = (weekday: number, patch: Partial<AvailabilityDay>) => {
    setDays((current) => {
      const day = current[weekday];

      if (day === undefined) return current;

      return { ...current, [weekday]: { ...day, ...patch } };
    });
  };

  const saveTheWeek = async () => {
    if (providerId === null || weekFor === null || weekBranch === "") return;

    const chosen = Object.values(days).sort((a, b) => a.weekday - b.weekday);

    if (chosen.length === 0) {
      toast("لا أيام", "اختر يومًا واحدًا على الأقل.", "warning");

      return;
    }

    setBusy(true);
    try {
      const saved = await saveWeek(providerId, weekFor.id, weekBranch, duration, chosen);

      setWeek(saved);
      toast("حُفظ الأسبوع", `${weekFor.name} · ${chosen.length} يومًا · المواعيد المتاحة تُولَّد منه`, "success");
    } catch (error) {
      toast("لم يُحفظ الأسبوع", refusalText(error instanceof Error ? error.message : ""), "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الأطباء"
        title="أطباء المركز"
        subtitle="من يعمل هنا، وتخصصه، وأسبوعه الذي تُولَّد منه المواعيد المتاحة."
        actions={
          <div className="flex items-center gap-2">
            {/* Always here, with or without services on the books: a doctor with no
                service cannot be given a week, so the way to add one is never hidden. */}
            <Link href="/app/services" className="btn btn-ghost btn-sm">
              <Plus size={14} />
              إضافة خدمة
            </Link>
            <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
              <UserPlus size={14} />
              أضف طبيبًا
            </button>
          </div>
        }
      />

      <div className="mb-4 panel flex flex-wrap items-center gap-3 p-4">
        <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
          <Stethoscope size={19} />
        </span>
        <div>
          <p className="text-[23px] font-bold leading-none text-[#0b2321]">{rows.length}</p>
          <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">طبيب في المركز</p>
        </div>
        {state === "error" ? (
          <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">
            {forbidden ? "قائمة الأطباء تُعرض لمن يعمل في المركز." : "تعذّر تحميل الأطباء"}
          </span>
        ) : null}
      </div>

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم الطبيب أو تخصصه…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            القائمة
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${shown.length} معروض`}
            </span>
          </h2>
        </ListToolbar>

        {shown.length === 0 && state === "ready" ? (
          <EmptyState
            icon={<Stethoscope size={20} />}
            title="لا أطباء في القائمة"
            body="لم يُرجع كتالوج المركز أي طبيب. أضف طبيبًا برقم نقابته ليظهر هنا ويصبح له ملف."
          />
        ) : (
          <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
            {shown.map((doctor) => (
              <div key={doctor.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="flex items-start gap-3">
                  <Avatar name={doctor.name} color="var(--brand)" size={42} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{doctor.name}</p>
                    <p className="mt-0.5 text-[11.5px] text-[#77837d]">
                      {doctor.services === 0 ? "لا خدمة مسجّلة" : `${doctor.services} خدمة`}
                      {doctor.branches > 0 ? ` · ${doctor.branches} فرع` : ""}
                    </p>
                  </div>
                  {doctor.from === null ? null : (
                    <ToneBadge tone="green">من {money(doctor.from, doctor.currency)}</ToneBadge>
                  )}
                </div>
                <div className="mt-3 flex items-center justify-between gap-2 border-t border-[#eef2ee] pt-2.5">
                  <span className="truncate text-[11px] text-[#8b9690]">
                    {doctor.specialty ?? "بلا تخصص مسجّل"}
                    {doctor.license === null ? "" : ` · ترخيص ${doctor.license}`}
                  </span>
                  <div className="flex shrink-0 gap-1">
                    <button
                      type="button"
                      onClick={() => void openWeek(doctor)}
                      className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]"
                    >
                      <Clock size={13} />
                      أسبوعه
                    </button>
                    <Link
                      href={`/app/schedule?doctor=${doctor.id}`}
                      className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]"
                    >
                      <CalendarDays size={13} />
                      جدوله
                    </Link>
                  </div>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <Modal
        open={adding}
        onClose={() => setAdding(false)}
        title="طبيب جديد"
        subtitle="الاسم والبريد ورقم النقابة: برقم النقابة يُنشأ ملف الطبيب، وبهذا الملف يظهر هنا ويصبح له أسبوع."
        footer={
          <>
            <button type="button" onClick={() => setAdding(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void saveDoctor()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الإضافة…" : "أضف الطبيب"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-name">
                الاسم
              </label>
              <input id="doctor-name" className="input" value={name} onChange={(event) => setName(event.target.value)} />
            </div>
            <div>
              <label className="label" htmlFor="doctor-email">
                البريد
              </label>
              <input
                id="doctor-email"
                dir="ltr"
                className="input"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-phone">
                الهاتف (اختياري)
              </label>
              <input
                id="doctor-phone"
                dir="ltr"
                placeholder="+20…"
                className="input"
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
              />
            </div>
            <div>
              <label className="label" htmlFor="doctor-password">
                كلمة مرور مؤقتة (إن لم يكن له حساب)
              </label>
              <input
                id="doctor-password"
                type="password"
                dir="ltr"
                placeholder="12 حرفًا على الأقل"
                className="input"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-syndicate">
                رقم النقابة
              </label>
              <input
                id="doctor-syndicate"
                dir="ltr"
                className="input"
                value={syndicate}
                onChange={(event) => setSyndicate(event.target.value)}
              />
            </div>
            <div>
              <label className="label" htmlFor="doctor-specialty">
                التخصص
              </label>
              <select
                id="doctor-specialty"
                className="input"
                value={specialty}
                onChange={(event) => setSpecialty(event.target.value)}
              >
                <option value="">بلا تخصص مسجّل</option>
                {specialties.map((one) => (
                  <option key={one.id} value={one.id}>
                    {one.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div>
            <label className="label" htmlFor="doctor-branch">
              الفرع (اختياري)
            </label>
            <select id="doctor-branch" className="input" value={branch} onChange={(event) => setBranch(event.target.value)}>
              <option value="">كل الفروع</option>
              {branches.map((one) => (
                <option key={one.id} value={one.id}>
                  {one.name}
                </option>
              ))}
            </select>
          </div>

          <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[11.5px] leading-5 text-[#66736d]">
            الطبيب يُضاف بعضوية في المركز بصلاحية السجلات الطبية. أسبوعه وخدماته تُضبط بعد الإضافة من زر «أسبوعه»
            ومن شاشة الخدمات والأسعار.
          </p>
        </div>
      </Modal>

      <Modal
        open={weekFor !== null}
        onClose={() => setWeekFor(null)}
        title={weekFor === null ? "أسبوع الطبيب" : `أسبوع ${weekFor.name}`}
        subtitle="الأيام والساعات التي يعمل فيها، ومدة الجلسة. المواعيد المتاحة التي يحجزها المرضى تُولَّد من هذا الأسبوع."
        width="max-w-[720px]"
        footer={
          <>
            <button type="button" onClick={() => setWeekFor(null)} className="btn btn-soft btn-sm">
              إغلاق
            </button>
            <button
              type="button"
              disabled={busy || weekBranch === ""}
              onClick={() => void saveTheWeek()}
              className="btn btn-primary btn-sm"
            >
              {busy ? "جارٍ الحفظ…" : "احفظ الأسبوع"}
            </button>
          </>
        }
      >
        {weekState === "loading" ? (
          <p className="py-8 text-center text-[13px] text-[#8b9690]">جارٍ تحميل الأسبوع…</p>
        ) : weekState === "error" ? (
          <p className="py-8 text-center text-[13px] text-[#a3432c]">تعذّر تحميل أسبوع هذا الطبيب.</p>
        ) : week !== null && week.branches.length === 0 ? (
          <div className="py-6 text-center">
            <p className="text-[13px] font-semibold text-[#0b2321]">الطبيب غير مرتبط بخدمة في أي فرع بعد</p>
            <p className="mx-auto mt-1 max-w-[420px] text-[11.5px] leading-5 text-[#77837d]">
              الأسبوع يُحفظ لكل فرع على حدة، ولا فرع لهذا الطبيب حتى تُسند إليه خدمة في فرع. اربط خدمة به من شاشة
              الخدمات والأسعار ثم عُد إلى هنا.
            </p>
            {/* The way out is a button, always: a sentence that names a screen the person
                then has to find is not a step. */}
            <Link href="/app/services" className="btn btn-primary btn-sm mt-3">
              <Plus size={14} /> أضف خدمة لهذا الطبيب
            </Link>
          </div>
        ) : week === null ? null : (
          <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="label" htmlFor="week-branch">
                  الفرع
                </label>
                <select
                  id="week-branch"
                  className="input"
                  value={weekBranch}
                  onChange={(event) => pickBranch(event.target.value)}
                >
                  {week.branches.map((one) => (
                    <option key={one.branchId} value={one.branchId}>
                      {one.branchName === "" ? "فرع" : one.branchName}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="label" htmlFor="week-duration">
                  مدة الجلسة (دقيقة)
                </label>
                <input
                  id="week-duration"
                  type="number"
                  min={5}
                  max={240}
                  className="input"
                  value={duration}
                  onChange={(event) => setDuration(Number(event.target.value))}
                />
              </div>
            </div>

            <div className="overflow-hidden rounded-2xl border border-[#e6ebe6]">
              <div className="hidden grid-cols-[84px_repeat(4,minmax(0,1fr))] gap-2 border-b border-[#eef2ee] bg-[#fafbf9] px-3 py-1.5 text-[10.5px] font-semibold text-[#8b9690] sm:grid">
                <span>اليوم</span>
                <span>من</span>
                <span>إلى</span>
                <span>استراحة من</span>
                <span>استراحة إلى</span>
              </div>
              {WEEKDAYS.map((label, weekday) => {
                const day = days[weekday];
                const on = day !== undefined;

                return (
                  <div
                    key={label}
                    className={`grid grid-cols-2 items-center gap-2 px-3 py-2 sm:grid-cols-[84px_repeat(4,minmax(0,1fr))] ${
                      weekday === 0 ? "" : "border-t border-[#eef2ee]"
                    }`}
                  >
                    <label className="col-span-2 flex items-center gap-1.5 text-[12px] font-semibold text-[#0b2321] sm:col-span-1">
                      <input type="checkbox" checked={on} onChange={() => toggleDay(weekday)} />
                      {label}
                    </label>
                    {on ? (
                      <>
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} من`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.from}
                          onChange={(event) => editDay(weekday, { from: event.target.value })}
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} إلى`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.to}
                          onChange={(event) => editDay(weekday, { to: event.target.value })}
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} استراحة من`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.breakFrom ?? ""}
                          onChange={(event) =>
                            editDay(weekday, {
                              breakFrom: event.target.value === "" ? null : event.target.value,
                              breakTo: event.target.value === "" ? null : (day.breakTo ?? day.from),
                            })
                          }
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} استراحة إلى`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.breakTo ?? ""}
                          onChange={(event) =>
                            editDay(weekday, {
                              breakTo: event.target.value === "" ? null : event.target.value,
                              breakFrom: event.target.value === "" ? null : (day.breakFrom ?? day.to),
                            })
                          }
                        />
                      </>
                    ) : (
                      <span className="col-span-2 text-[11.5px] text-[#8b9690] sm:col-span-4">لا يعمل</span>
                    )}
                  </div>
                );
              })}
            </div>

            <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[11.5px] leading-5 text-[#66736d]">
              الحفظ يكتب الأسبوع ويولّد المواعيد المتاحة لخدمات هذا الطبيب في هذا الفرع. الاستراحة تحتاج بداية ونهاية،
              وتقع داخل ساعات اليوم.
            </p>
          </div>
        )}
      </Modal>
    </div>
  );
}

/** The week as a map the form can toggle, starting from the days the API answered. */
function daysOf(read: AvailabilityDay[]): Record<number, AvailabilityDay> {
  const map: Record<number, AvailabilityDay> = {};

  for (const day of read) map[day.weekday] = day;

  return map;
}
