"use client";

import { BranchLine } from "@/components/branch-line";
import { DisplayLinks } from "@/components/display-links";
import { Building2, MapPin, Plus } from "lucide-react";
import { useMemo, useState } from "react";
import { Empty, Modal } from "@/components/ui";
import { MapPin as MapPicker } from "@/components/map-pin";
import { HoursEditor, HoursInherited, seedWeek, type HoursWeek, weekIssue } from "@/components/hours";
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
  // The branch's own week. Null means "not set here", and the centre's week applies.
  hours: HoursWeek | null;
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
  hours: null,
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
  hours: branch.hours ?? null,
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
  const [busy, setBusy] = useState<string | null>(null);
  const [phoneError, setPhoneError] = useState<string | null>(null);
  // The branch whose screen link is open: null means the page is just the list.
  const [displayFor, setDisplayFor] = useState<BranchRow | null>(null);

  const branches = centre?.branches ?? [];

  // The week a branch falls back to. It is the centre's own, and it is the only week a
  // branch without hours can be shown honestly against.
  const centreHours = centre?.hours ?? null;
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
    setBusy("code");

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
      // The branch's own week, sent only when it has one: an untouched form must not
      // write an empty week over the centre's hours.
      hours: draft.hours,
    };

    try {
      if (draft.id === null) {
        await send(`providers/${providerId}/branches`, "POST", body);
        toast("أُضيف الفرع", "الفرع الجديد ظاهر في القائمة الآن.", "success");
      } else {
        await send(`providers/${providerId}/branches/${draft.id}`, "PATCH", body);
        toast("حُفظ الفرع", "تم تحديث بيانات الفرع.", "success");
      }

      setDraft(null);
      reload();
    } catch {
      toast("لم يُحفظ الفرع", "تعذّر حفظ التعديل. تأكد أنك مدير المركز وأن الكود غير مستخدم.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const patch = async (branch: BranchRow, body: Record<string, unknown>, done: [string, string]): Promise<void> => {
    if (providerId === null) return;

    setBusy("patch");
    try {
      await send(`providers/${providerId}/branches/${branch.id}`, "PATCH", body);
      toast(done[0], done[1], "success");
      reload();
    } catch {
      toast("لم يُحفظ التغيير", "تعذّر حفظ التعديل. راجع صلاحيتك في المركز.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter max-w-[880px]">
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex items-baseline gap-3">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">الفروع</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">{branches.length}</span>
        </div>
        {mayWrite ? (
          <button type="button" onClick={() => setDraft(blank())} className="btn btn-primary btn-sm">
            <Plus size={14} />
            إضافة فرع
          </button>
        ) : null}
      </header>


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
        <div>
          {branches.map((branch) => (
            <BranchLine
              key={branch.id}
              branch={branch}
              mayWrite={mayWrite}
              busy={busy === "patch"}
              centreHours={centre?.hours ?? null}
              onEdit={() => setDraft(draftOf(branch))}
              onDisplayLink={() => setDisplayFor(branch)}
              onMakePrimary={() =>
                void patch(branch, { is_primary: true }, ["صار الفرع الرئيسي", "المركز يُعرف بهذا الفرع الآن."])
              }
              onToggle={() =>
                void patch(
                  branch,
                  { status: branch.status === "active" ? "suspended" : "active" },
                  branch.status === "active"
                    ? ["أُوقف الفرع", "يبقى تاريخه ومواعيده، ويختفي من اختيار المريض."]
                    : ["أُعيد تشغيل الفرع", "يظهر للمريض في الاختيار من جديد."],
                )
              }
            />
          ))}
        </div>
      )}

      {/* The screen link belongs to the branch, so it is opened from the branch and
          nowhere else: one press here hands the reception monitor its own link. */}
      {displayFor === null || providerId === null ? null : (
        <DisplayLinks
          providerId={providerId}
          branches={branches}
          only={displayFor}
          onClose={() => setDisplayFor(null)}
        />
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
            <button type="button" disabled={busy === "save"} onClick={() => void save()} className="btn btn-primary btn-sm">
              {busy === "save" ? "جارٍ الحفظ…" : "حفظ الفرع"}
            </button>
          </div>
        }
      >
        {draft === null ? null : (
          <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم الفرع</span>
                <input
                  value={draft.name}
                  onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                  className="input"
                  placeholder="فرع المعادي"
                />
              </label>
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">المدينة</span>
                <input
                  value={draft.city}
                  onChange={(event) => setDraft({ ...draft, city: event.target.value })}
                  className="input"
                  placeholder="القاهرة"
                />
              </label>
            </div>

            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">العنوان</span>
              <input
                value={draft.addressLine}
                onChange={(event) => setDraft({ ...draft, addressLine: event.target.value })}
                className="input"
                placeholder="١٢ شارع ٩، المعادي"
              />
            </label>

            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">الهاتف</span>
                <input
                  value={draft.phone}
                  onChange={(event) => setDraft({ ...draft, phone: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  inputMode="tel"
                  placeholder="01012345678"
                />
                {phoneError === null ? null : <span className="mt-1 block text-[12px] text-[var(--alert)]">{phoneError}</span>}
              </label>
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">كود الفرع</span>
                <input
                  value={draft.code}
                  onChange={(event) => setDraft({ ...draft, code: event.target.value })}
                  className="input text-start"
                  dir="ltr"
                  placeholder="MAADI"
                />
              </label>
            </div>

            {/* The branch's week, as a table: the days down the side, and for each one
                either a pair of times or «مغلق». It used to be a line of text a person
                had to write by hand, which is not a week anybody can keep straight. */}
            <div className="border-t border-[var(--line-soft)] pt-3">
              <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                <span className="text-[12px] font-semibold text-[var(--muted)]">ساعات العمل</span>
                <span className="text-[12px] text-[var(--muted)]">
                  {draft.hours === null ? "الفرع بيستخدم ساعات المركز" : "ساعات خاصة بالفرع"}
                </span>
              </div>

              {draft.hours === null ? (
                <>
                  <HoursInherited
                    week={centreHours}
                    onTakeOver={() => setDraft({ ...draft, hours: seedWeek(centreHours) })}
                  />
                  <p className="mt-2 text-[12px] leading-6 text-[var(--muted)]">
                    {centreHours === null
                      ? "لم يحدّد المركز ساعاته بعد، فالفرع بلا ساعات حتى تحدّدها. «أضف فترة» تمنح الفرع ساعاته الخاصة."
                      : "هذه ساعات المركز، للقراءة فقط. «أضف فترة» تمنح الفرع ساعاته الخاصة، بدءًا من نسخة من ساعات المركز."}
                  </p>
                </>
              ) : (
                <>
                  <HoursEditor
                    week={draft.hours}
                    onChange={(week) => setDraft({ ...draft, hours: weekIssue(week) === null ? week : draft.hours })}
                  />
                  <div className="mt-2 flex flex-wrap items-center gap-3">
                    <button
                      type="button"
                      onClick={() => setDraft({ ...draft, hours: null })}
                      className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                    >
                      ارجع لساعات المركز
                    </button>
                    {weekIssue(draft.hours) === null ? null : (
                      <span className="text-[12px] text-[var(--alert)]">{weekIssue(draft.hours)}</span>
                    )}
                  </div>
                </>
              )}
            </div>

            <div>
              <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                <span className="text-[12px] font-semibold text-[var(--muted)]">الدبوس على الخريطة</span>
                <div className="flex items-center gap-2">
                  <span className="text-[12px] text-[var(--muted)]">
                    {draft.latitude === null ? "لم يوضع بعد" : `${draft.latitude.toFixed(5)}, ${draft.longitude?.toFixed(5)}`}
                  </span>
                  {draft.latitude === null ? null : (
                    <button
                      type="button"
                      onClick={() => setDraft({ ...draft, latitude: null, longitude: null })}
                      className="text-[12px] font-semibold text-[var(--alert)] hover:underline"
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
            </div>

            <div className="flex flex-wrap items-center gap-4 border-t border-[var(--line-soft)] pt-3">
              <label className="inline-flex items-center gap-2 text-[12px] font-semibold text-[var(--ink-soft)]">
                <input
                  type="checkbox"
                  checked={draft.isPrimary}
                  onChange={(event) => setDraft({ ...draft, isPrimary: event.target.checked })}
                />
                هذا هو الفرع الرئيسي
              </label>
              <label className="inline-flex items-center gap-2 text-[12px] font-semibold text-[var(--ink-soft)]">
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
