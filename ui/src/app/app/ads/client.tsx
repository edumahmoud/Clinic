"use client";

import { ImagePlus, Megaphone, Plus, Trash2 } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Empty, Modal } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send, useAds, type AdRow } from "@/lib/centre";

interface Draft {
  id: string | null;
  title: string;
  body: string;
  linkUrl: string;
  startsAt: string;
  endsAt: string;
  status: string;
}

const blank = (): Draft => ({
  id: null,
  title: "",
  body: "",
  linkUrl: "",
  startsAt: "",
  endsAt: "",
  status: "active",
});

/** `2026-12-26T00:00:00.000000Z` as the day the form's date input holds. */
const dayOf = (value: string | null): string => (value === null ? "" : value.slice(0, 10));

const draftOf = (ad: AdRow): Draft => ({
  id: ad.id,
  title: ad.title,
  body: ad.body ?? "",
  linkUrl: ad.linkUrl ?? "",
  startsAt: dayOf(ad.startsAt),
  endsAt: dayOf(ad.endsAt),
  status: ad.status,
});

/**
 * The home page's ads: one picture, one line of words, one link, and the days it runs.
 *
 * The app draws whatever is running today, and nothing at all when none is - the home
 * page has no empty block waiting for an ad. The picture is uploaded to the ad itself and
 * served from the centre's own address, so a deploy does not take it away.
 */
