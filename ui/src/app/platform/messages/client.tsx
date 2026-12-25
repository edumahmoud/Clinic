"use client";

import { Send } from "lucide-react";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/ui";
import { useToast } from "@/components/toast";
import { send, usePlatformProviders } from "@/lib/centre";

/**
 * The composed message: written here, shown against the audience it will reach, then sent.
 *
 * This screen belongs to the platform administrator alone - it is not a centre surface, so
 * the call centre and the centre manager never see it at any seniority. The preview is not
 * a courtesy: what it counts is the list the send uses, and the send is refused until the
 * words on screen have been previewed.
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
  const { providers, state } = usePlatformProviders();

  const [providerId, setProviderId] = useState("");
  const [filter, setFilter] = useState("attended_12m");
  const [title, setTitle] = useState("");
  const [bodyAr, setBodyAr] = useState("");
  const [bodyEn, setBodyEn] = useState("");

  const [preview, setPreview] = useState<Preview | null>(null);
  const [previewKey, setPreviewKey] = useState("");
  const [busy, setBusy] = useState(false);
  const [campaigns, setCampaigns] = useState<Campaign[]>([]);
  const [historyTick, setHistoryTick] = useState(0);

  // The chosen centre is the one the person picked, or the first one until they pick:
  // derived, not copied into state by an effect.
  const activeProvider = providerId !== "" ? providerId : (providers[0]?.id ?? "");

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
    } catch {
      toast("لم تُرسل", "تعذّر إرسال الرسالة.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إدارة المنصة"
        title="رسالة يكتبها إنسان"
        subtitle="عرض أو رسالة إلى مرضى مركز: تُحسب القائمة قبل الإرسال، ثم تُرسل مرة واحدة."
      />

      {state === "error" ? (
        <p className="py-6 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل المراكز</p>
      ) : (
        <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
          <section className="rounded-[4px] border border-[var(--line)] bg-[var(--surface)]">
            <div className="border-b border-[var(--line)] px-4 py-3">
              <h2 className="text-[15px] font-semibold text-[var(--ink)]">الرسالة</h2>
            </div>

            <div className="space-y-3 p-4">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">المركز</span>
                <select
                  value={activeProvider}
                  onChange={(event) => setProviderId(event.target.value)}
                  className="h-11 w-full rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-2 text-[13px]"
                >
                  {providers.map((provider) => (
                    <option key={provider.id} value={provider.id}>
                      {provider.displayName}
                    </option>
                  ))}
                </select>
              </label>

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
                كل رسالة تحمل سطرًا يقول إنه يمكنه إيقاف العروض من إعدادات الإشعارات في التطبيق.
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
