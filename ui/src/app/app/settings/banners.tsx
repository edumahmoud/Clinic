"use client";

import { Plus, Trash2, Upload } from "lucide-react";
import { useCallback, useEffect, useState } from "react";
import { send } from "@/lib/centre";
import { proxied } from "@/lib/url";
import { useToast } from "@/components/toast";
import { FilePicker } from "@/components/file-picker";

/**
 * The pictures on the patient's home screen, written from the centre's own settings.
 *
 * A banner is a picture, the order it sits in, and whether it is on. The switch above them
 * is the centre's, not any one banner's: off hides every picture at once, which is what a
 * manager wants when the pictures are wrong and there is no time to edit each one.
 */
interface BannerRow {
  id: string;
  title: string | null;
  image_url: string | null;
  target: { type: string; id: string | null };
  sort_order: number;
  is_active: boolean;
}

export function BannersSection({ providerId }: { providerId: string | null }) {
  const { toast } = useToast();
  const [enabled, setEnabled] = useState(true);
  const [rows, setRows] = useState<BannerRow[]>([]);
  // Which control is working, not whether the screen is: a press greys out the button
  // that was pressed and leaves the rest of the panel alone.
  const [busy, setBusy] = useState<string | null>(null);
  const [title, setTitle] = useState("");
  const [photo, setPhoto] = useState<File | null>(null);
  const [state, setState] = useState<"idle" | "loading" | "error">("loading");

  const load = useCallback(async () => {
    if (providerId === null) return;

    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/banners`, { cache: "no-store" });

      if (!answer.ok) {
        setState("error");
        return;
      }

      const body = (await answer.json()) as { enabled: boolean; banners: BannerRow[] };

      setEnabled(body.enabled);
      setRows(body.banners);
      setState("idle");
    } catch {
      setState("error");
    }
  }, [providerId]);

  useEffect(() => {
    void load();
  }, [load]);

  const switchAll = async (next: boolean) => {
    if (providerId === null || busy !== null) return;

    setBusy("switch");
    try {
      await send(`providers/${providerId}/banner-settings`, "PATCH", { enabled: next });
      setEnabled(next);
      toast(
        next ? "ظهرت بانرات المركز" : "اختفت البانرات من التطبيق",
        next ? "المرضى يرون البانرات المفعّلة" : "لا يظهر بانر الآن",
        "success",
      );
    } catch {
      toast("لم يُحفظ", "تعذّر تغيير السويتش. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const add = async () => {
    if (providerId === null || busy !== null || photo === null) {
      toast("الصورة مطلوبة", "اختار صورة للبانر الأول.", "warning");
      return;
    }

    setBusy("add");
    try {
      const created = await send<{ id: string }>(`providers/${providerId}/banners`, "POST", {
        title: title.trim() === "" ? null : title.trim(),
        target_type: "none",
        sort_order: rows.length,
      });

      const form = new FormData();
      form.append("photo", photo);

      const answer = await fetch(`/api/proxy/providers/${providerId}/banners/${created.id}/image`, {
        method: "POST",
        body: form,
      });

      if (!answer.ok) throw new Error("image_not_saved");

      setTitle("");
      setPhoto(null);
      await load();
      toast("أُضيف البانر", "يظهر في التطبيق للمرضى.", "success");
    } catch {
      toast("لم يُضف", "تعذّر رفع الصورة. جرّب صورة أصغر أو صيغة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const toggle = async (row: BannerRow) => {
    if (providerId === null || busy !== null) return;

    setBusy(`toggle:${row.id}`);
    try {
      await send(`providers/${providerId}/banners/${row.id}`, "PATCH", { is_active: !row.is_active });
      await load();
    } catch {
      toast("لم يُحفظ", "تعذّر تغيير حالة البانر.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const remove = async (row: BannerRow) => {
    if (providerId === null || busy !== null) return;

    setBusy(`remove:${row.id}`);
    try {
      await send(`providers/${providerId}/banners/${row.id}`, "DELETE");
      await load();
      toast("حُذف البانر", "لن يظهر في التطبيق بعد الآن.", "success");
    } catch {
      toast("لم يُمسح", "حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <section className="border-t border-[var(--line)] pt-4">
      <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-[14px] font-semibold text-[var(--ink)]">بانرات الصفحة الرئيسية</h2>
        <label className="flex items-center gap-2 text-[12px] text-[var(--muted)]">
          <input
            type="checkbox"
            checked={enabled}
            disabled={busy === "switch" || state !== "idle"}
            onChange={(event) => void switchAll(event.target.checked)}
          />
          {enabled ? "ظاهرة للمرضى" : "مخفية عن المرضى"}
        </label>
      </div>

      <p className="mb-3 text-[12px] leading-6 text-[var(--muted)]">
        تظهر الصور فوق قائمة الأطباء في تطبيق المريض. وإذا لم يكن هناك بانر مفعّل، يختفي القسم تمامًا. والمفتاح أعلاه يخفي الجميع مرة واحدة.
      </p>

      {state === "error" ? (
        <p className="text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل البانرات</p>
      ) : (
        <div className="space-y-3">
          {rows.length === 0 ? (
            <p className="text-[12px] text-[var(--muted)]">لا يوجد بانر بعد.</p>
          ) : (
            <ul className="space-y-2">
              {rows.map((row) => (
                <li key={row.id} className="flex items-center gap-3 border-b border-[var(--line-soft)] pb-2">
                  {row.image_url === null ? null : (
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={proxied(row.image_url) ?? ""} alt={row.title ?? "بانر"} className="h-12 w-32 rounded object-cover" />
                  )}
                  <span className="min-w-0 flex-1 truncate text-[13px] text-[var(--ink)]">
                    {row.title ?? "بانر بدون عنوان"}
                  </span>
                  <span className="text-[11px] text-[var(--muted)]">{row.is_active ? "مفعّل" : "موقوف"}</span>
                  <button
                    type="button"
                    disabled={busy === `toggle:${row.id}`}
                    onClick={() => void toggle(row)}
                    className="btn btn-sm"
                  >
                    {row.is_active ? "أوقف" : "فعّل"}
                  </button>
                  <button
                    type="button"
                    disabled={busy === `remove:${row.id}`}
                    onClick={() => void remove(row)}
                    className="btn btn-sm text-[var(--alert)]"
                    aria-label="امسح البانر"
                  >
                    <Trash2 size={14} />
                  </button>
                </li>
              ))}
            </ul>
          )}

          <div className="flex flex-wrap items-end gap-2">
            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">عنوان البانر (اختياري)</span>
              <input
                value={title}
                onChange={(event) => setTitle(event.target.value)}
                className="input"
                placeholder="عرض الشهر"
              />
            </label>
            <FilePicker
              label="صورة البانر"
              file={photo}
              onPick={setPhoto}
              disabled={busy === "add"}
              hint={"\u20661200×450\u2069 · JPG أو PNG أو WebP"}
            />
            <button
              type="button"
              disabled={busy === "add" || photo === null}
              onClick={() => void add()}
              className="btn btn-primary btn-sm"
            >
              {busy === "add" ? <Upload size={14} /> : <Plus size={14} />}
              {busy === "add" ? "جارٍ النشر…" : "نشر"}
            </button>
          </div>
        </div>
      )}
    </section>
  );
}