export default function AdsPage() {
  const { providerId, profile } = useSession();
  const { toast } = useToast();
  const ads = useAds(providerId);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [picture, setPicture] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const fileInput = useRef<HTMLInputElement | null>(null);

  const rows = ads.ads;
  const mayWrite = profile?.roles.includes("provider_supervisor") === true;

  useEffect(() => {
    if (draft === null) setPicture(null);
  }, [draft]);

  const save = async (): Promise<void> => {
    if (providerId === null || draft === null) return;

    if (draft.title.trim() === "") {
      toast("عنوان الإعلان مطلوب", "العنوان هو أول ما يقرأه المريض.", "warning");

      return;
    }

    setBusy(true);
    const body = {
      title: draft.title.trim(),
      body: draft.body.trim() === "" ? null : draft.body.trim(),
      link_url: draft.linkUrl.trim() === "" ? null : draft.linkUrl.trim(),
      starts_at: draft.startsAt === "" ? null : draft.startsAt,
      ends_at: draft.endsAt === "" ? null : draft.endsAt,
      status: draft.status,
    };

    try {
      const answer =
        draft.id === null
          ? await send<{ id?: string }>(`providers/${providerId}/ads`, "POST", body)
          : await send<{ id?: string }>(`providers/${providerId}/ads/${draft.id}`, "PUT", body);

      const id = draft.id ?? answer?.id ?? null;

      // The picture belongs to the ad, so it goes up after the ad exists.
      if (id !== null && picture !== null) {
        const form = new FormData();
        form.append("photo", picture);
        const upload = await fetch(`/api/proxy/providers/${providerId}/ads/${id}/image`, {
          method: "POST",
          body: form,
        });
        if (!upload.ok) throw new Error(String(upload.status));
      }

      toast(
        draft.id === null ? "أُضيف الإعلان" : "حُفظ الإعلان",
        draft.id === null ? "يظهر في الرئيسية من أول يوم يبدأ فيه." : "تم تحديث الإعلان.",
        "success",
      );
      setDraft(null);
      ads.reload();
    } catch {
      toast("لم يُحفظ الإعلان", "تعذّر حفظ الإعلان. راجع صلاحيتك في المركز.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const patch = async (ad: AdRow, body: Record<string, unknown>, done: [string, string]): Promise<void> => {
    if (providerId === null) return;
    setBusy(true);
    try {
      await send(`providers/${providerId}/ads/${ad.id}`, "PUT", {
        title: ad.title,
        body: ad.body,
        link_url: ad.linkUrl,
        starts_at: ad.startsAt,
        ends_at: ad.endsAt,
        status: ad.status,
        ...body,
      });
      toast(done[0], done[1], "success");
      ads.reload();
    } catch {
      toast("لم يُحفظ التغيير", "تعذّر حفظ التعديل.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const remove = async (ad: AdRow): Promise<void> => {
    if (providerId === null) return;
    setBusy(true);
    try {
      await send(`providers/${providerId}/ads/${ad.id}`, "DELETE");
      toast("حُذف الإعلان", "لم يعد يظهر في التطبيق.", "success");
      ads.reload();
    } catch {
      toast("لم يُحذف", "تعذّر حذف الإعلان.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter max-w-[880px]">
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex items-baseline gap-3">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">الإعلانات</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {rows.filter((ad) => ad.running).length} يعمل الآن
          </span>
        </div>
        {mayWrite ? (
          <button type="button" onClick={() => setDraft(blank())} className="btn btn-primary btn-sm">
            <Plus size={14} />
            إعلان جديد
          </button>
        ) : null}
      </header>

      {ads.state === "loading" ? (
        <Empty icon={<Megaphone size={13} />} title="جارٍ تحميل الإعلانات…" />
      ) : rows.length === 0 ? (
        <Empty
          icon={<Megaphone size={13} />}
          title="لا إعلانات. الرئيسية في التطبيق لا تُظهر بلوك إعلانات إلا لما يكون فيه إعلان شغّال."
          action={
            mayWrite ? (
              <button
                type="button"
                onClick={() => setDraft(blank())}
                className="text-[12px] font-semibold text-[var(--brand)] hover:underline"
              >
                إعلان جديد
              </button>
            ) : null
          }
        />
      ) : (
        <div>
          {rows.map((ad) => (
            <div
              key={ad.id}
              className="flex items-start gap-3 border-b border-[var(--wash)] py-3 last:border-b-0"
            >
              <div className="grid size-12 shrink-0 place-items-center overflow-hidden rounded border border-[var(--line)] bg-[var(--wash)]">
                {ad.imageUrl === null ? (
                  <ImagePlus size={14} className="text-[var(--muted)]" />
                ) : (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={ad.imageUrl} alt="" className="size-full object-cover" />
                )}
              </div>
              <div className="min-w-0 flex-1">
                <div className="flex items-baseline gap-2">
                  <p className="truncate text-[15px] font-semibold text-[var(--ink)]">{ad.title}</p>
                  <span
                    className={`shrink-0 rounded border px-1 text-[10px] font-semibold leading-4 ${
                      ad.running
                        ? "border-[var(--brand)] text-[var(--brand)]"
                        : "border-[var(--line)] text-[var(--muted)]"
                    }`}
                  >
                    {ad.running ? "يعمل الآن" : ad.status === "paused" ? "موقوف" : "خارج المدة"}
                  </span>
                </div>
                {ad.body === null ? null : (
                  <p className="mt-1 truncate text-[12px] text-[var(--muted)]">{ad.body}</p>
                )}
                <p className="mt-1 text-[12px] text-[var(--muted)]">
                  {dayOf(ad.startsAt) === "" ? "من الآن" : `من ${dayOf(ad.startsAt)}`}
                  {" — "}
                  {dayOf(ad.endsAt) === "" ? "بلا نهاية" : `إلى ${dayOf(ad.endsAt)}`}
                  {ad.linkUrl === null ? "" : " · له لينك"}
                </p>
              </div>
              {mayWrite ? (
                <div className="flex shrink-0 items-center gap-1">
                  <button
                    type="button"
                    onClick={() => setDraft(draftOf(ad))}
                    className="text-[12px] font-semibold text-[var(--brand)] hover:underline"
                  >
                    تعديل
                  </button>
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() =>
                      patch(
                        ad,
                        { status: ad.status === "active" ? "paused" : "active" },
                        ad.status === "active" ? ["أُوقف الإعلان", "لم يعد يظهر في التطبيق."] : ["شغّل الإعلان", "يظهر في التطبيق خلال مدة الإعلان."],
                      )
                    }
                    className="text-[12px] text-[var(--muted)] hover:underline"
                  >
                    {ad.status === "active" ? "إيقاف" : "تشغيل"}
                  </button>
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() => remove(ad)}
                    aria-label={`حذف ${ad.title}`}
                    className="grid size-6 place-items-center rounded-md text-[var(--muted)] hover:bg-[var(--wash)] hover:text-[var(--brand)]"
                  >
                    <Trash2 size={12} />
                  </button>
                </div>
              ) : null}
            </div>
          ))}
        </div>
      )}

      {draft === null ? null : (
        <Modal open onClose={() => setDraft(null)} title={draft.id === null ? "إعلان جديد" : "تعديل الإعلان"}>
          <div className="space-y-3">
            <label className="block">
              <span className="text-[12px] text-[var(--muted)]">العنوان</span>
              <input
                value={draft.title}
                onChange={(event) => setDraft({ ...draft, title: event.target.value })}
                className="input mt-1 w-full"
                maxLength={120}
              />
            </label>
            <label className="block">
              <span className="text-[12px] text-[var(--muted)]">النص</span>
              <textarea
                value={draft.body}
                onChange={(event) => setDraft({ ...draft, body: event.target.value })}
                className="input mt-1 w-full"
                rows={2}
                maxLength={300}
              />
            </label>
            <label className="block">
              <span className="text-[12px] text-[var(--muted)]">اللينك</span>
              <input
                value={draft.linkUrl}
                onChange={(event) => setDraft({ ...draft, linkUrl: event.target.value })}
                className="input mt-1 w-full"
                placeholder="https://"
                dir="ltr"
              />
            </label>
            <div className="flex gap-3">
              <label className="block flex-1">
                <span className="text-[12px] text-[var(--muted)]">من</span>
                <input
                  type="date"
                  value={draft.startsAt}
                  onChange={(event) => setDraft({ ...draft, startsAt: event.target.value })}
                  className="input mt-1 w-full"
                />
              </label>
              <label className="block flex-1">
                <span className="text-[12px] text-[var(--muted)]">إلى</span>
                <input
                  type="date"
                  value={draft.endsAt}
                  onChange={(event) => setDraft({ ...draft, endsAt: event.target.value })}
                  className="input mt-1 w-full"
                />
              </label>
            </div>
            <div>
              <span className="text-[12px] text-[var(--muted)]">الصورة</span>
              <div className="mt-1 flex items-center gap-2">
                <input
                  ref={fileInput}
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  className="hidden"
                  onChange={(event) => setPicture(event.target.files?.[0] ?? null)}
                />
                <button
                  type="button"
                  onClick={() => fileInput.current?.click()}
                  className="btn btn-ghost btn-sm"
                >
                  <ImagePlus size={13} />
                  {picture === null ? "اختر صورة" : "تغيير الصورة"}
                </button>
                {picture === null ? null : (
                  <span className="truncate text-[12px] text-[var(--muted)]">{picture.name}</span>
                )}
              </div>
            </div>
          </div>
          <div className="mt-4 flex justify-end gap-2">
            <button type="button" onClick={() => setDraft(null)} className="btn btn-ghost btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={save} className="btn btn-primary btn-sm">
              {draft.id === null ? "أضف الإعلان" : "احفظ"}
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}
