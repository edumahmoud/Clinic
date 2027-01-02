"use client";

import { Send } from "lucide-react";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send } from "@/lib/centre";

/**
 * The composed message: written by the centre's own manager, shown against the audience it
 * will reach, then sent.
 *
 * The list is the API's answer for this centre, which is the centre in the path, so a
 * manager can only ever write to his own patients. The preview is not a courtesy: what it
 * counts is the list the send uses, and the send is refused until the words on screen have
 * been previewed. Reception, the call centre, the accountant and a doctor do not get the
 * entry at all, and the API refuses them if they ask anyway.
 */

type Preview = {
  recipients: number;
  sample: string[];
  excluded: Record<string, number>;
  filter: string;
};

type Campaign = {
  id: string;
  type: string;
  title: string;
  audience_size: number;
  status: string;
  sent_at: string | null;
  composed_by: string | null;
};

const FILTERS: { value: string; label: string }[] = [
  // Everyone who has the app for this centre, beside the narrower windows: the same
  // resolve answers it, so the count and the send cannot disagree.
  { value: "all_patients", label: "كل المستخدمين" },
  { value: "attended_12m", label: "زاروا خلال سنة" },
  { value: "attended_6m", label: "زاروا خلال ستة أشهر" },
  { value: "upcoming_visit", label: "لديهم زيارة قادمة" },
];

const EXCLUSION_LABEL: Record<string, string> = {
  offers_off: "أوقفوا العروض",
  unreachable: "لا يمكن الوصول إليهم",
};

const read = async <T,>(path: string): Promise<T> => {
  const answer = await fetch(`/api/proxy/${path}`, { cache: "no-store" });

  if (!answer.ok) throw new Error(String(answer.status));

  return (await answer.json()) as T;
};

