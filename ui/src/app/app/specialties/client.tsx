"use client";

import { Pencil, Plus, Stethoscope, Trash2 } from "lucide-react";
import { useCallback, useEffect, useState } from "react";
import { EmptyState, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send } from "@/lib/centre";
import { canManageServices } from "@/lib/permissions";
import { refusalMessage } from "@/lib/validation";

interface Specialty {
  id: string;
  name: string;
  sortOrder: number;
  isActive: boolean;
  doctorsCount: number;
}

/**
 * The clinic's speciality list, managed in full.
 *
 * A doctor is filed under one of these names and a patient reads that name beside them,
 * so the list is the centre's own data: it is read here, added, renamed, switched off and
 * removed. A name that has doctors filed under it is not deleted - the API answers with
 * the count and offers the switch instead - because a doctor whose speciality vanished is
 * a doctor the patient app cannot place. Every write refreshes the list from the server,
 * so the screen never shows a row the database does not hold.
 */
export default function SpecialtiesPage() {
  const { providerId, profile } = useSession();
  const { toast } = useToast();
  const [rows, setRows] = useState<Specialty[]>([]);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "error">("idle");
  const [forbidden, setForbidden] = useState(false);
  const [query, setQuery] = useState("");

  const [name, setName] = useState("");
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  const [editing, setEditing] = useState<Specialty | null>(null);
  const [editName, setEditName] = useState("");
  const [editBusy, setEditBusy] = useState(false);
  const [editFailure, setEditFailure] = useState<string | null>(null);

  const [removing, setRemoving] = useState<Specialty | null>(null);
  const [removeBusy, setRemoveBusy] = useState(false);
  const [removeFailure, setRemoveFailure] = useState<string | null>(null);

  const canWrite = profile !== null && canManageServices(profile);

  const load = useCallback(async (): Promise<void> => {
    if (providerId === null) return;

    setState("loading");

    try {
      const body = await fetch(`/api/proxy/providers/${providerId}/specialties`, { cache: "no-store" });

      if (!body.ok) {
        setForbidden(body.status === 403);
        setState("error");

        return;
      }

      const payload = (await body.json()) as {
        data?: { id: string; name: string; sort_order: number; is_active: boolean; doctors_count: number }[];
      };

      setRows(
        (payload.data ?? []).map((row) => ({
          id: row.id,
          name: row.name,
          sortOrder: row.sort_order,
          isActive: row.is_active,
          doctorsCount: row.doctors_count,
        })),
      );
      setForbidden(false);
      setState("ready");
    } catch {
      setState("error");
    }
  }, [providerId]);

  useEffect(() => {
    void load();
  }, [load]);

  const add = async (event: React.FormEvent): Promise<void> => {
    event.preventDefault();

    if (providerId === null) return;

    const clean = name.trim();

    if (clean.length < 2) {
      setFailure("اكتب اسم التخصص، حرفين على الأقل.");

      return;
    }

    setBusy(true);
    setFailure(null);

    try {
      await send(`providers/${providerId}/specialties`, "POST", { name: clean });
      toast("أُضيف التخصص", clean, "success");
      setName("");
      await load();
    } catch (error) {
      setFailure(refusalMessage(error) ?? "لم يُضف التخصص. حاول مرة أخرى.");
    } finally {
      setBusy(false);
    }
  };

  const saveEdit = async (): Promise<void> => {
    if (providerId === null || editing === null) return;

    const clean = editName.trim();

    if (clean.length < 2) {
      setEditFailure("اكتب اسم التخصص، حرفين على الأقل.");

      return;
    }

    setEditBusy(true);
    setEditFailure(null);

    try {
      await send(`providers/${providerId}/specialties/${editing.id}`, "PATCH", { name: clean });
      toast("حُفظ الاسم", clean, "success");
      setEditing(null);
      await load();
    } catch (error) {
      setEditFailure(refusalMessage(error) ?? "لم يُحفظ الاسم. حاول مرة أخرى.");
    } finally {
      setEditBusy(false);
    }
  };

  const toggle = async (row: Specialty): Promise<void> => {
    if (providerId === null) return;

    try {
      await send(`providers/${providerId}/specialties/${row.id}`, "PATCH", { is_active: !row.isActive });
      toast(row.isActive ? "أُوقف التخصص" : "أُعيد تفعيل التخصص", row.name, "success");
      await load();
    } catch (error) {
      toast("لم يتغيّر", refusalMessage(error) ?? "رفض الخادم التغيير.", "warning");
    }
  };

  const remove = async (): Promise<void> => {
    if (providerId === null || removing === null) return;

    setRemoveBusy(true);
    setRemoveFailure(null);

    try {
      await send(`providers/${providerId}/specialties/${removing.id}`, "DELETE");
      toast("حُذف التخصص", removing.name, "success");
      setRemoving(null);
      await load();
    } catch (error) {
      setRemoveFailure(refusalMessage(error) ?? "لم يُحذف التخصص. حاول مرة أخرى.");
    } finally {
      setRemoveBusy(false);
    }
  };

  const needle = query.trim();
  const shown = needle === "" ? rows : rows.filter((row) => row.name.includes(needle));
  const active = rows.filter((row) => row.isActive).length;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="العيادة"
        title="التخصصات الطبية"
        subtitle="القائمة التي يُفهرَس تحتها أطباء المركز، ويقرأها المريض بجانب اسم الطبيب. توقيف تخصص يخفيه من الاختيار ويُبقي أطباءه، والحذف لا يمر إلا إذا لم يكن تحته أحد."
      />

      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <div className="panel p-4">
          <p className="text-[11.5px] font-semibold text-[#77837d]">كل التخصصات</p>
          <p className="mt-1 text-[23px] font-bold leading-none text-[#0b2321]">{rows.length}</p>
        </div>
        <div className="panel p-4">
          <p className="text-[11.5px] font-semibold text-[#77837d]">المفعّلة</p>
          <p className="mt-1 text-[23px] font-bold leading-none text-[#0b2321]">{active}</p>
        </div>
        <div className="panel p-4">
          <p className="text-[11.5px] font-semibold text-[#77837d]">أطباء مصنّفون</p>
          <p className="mt-1 text-[23px] font-bold leading-none text-[#0b2321]">
            {rows.reduce((sum, row) => sum + row.doctorsCount, 0)}
          </p>
        </div>
      </div>

      {canWrite ? (
        <form onSubmit={(event) => void add(event)} className="panel mb-4 flex flex-wrap items-end gap-3 p-4">
          <div className="min-w-[200px] flex-1">
            <label className="label" htmlFor="specialty-name">
              تخصص جديد
            </label>
            <input
              id="specialty-name"
              className="input"
              placeholder="مثال: تقويم الأسنان"
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          </div>
          <button type="submit" className="btn btn-primary" disabled={busy}>
            <Plus size={15} />
            {busy ? "جارٍ الإضافة…" : "أضف التخصص"}
          </button>
          {failure === null ? null : (
            <p className="w-full rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[12px] text-[#a3432c]" role="alert">
              {failure}
            </p>
          )}
        </form>
      ) : (
        <p className="panel mb-4 px-4 py-3 text-[12.5px] text-[#8a6a1f]">
          عرض فقط: إدارة التخصصات تحتاج صلاحية إدارة الخدمات.
        </p>
      )}

      <ListToolbar>
        <SearchInput value={query} onChange={setQuery} placeholder="ابحث باسم التخصص…" />
      </ListToolbar>

      {state === "loading" ? (
        <p className="panel py-10 text-center text-[13px] text-[#8b9690]">جارٍ التحميل…</p>
      ) : state === "error" ? (
        <div className="panel">
          <EmptyState
            icon={<Stethoscope size={22} />}
            title={forbidden ? "هذه القائمة لمدير المركز" : "تعذّر تحميل التخصصات"}
            body={forbidden ? "صلاحية إدارة الفريق هي التي تفتح هذه الصفحة." : "أعد المحاولة بعد لحظات."}
            action={
              <button type="button" onClick={() => void load()} className="btn btn-soft btn-sm">
                أعد المحاولة
              </button>
            }
          />
        </div>
      ) : shown.length === 0 ? (
        <div className="panel">
          <EmptyState
            icon={<Stethoscope size={22} />}
            title={rows.length === 0 ? "لا تخصصات بعد" : "لا نتائج"}
            body={
              rows.length === 0
                ? "أضف أول تخصص لتتمكن من تصنيف الأطباء تحته، ويظهر للمريض في التطبيق."
                : "لا تخصص بهذا الاسم. جرّب كلمة أخرى."
            }
          />
        </div>
      ) : (
        <div className="panel divide-y divide-[#eef2ee] p-1.5">
          {shown.map((row) => (
            <div key={row.id} className="flex flex-wrap items-center gap-3 p-3">
              <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <Stethoscope size={16} />
              </span>
              <div className="min-w-0 flex-1">
                <p className="flex items-center gap-2 text-[13px] font-bold text-[#0b2321]">
                  {row.name}
                  {row.isActive ? null : <ToneBadge tone="amber">موقوف</ToneBadge>}
                </p>
                <p className="mt-0.5 text-[11px] text-[#8b9690]">
                  {row.doctorsCount === 0 ? "لا أطباء تحته" : `${row.doctorsCount} طبيب`}
                </p>
              </div>
              {canWrite ? (
                <div className="flex shrink-0 items-center gap-1.5">
                  <button
                    type="button"
                    onClick={() => void toggle(row)}
                    className="btn btn-soft btn-sm"
                    title={row.isActive ? "أوقف التخصص" : "أعد تفعيل التخصص"}
                  >
                    {row.isActive ? "أوقف" : "فعّل"}
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setEditName(row.name);
                      setEditFailure(null);
                      setEditing(row);
                    }}
                    className="grid size-8 place-items-center rounded-lg border border-[#e6ebe6] text-[#5c6a64] hover:bg-[var(--brand-soft)]"
                    aria-label={`تعديل ${row.name}`}
                  >
                    <Pencil size={14} />
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setRemoveFailure(null);
                      setRemoving(row);
                    }}
                    className="grid size-8 place-items-center rounded-lg border border-[#f2d0c8] text-[#a3432c] hover:bg-[#fdf2ee]"
                    aria-label={`حذف ${row.name}`}
                  >
                    <Trash2 size={14} />
                  </button>
                </div>
              ) : null}
            </div>
          ))}
        </div>
      )}

      <Modal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title="تعديل التخصص"
        subtitle="الاسم الجديد يظهر على كل طبيب مصنّف تحته وفي تطبيق المريض."
        footer={
          <>
            <button type="button" onClick={() => setEditing(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" onClick={() => void saveEdit()} disabled={editBusy} className="btn btn-primary btn-sm">
              {editBusy ? "جارٍ الحفظ…" : "احفظ"}
            </button>
          </>
        }
      >
        <div>
          <label className="label" htmlFor="edit-specialty-name">
            الاسم
          </label>
          <input
            id="edit-specialty-name"
            className="input"
            value={editName}
            onChange={(event) => setEditName(event.target.value)}
          />
          {editFailure === null ? null : (
            <p className="mt-2 rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[12px] text-[#a3432c]" role="alert">
              {editFailure}
            </p>
          )}
        </div>
      </Modal>

      <Modal
        open={removing !== null}
        onClose={() => setRemoving(null)}
        title="حذف التخصص"
        subtitle="الحذف لا يُتراجع. التخصص الذي تحته أطباء لا يُحذف: أوقفه أو انقل أطباءه أولًا."
        footer={
          <>
            <button type="button" onClick={() => setRemoving(null)} className="btn btn-soft btn-sm">
              تراجع
            </button>
            <button
              type="button"
              onClick={() => void remove()}
              disabled={removeBusy}
              className="btn btn-primary btn-sm bg-[#a3432c]"
            >
              {removeBusy ? "جارٍ الحذف…" : "احذف نهائيًا"}
            </button>
          </>
        }
      >
        <p className="text-[13px] leading-6 text-[#5c6a64]">
          سيُحذف <span className="font-bold text-[#0b2321]">{removing?.name}</span> من قائمة التخصصات.
          {removing !== null && removing.doctorsCount > 0
            ? ` تحته ${removing.doctorsCount} طبيب، فسيرفض الخادم الحذف.`
            : " لا أطباء تحته الآن."}
        </p>
        {removeFailure === null ? null : (
          <p className="mt-2 rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[12px] text-[#a3432c]" role="alert">
            {removeFailure}
          </p>
        )}
      </Modal>
    </div>
  );
}
