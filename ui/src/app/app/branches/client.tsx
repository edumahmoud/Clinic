"use client";

import { Building2, MapPin, Pencil, Plus, Star } from "lucide-react";
import { useMemo, useState } from "react";
import { Empty, Figures, Modal, PageHeader, ToneBadge } from "@/components/ui";
import { MapPin as MapPicker } from "@/components/map-pin";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { normalisePhone } from "@/lib/phone";
import { send, useCentre, type BranchRow } from "@/lib/centre";
import { canManageStaff } from "@/lib/permissions";

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  suspended: "موقوف",
  closed: "مغلق",
};

/**
 * The week, in the order the centre lives it.
 *
 * The API keeps opening hours as one string per day, `"09:00-17:00"`, so that is what the
 * form writes; a day that is closed has no entry. A midday break needs a second range and
 * the contract does not carry one yet.
 */
const DAYS: { key: string; label: string }[] = [
  { key: "sat", label: "السبت" },
  { key: "sun", label: "الأحد" },
  { key: "mon", label: "الاثنين" },
  { key: "tue", label: "الثلاثاء" },
  { key: "wed", label: "الأربعاء" },
  { key: "thu", label: "الخميس" },
  { key: "fri", label: "الجمعة" },
];

type Hours = Record<string, { open: string; close: string } | null>;

const defaultHours = (): Hours =>
  Object.fromEntries(DAYS.map((day) => [day.key, day.key === "fri" ? null : { open: "09:00", close: "17:00" }]));

const hoursOf = (raw: Record<string, string | null>): Hours => {
  const week: Hours = {};

  for (const day of DAYS) {
    const value = raw[day.key] ?? null;
    const match = value === null ? null : /^(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})$/.exec(value);

    week[day.key] = match === null ? null : { open: match[1], close: match[2] };
  }

  return week;
};

const hoursBody = (week: Hours): Record<string, string | null> =>
  Object.fromEntries(
    DAYS.map((day) => {
      const value = week[day.key];

      return [day.key, value === null || value === undefined ? null : `${value.open}-${value.close}`];
    }),
  );

/** What the add and edit forms hold, in the shape the API takes. */
interface Draft {
  id: string | null;
  name: string;
  code: string;
  city: string;
  phone: string;
  addressLine: string;
  status: string;
  isPrimary: boolean;
  latitude: number | null;
  longitude: number | null;
  hours: Hours;
}

const blank = (): Draft => ({
  id: null,
  name: "",
  code: "",
  city: "",
  phone: "",
  addressLine: "",
  status: "active",
  isPrimary: false,
  latitude: null,
  longitude: null,
  hours: defaultHours(),
});

const draftOf = (branch: BranchRow): Draft => ({
  id: branch.id,
  name: branch.name,
  code: branch.code,
  city: branch.city ?? "",
  phone: branch.phone ?? "",
  addressLine: branch.addressLine ?? "",
  status: branch.status,
  isPrimary: branch.isPrimary,
  latitude: branch.latitude,
  longitude: branch.longitude,
  hours: hoursOf(branch.openingHours),
});

/**
 * The centre's branches, which are the places a patient chooses between.
 *
 * One centre, several places: the console is where they are created and kept, the app is
 * where they are read. Everything here is the API's own contract - `POST
 * providers/{provider}/branches` and `PATCH providers/{provider}/branches/{branch}` - and
 * every write re-reads the list from the server, so the screen never shows a branch the
 * database does not hold. A branch is deactivated rather than deleted: its history, its
 * appointments and the ledger rows that point at it stay where they are.
 */