export default function Composer() {
  const { toast } = useToast();
  // The centre in the path is the signed-in account's own: this screen belongs to one
  // centre, and it read its id from the platform's list of every centre - which is a
  // layer the product does not have.
  const { providerId } = useSession();

  const [filter, setFilter] = useState("attended_12m");
  const [title, setTitle] = useState("");
  const [bodyAr, setBodyAr] = useState("");
  const [bodyEn, setBodyEn] = useState("");

  const [preview, setPreview] = useState<Preview | null>(null);
  const [previewKey, setPreviewKey] = useState("");
  const [busy, setBusy] = useState(false);
  const [campaigns, setCampaigns] = useState<Campaign[]>([]);
  const [historyTick, setHistoryTick] = useState(0);

  // The centre is the account's own: the API answers with the centres this manager holds,
  // and the one he writes for is the one in the path. Nothing here can name another.
  const activeProvider = providerId ?? "";

  useEffect(() => {
    if (activeProvider === "") return;

    let live = true;

    void (async () => {
      try {
        const body = await read<{ data: Campaign[] }>(`providers/${activeProvider}/campaigns`);

        if (live) setCampaigns(body.data ?? []);
      } catch {
        if (live) setCampaigns([]);
      }
    })();

    return () => {
      live = false;
    };
  }, [activeProvider, historyTick]);

  const words = `${activeProvider}|${filter}|${title}|${bodyAr}`;
  const previewed = preview !== null && previewKey === words;

  const takePreview = async () => {
    if (activeProvider === "") return;

    setBusy(true);
    try {
      const body = await send<Preview>(`providers/${activeProvider}/campaigns/preview`, "POST", {
        audience: { filter },
      });
      setPreview(body);
      setPreviewKey(words);
    } catch {
      toast("لم تُحسب القائمة", "تعذّر حساب من سيستلم الرسالة.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const commit = async () => {
    if (activeProvider === "" || !previewed) return;

    setBusy(true);
    try {
      const body = await send<{ campaign_id: string; recipients: number }>(
        `providers/${activeProvider}/campaigns`,
        "POST",
        { type: "offer", title, body_ar: bodyAr, body_en: bodyEn === "" ? null : bodyEn, audience: { filter } },
      );
      toast("أُرسلت", `وصلت إلى ${body.recipients} مريضًا.`, "success");
      setTitle("");
      setBodyAr("");
      setBodyEn("");
      setPreview(null);
      setPreviewKey("");
      setHistoryTick((value) => value + 1);
    } catch (error) {
      // The switch is the reason when it is the reason: the server refuses the send
      // rather than dropping it, and the sentence says which switch to open.
      const refusedBySwitch = error instanceof Error && error.message.includes("409");

      toast(
        "لم تُرسل",
        refusedBySwitch ? "الإرسال موقوف: العروض ورسائل المرضى مغلقة من إعدادات المركز." : "تعذّر إرسال الرسالة.",
        "warning",
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المركز"
        title="رسالة يكتبها إنسان"
      />

      {providerId === null ? (
        <p className="py-6 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل المركز</p>
      ) : (
        <OutreachSwitch providerId={providerId} />
      )}

      {providerId === null ? null : (
        <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
          <section className="rounded-[4px] border border-[var(--line)] bg-[var(--surface)]">
            <div className="border-b border-[var(--line)] px-4 py-3">
              <h2 className="text-[15px] font-semibold text-[var(--ink)]">الرسالة</h2>
            </div>

            <div className="space-y-3 p-4">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">من يستلمها</span>
                <select
                  value={filter}
                  onChange={(event) => setFilter(event.target.value)}
                  className="h-11 w-full rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-2 text-[13px]"
                >
                  {FILTERS.map((item) => (
                    <option key={item.value} value={item.value}>
                      {item.label}
                    </option>
                  ))}
                </select>
              </label>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">العنوان</span>
                <input
                  value={title}
                  onChange={(event) => setTitle(event.target.value)}
                  maxLength={120}
                  className="h-11 w-full rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-2 text-[13px]"
                />
              </label>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">النص بالعربية</span>
                <textarea
                  value={bodyAr}
                  onChange={(event) => setBodyAr(event.target.value)}
                  rows={4}
                  className="w-full rounded-[4px] border border-[var(--line)] bg-[var(--surface)] p-2 text-[13px]"
                />
              </label>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">النص بالإنجليزية (اختياري)</span>
                <textarea
                  value={bodyEn}
                  onChange={(event) => setBodyEn(event.target.value)}
                  rows={3}
                  className="w-full rounded-[4px] border border-[var(--line)] bg-[var(--surface)] p-2 text-[13px]"
                />
              </label>

              <p className="text-[12px] text-[var(--muted)]">
                الرسالة تُرسل كما كتبتها. ومن أوقف العروض من إعدادات الإشعارات في التطبيق لا تصله.
              </p>
            </div>
          </section>

          <aside className="space-y-4">
            <section className="rounded-[4px] border border-[var(--line)] bg-[var(--surface)]">
              <div className="border-b border-[var(--line)] px-4 py-3">
                <h2 className="text-[15px] font-semibold text-[var(--ink)]">من سيستلمها</h2>
              </div>

              <div className="space-y-3 p-4">
                <button
                  type="button"
                  onClick={takePreview}
                  disabled={busy || activeProvider === ""}
                  className="h-11 w-full rounded-[4px] border border-[var(--line)] text-[13px] font-semibold text-[var(--ink)] disabled:opacity-50"
                >
                  احسب القائمة
                </button>

                {preview === null ? (
                  <p className="text-[12px] text-[var(--muted)]">لم تُحسب بعد.</p>
                ) : (
                  <>
                    <p className="text-[20px] font-semibold tabular-nums text-[var(--ink)]">
                      {preview.recipients}
                      <span className="ms-1 text-[12px] font-normal text-[var(--muted)]">مريضًا</span>
                    </p>

                    {preview.sample.length > 0 ? (
                      <ul className="space-y-1 border-t border-[var(--line)] pt-2">
                        {preview.sample.map((name) => (
                          <li key={name} className="flex h-11 items-center border-b border-[var(--line)] text-[13px] text-[var(--ink)]">
                            {name}
                          </li>
                        ))}
                      </ul>
                    ) : null}

                    <ul className="space-y-1 text-[12px] text-[var(--muted)]">
                      {Object.entries(preview.excluded).map(([reason, count]) => (
                        <li key={reason}>
                          {EXCLUSION_LABEL[reason] ?? reason}: <span className="tabular-nums">{count}</span>
                        </li>
                      ))}
                    </ul>
                  </>
                )}

                <button
                  type="button"
                  onClick={commit}
                  disabled={busy || !previewed || preview === null || preview.recipients === 0}
                  className="flex h-11 w-full items-center justify-center gap-2 rounded-[4px] bg-[var(--brand)] text-[13px] font-semibold text-white disabled:opacity-50"
                >
                  <Send size={16} />
                  إرسال
                </button>

                {!previewed && preview !== null ? (
                  <p className="text-[12px] text-[var(--muted)]">تغيّرت الرسالة بعد الحساب — أعد حساب القائمة.</p>
                ) : null}
              </div>
            </section>

            <section className="rounded-[4px] border border-[var(--line)] bg-[var(--surface)]">
              <div className="border-b border-[var(--line)] px-4 py-3">
                <h2 className="text-[15px] font-semibold text-[var(--ink)]">ما أُرسل</h2>
              </div>

              {campaigns.length === 0 ? (
                <p className="p-4 text-[12px] text-[var(--muted)]">لم تُرسل رسالة من هذا المركز بعد.</p>
              ) : (
                <ul>
                  {campaigns.map((row) => (
                    <li key={row.id} className="flex h-11 items-center gap-2 border-b border-[var(--line)] px-4 text-[12px] text-[var(--ink)] last:border-0">
                      <span className="truncate">{row.title}</span>
                      <span className="ms-auto tabular-nums text-[var(--muted)]">{row.audience_size}</span>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </aside>
        </div>
      )}
    </div>
  );
}

/**
 * The centre's switch over everything of this kind: its banners on the patient's home
 * screen and the messages it sends. Off means nothing goes out, and the send is refused
 * with a sentence rather than dropped in silence.
 */
function OutreachSwitch({ providerId }: { providerId: string }) {
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [busy, setBusy] = useState(false);
  const { toast } = useToast();

  useEffect(() => {
    let live = true;

    void read<{ enabled?: boolean }>(`providers/${providerId}/banners`)
      .then((body) => {
        if (live) setEnabled(body.enabled !== false);
      })
      .catch(() => {
        if (live) setEnabled(null);
      });

    return () => {
      live = false;
    };
  }, [providerId]);

  const flip = async (next: boolean): Promise<void> => {
    setBusy(true);

    try {
      await send(`providers/${providerId}/banners/settings`, "PATCH", { enabled: next });
      setEnabled(next);
      toast(next ? "العروض والرسائل مفتوحة" : "العروض والرسائل موقوفة", next ? "ستظهر العروض وتُرسل الرسائل." : "لن يظهر عرض ولن تُرسل رسالة من المركز.", "success");
    } catch {
      toast("لم يُحفظ", "تعذّر تغيير المفتاح.", "warning");
    } finally {
      setBusy(false);
    }
  };

  if (enabled === null) return null;

  return (
    <section className="mb-4 rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-4 py-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-[13.5px] font-semibold text-[var(--ink)]">العروض ورسائل المرضى</p>
          <p className="mt-0.5 text-[12px] leading-5 text-[var(--muted)]">
            {enabled
              ? "مفتوحة: تظهر عروض المركز في التطبيق، وتُرسل الرسائل من هذه الشاشة."
              : "موقوفة: لا يظهر أي عرض في التطبيق، ولا تُرسل أي رسالة من المركز."}
          </p>
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={enabled}
          disabled={busy}
          onClick={() => void flip(!enabled)}
          className={`relative h-7 w-12 rounded-full transition ${enabled ? "bg-[var(--brand)]" : "bg-[var(--line-strong)]"}`}
        >
          <span
            className={`absolute top-1 size-5 rounded-full bg-white transition-all ${enabled ? "start-1" : "start-6"}`}
          />
        </button>
      </div>
    </section>
  );
}