export default function BranchesPage() {
  const { providerId, profile } = useSession();
  const { toast } = useToast();
  const { centre, state, reload } = useCentre(providerId);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [busy, setBusy] = useState(false);
  const [phoneError, setPhoneError] = useState<string | null>(null);

  const branches = centre?.branches ?? [];
  const mayWrite = profile === null ? false : canManageStaff(profile);

  const active = useMemo(() => branches.filter((branch) => branch.status === "active").length, [branches]);
  const main = useMemo(() => branches.find((branch) => branch.isPrimary) ?? null, [branches]);

  const save = async (): Promise<void> => {
    if (providerId === null || draft === null) return;

    if (draft.name.trim() === "") {
      toast("اسم الفرع مطلوب", "اكتب اسم الفرع كما يراه الفريق والمرضى.", "warning");

      return;
    }

    // The code is the branch's short name in the API: a branch without one gets the code
    // the centre would have typed, made from its own name.
    const code = (draft.code.trim() === "" ? draft.name.trim().slice(0, 12) : draft.code.trim()).toUpperCase();
    const read = normalisePhone(draft.phone);

    if ("error" in read) {
      setPhoneError(read.error);

      return;
    }

    setPhoneError(null);
    setBusy(true);

    const body = {
      code,
      name: draft.name.trim(),
      city: draft.city.trim() === "" ? null : draft.city.trim(),
      address_line: draft.addressLine.trim() === "" ? null : draft.addressLine.trim(),
      phone: read.value === "" ? null : read.value,
      status: draft.status,
      is_primary: draft.isPrimary,
      // Both or neither: the API and the table's own CHECK refuse half a pin.
      latitude: draft.latitude,
      longitude: draft.longitude,
      opening_hours: hoursBody(draft.hours),
    };

    try {
      if (draft.id === null) {
        await send(`providers/${providerId}/branches`, "POST", body);
        toast("أُضيف الفرع", "الفرع الجديد ظاهر في القائمة الآن.", "success");
      } else {
        await send(`providers/${providerId}/branches/${draft.id}`, "PATCH", body);
        toast("حُفظ الفرع", "حدّث الخادم بيانات الفرع.", "success");
      }

      setDraft(null);
      reload();
    } catch {
      toast("لم يُحفظ الفرع", "رفض الخادم التعديل. تأكد أنك مدير المركز وأن الكود غير مستخدم.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const patch = async (branch: BranchRow, body: Record<string, unknown>, done: [string, string]): Promise<void> => {
    if (providerId === null) return;

    setBusy(true);
    try {
      await send(`providers/${providerId}/branches/${branch.id}`, "PATCH", body);
      toast(done[0], done[1], "success");
      reload();
    } catch {
      toast("لم يُحفظ التغيير", "رفض الخادم التعديل. راجع صلاحيتك في المركز.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="العيادة"
        title="الفروع"
        subtitle="أماكن المركز التي يراها المريض ويختار بينها عند الحجز، وعنوان كل فرع ودبوسه على الخريطة."
        actions={
          mayWrite ? (
            <button type="button" onClick={() => setDraft(blank())} className="btn btn-primary btn-sm">
              <Plus size={14} />
              إضافة فرع
            </button>
          ) : null
        }
      />

      <Figures
        items={[
          { label: "الفروع", value: branches.length },
          { label: "النشطة", value: active },
          { label: "الفرع الرئيسي", value: main?.name ?? "لا رئيسي بعد" },
        ]}
      />

      {state === "loading" ? (
        <Empty icon={<Building2 size={13} />} title="جارٍ تحميل الفروع…" />
      ) : branches.length === 0 ? (
        <Empty
          icon={<Building2 size={13} />}
          title="لا فروع بعد. أول فرع هو المكان الذي تُحجز فيه المواعيد."
          action={
            mayWrite ? (
              <button type="button" onClick={() => setDraft(blank())} className="text-[12px] font-semibold text-[var(--brand)] hover:underline">
                إضافة فرع
              </button>
            ) : null
          }
        />
      ) : (
        <div className="panel divide-y divide-[#eef2ee] p-1.5">
          {branches.map((branch) => (
            <div key={branch.id} className="flex flex-wrap items-center gap-3 p-3">
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2 text-[13px] font-bold text-[#0b2321]">
                  {branch.name}
                  {branch.isPrimary ? (
                    <ToneBadge tone="coral">
                      <Star size={10} className="me-1 inline" />
                      الفرع الرئيسي
                    </ToneBadge>
                  ) : null}
                  {branch.status === "active" ? null : (
                    <ToneBadge tone="gray">{STATUS_LABEL[branch.status] ?? branch.status}</ToneBadge>
                  )}
                </p>
                <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-[#8b9690]">
                  {branch.city === null ? null : <span>{branch.city}</span>}
                  {branch.phone === null ? null : (
                    <span dir="ltr" className="truncate">
                      {branch.phone}
                    </span>
                  )}
                  {branch.addressLine === null ? null : <span className="truncate">{branch.addressLine}</span>}
                  {branch.latitude === null ? (
                    <span className="font-semibold text-[#b8791a]">بلا دبوس على الخريطة</span>
                  ) : (
                    <span className="inline-flex items-center gap-1" dir="ltr">
                      <MapPin size={10} />
                      {branch.latitude.toFixed(4)}, {branch.longitude?.toFixed(4)}
                    </span>
                  )}
                </p>
              </div>

              {mayWrite ? (
                <div className="flex shrink-0 flex-wrap items-center gap-1">
                  <button
                    type="button"
                    onClick={() => setDraft(draftOf(branch))}
                    className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[#f4f6f4] hover:text-[var(--brand)]"
                  >
                    <Pencil size={12} />
                    تعديل
                  </button>
                  {branch.isPrimary ? null : (
                    <button
                      type="button"
                      disabled={busy}
                      onClick={() => void patch(branch, { is_primary: true }, ["صار الفرع الرئيسي", "المركز يُعرف بهذا الفرع الآن."])}
                      className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[#f4f6f4] hover:text-[var(--brand)] disabled:opacity-40"
                    >
                      <Star size={12} />
                      اجعله رئيسيًا
                    </button>
                  )}
                  {/* A word, not a cross: nothing on this screen deletes a branch, and an
                      X beside the word reads as the one thing that would. */}
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() =>
                      void patch(
                        branch,
                        { status: branch.status === "active" ? "suspended" : "active" },
                        branch.status === "active"
                          ? ["أُوقف الفرع", "يبقى تاريخه ومواعيده، ويختفي من اختيار المريض."]
                          : ["أُعيد تشغيل الفرع", "يظهر للمريض في الاختيار من جديد."],
                      )
                    }
                    className="inline-flex items-center rounded-lg px-2 py-1 text-[11.5px] font-semibold text-[#5c6a64] hover:bg-[#f4f6f4] hover:text-[var(--brand)] disabled:opacity-40"
                  >
                    {branch.status === "active" ? "إيقاف" : "تشغيل"}
                  </button>
                </div>
              ) : null}
            </div>
          ))}
        </div>
      )}

      <Modal
        open={draft !== null}
        onClose={() => setDraft(null)}
        title={draft?.id === null ? "إضافة فرع" : "تعديل الفرع"}
        subtitle="الاسم والعنوان كما يراهما المريض، والدبوس الذي يفتح عليه الخريطة."
        width="max-w-[640px]"
        footer={
          <div className="flex items-center justify-end gap-2">
            <button type="button" onClick={() => setDraft(null)} className="btn btn-ghost btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void save()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الحفظ…" : "حفظ الفرع"}
            </button>
          </div>
        }
      >
        {draft === null ? null : (
          <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">اسم الفرع</span>
                <input
                  value={draft.name}
                  onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                  className="input"
                  placeholder="فرع المعادي"
                />
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">المدينة</span>
                <input
                  value={draft.city}
                  onChange={(event) => setDraft({ ...draft, city: event.target.value })}
                  className="input"
                  placeholder="القاهرة"
                />
              </label>
            </div>

            <label className="block">
              <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">العنوان</span>
              <input
                value={draft.addressLine}
                onChange={(event) => setDraft({ ...draft, addressLine: event.target.value })}
                className="input"
                placeholder="١٢ شارع ٩، المعادي"
              />
            </label>

            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">الهاتف</span>
                <input
                  value={draft.phone}
                  onChange={(event) => setDraft({ ...draft, phone: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  inputMode="tel"
                  placeholder="01012345678"
                />
                {phoneError === null ? null : <span className="mt-1 block text-[11px] text-[#a3432c]">{phoneError}</span>}
              </label>
              <label className="block">
                <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">كود الفرع</span>
                <input
                  value={draft.code}
                  onChange={(event) => setDraft({ ...draft, code: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  placeholder="MAADI"
                />
              </label>
            </div>

            <div>
              <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">ساعات العمل</span>
              <div className="divide-y divide-[#f2f5f2] rounded-[6px] border border-[#e6ebe6]">
                {DAYS.map((day) => {
                  const value = draft.hours[day.key] ?? null;

                  return (
                    <div key={day.key} className="flex flex-wrap items-center gap-2 px-2.5 py-1.5">
                      <span className="w-[52px] shrink-0 text-[11.5px] font-semibold text-[#5c6a64]">{day.label}</span>
                      {value === null ? (
                        <span className="text-[11.5px] text-[#9aa59f]">مغلق</span>
                      ) : (
                        <>
                          <input
                            type="time"
                            dir="ltr"
                            value={value.open}
                            onChange={(event) =>
                              setDraft({
                                ...draft,
                                hours: { ...draft.hours, [day.key]: { open: event.target.value, close: value.close } },
                              })
                            }
                            className="input h-8 w-[104px] text-[11.5px]"
                          />
                          <span className="text-[11px] text-[#9aa59f]">إلى</span>
                          <input
                            type="time"
                            dir="ltr"
                            value={value.close}
                            onChange={(event) =>
                              setDraft({
                                ...draft,
                                hours: { ...draft.hours, [day.key]: { open: value.open, close: event.target.value } },
                              })
                            }
                            className="input h-8 w-[104px] text-[11.5px]"
                          />
                        </>
                      )}
                      <button
                        type="button"
                        onClick={() =>
                          setDraft({
                            ...draft,
                            hours: {
                              ...draft.hours,
                              [day.key]: value === null ? { open: "09:00", close: "17:00" } : null,
                            },
                          })
                        }
                        className="ms-auto text-[11px] font-semibold text-[#8b9690] hover:text-[var(--brand)]"
                      >
                        {value === null ? "فتح" : "إغلاق"}
                      </button>
                    </div>
                  );
                })}
              </div>
              <span className="mt-1 block text-[10.5px] text-[#9aa59f]">
                اليوم المغلق لا يظهر في الحجز. الاستراحة بين الفترتين لا يدعمها الاتصال الحالي.
              </span>
            </div>

            <div>
              <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                <span className="text-[11.5px] font-semibold text-[#77837d]">الدبوس على الخريطة</span>
                <div className="flex items-center gap-2">
                  <span className="text-[10.5px] text-[#8b9690]">
                    {draft.latitude === null ? "لم يوضع بعد" : `${draft.latitude.toFixed(5)}, ${draft.longitude?.toFixed(5)}`}
                  </span>
                  {draft.latitude === null ? null : (
                    <button
                      type="button"
                      onClick={() => setDraft({ ...draft, latitude: null, longitude: null })}
                      className="text-[10.5px] font-semibold text-[#a3432c] hover:underline"
                    >
                      امسح الدبوس
                    </button>
                  )}
                </div>
              </div>
              <MapPicker
                latitude={draft.latitude}
                longitude={draft.longitude}
                onChange={(latitude, longitude) => setDraft({ ...draft, latitude, longitude })}
              />
              <div className="mt-2 grid gap-3 sm:grid-cols-2">
                <label className="block">
                  <span className="mb-1 block text-[10.5px] text-[#8b9690]">خط العرض</span>
                  <input
                    value={draft.latitude === null ? "" : String(draft.latitude)}
                    onChange={(event) =>
                      setDraft({
                        ...draft,
                        latitude: event.target.value.trim() === "" ? null : Number(event.target.value),
                        longitude: event.target.value.trim() === "" ? null : draft.longitude,
                      })
                    }
                    className="input text-start"
                    dir="ltr"
                    inputMode="decimal"
                    placeholder="30.0444"
                  />
                </label>
                <label className="block">
                  <span className="mb-1 block text-[10.5px] text-[#8b9690]">خط الطول</span>
                  <input
                    value={draft.longitude === null ? "" : String(draft.longitude)}
                    onChange={(event) =>
                      setDraft({
                        ...draft,
                        longitude: event.target.value.trim() === "" ? null : Number(event.target.value),
                        latitude: event.target.value.trim() === "" ? null : draft.latitude,
                      })
                    }
                    className="input text-start"
                    dir="ltr"
                    inputMode="decimal"
                    placeholder="31.2357"
                  />
                </label>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-4 border-t border-[#eef2ee] pt-3">
              <label className="inline-flex items-center gap-2 text-[12px] font-semibold text-[#26332e]">
                <input
                  type="checkbox"
                  checked={draft.isPrimary}
                  onChange={(event) => setDraft({ ...draft, isPrimary: event.target.checked })}
                />
                هذا هو الفرع الرئيسي
              </label>
              <label className="inline-flex items-center gap-2 text-[12px] font-semibold text-[#26332e]">
                الحالة
                <select
                  value={draft.status}
                  onChange={(event) => setDraft({ ...draft, status: event.target.value })}
                  className="input"
                  style={{ width: 130 }}
                >
                  <option value="active">نشط</option>
                  <option value="suspended">موقوف</option>
                  <option value="closed">مغلق</option>
                </select>
              </label>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
