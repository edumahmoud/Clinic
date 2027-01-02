"use client";

import { useCallback, useEffect, useState } from "react";
import { Copy, MonitorSmartphone, Plus, Trash2 } from "lucide-react";
import { Modal } from "@/components/ui";
import { useToast } from "@/components/toast";
import { send } from "@/lib/centre";
import type { BranchRow } from "@/lib/centre";

/**
 * The links the monitors in the branches use.
 *
 * One link per screen, and the screen it opens is that branch's day and nothing else: a
 * patient sitting in one branch never sees another branch's queue. The link is shown once,
 * here, at the moment it is made - there is no route that can show it again - so this is
 * the only place it can be copied from, and the screen says so plainly.
 *
 * Revoking is per device: the other branches' screens do not notice.
 *
 * The link itself is not a staff door: whoever holds it opens that one branch's screen
 * without signing in, and it can be revoked here the moment the device stops being ours.
 */
interface DisplayToken {
  id: string;
  label: string;
  last_seen_at: string | null;
  revoked_at: string | null;
  created_at: string;
}

const stamp = (iso: string | null): string => {
  if (iso === null) return "";

  const when = new Date(iso);

  if (Number.isNaN(when.getTime())) return "";

  return new Intl.DateTimeFormat("ar-EG", { dateStyle: "short", timeStyle: "short", timeZone: "Africa/Cairo" }).format(when);
};

export function DisplayLinks({
  providerId,
  branches,
  only = null,
  onClose,
}: {
  providerId: string;
  branches: BranchRow[];
  /** One branch, opened straight into its own screen: the branch page asks this way. */
  only?: BranchRow | null;
  /** The page that opened it, told when it closes, so the next press opens it again. */
  onClose?: () => void;
}) {
  const { toast } = useToast();
  const [openFor, setOpenFor] = useState<BranchRow | null>(only);
  const [tokens, setTokens] = useState<DisplayToken[]>([]);
  const [label, setLabel] = useState("");
  const [fresh, setFresh] = useState<string | null>(null);
  // Which control is working, not whether the screen is: a delete greys its own row.
  const [busy, setBusy] = useState<string | null>(null);
  // Deleting is asked once, on the screen itself: the browser's dialog is not this
  // console's voice, and the question says what it is about to take away.
  const [confirming, setConfirming] = useState<string | null>(null);
  const [confirmAll, setConfirmAll] = useState(false);
  const [loading, setLoading] = useState(false);

  const branch = openFor;

  const load = useCallback(async (branchId: string): Promise<void> => {
    setLoading(true);
    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/branches/${branchId}/display-tokens`, { cache: "no-store" });

      if (!answer.ok) throw new Error(String(answer.status));

      const body = (await answer.json()) as { tokens?: DisplayToken[] };

      setTokens(body.tokens ?? []);
    } catch {
      setTokens([]);
      toast("تعذّر تحميل الشاشات", "لم تُقرأ شاشات هذا الفرع. حاول مرة أخرى.", "warning");
    } finally {
      setLoading(false);
    }
  }, [providerId, toast]);

  useEffect(() => {
    if (only !== null) setOpenFor(only);
  }, [only]);

  useEffect(() => {
    if (branch === null) {
      setTokens([]);
      setFresh(null);
      setLabel("");

      return;
    }

    void load(branch.id);
  }, [branch, load]);

  const create = async () => {
    if (branch === null) return;

    if (label.trim() === "") {
      toast("اسم الشاشة مطلوب", "اكتب اسمًا يدلّ عليها، مثل «استقبال الفرع الرئيسي».", "warning");

      return;
    }

    setBusy("create");
    try {
      const answer = await send<{ token?: string; tokens?: DisplayToken[] }>(
        `providers/${providerId}/branches/${branch.id}/display-tokens`,
        "POST",
        { label: label.trim() },
      );

      setTokens(answer.tokens ?? []);
      setFresh(typeof answer.token === "string" ? answer.token : null);
      setLabel("");
      toast("أُنشئ الرابط", "انسخه الآن — لن يظهر مرة أخرى.", "success");
    } catch {
      toast("لم يُنشأ الرابط", "تعذّر إنشاء رابط لهذا الفرع.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const revoke = async (id: string) => {
    if (branch === null) return;

    setBusy(`revoke:${id}`);
    try {
      const answer = await send<{ tokens?: DisplayToken[] }>(
        `providers/${providerId}/branches/${branch.id}/display-tokens/${id}`,
        "DELETE",
      );

      setTokens(answer.tokens ?? []);
      toast("أُلغي الرابط", "الشاشة التي كانت عليه لن تُقرأ من الآن.", "success");
    } catch {
      toast("لم يُلغَ الرابط", "تعذّر إلغاء الرابط. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  // Deleting the record, not the link: the row leaves the list for good.
  const forget = async (id: string) => {
    if (branch === null) return;

    setBusy(`forget:${id}`);
    try {
      const answer = await send<{ tokens?: DisplayToken[] }>(
        `providers/${providerId}/branches/${branch.id}/display-tokens/${id}/record`,
        "DELETE",
      );

      setTokens(answer.tokens ?? []);
      setConfirming(null);
      toast("حُذف السجل", "الشاشة لم تعد في القائمة، ورابطها لا يفتح شيئًا.", "success");
    } catch {
      toast("لم يُحذف", "تعذّر حذف السجل. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const forgetAll = async () => {
    if (branch === null) return;

    setBusy("forget-all");
    try {
      const answer = await send<{ deleted?: number; tokens?: DisplayToken[] }>(
        `providers/${providerId}/branches/${branch.id}/display-tokens`,
        "DELETE",
      );

      setTokens(answer.tokens ?? []);
      setConfirmAll(false);
      toast("حُذفت القائمة", `${answer.deleted ?? 0} سجل حُذف من هذا الفرع.`, "success");
    } catch {
      toast("لم تُحذف", "تعذّر حذف القائمة. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const copy = async (token: string) => {
    const link = `${window.location.origin}/wall/${token}`;

    try {
      await navigator.clipboard.writeText(link);
      toast("نُسخ الرابط", "الصقه في متصفح الشاشة.", "success");
    } catch {
      // A browser that refuses the clipboard still has the field selected: the person can
      // copy it themselves, and saying so is better than a button that does nothing.
      toast("انسخه يدويًا", "المتصفح لم يسمح بالنسخ. الرابط محدد في الحقل.", "warning");
    }
  };

  const modal = (
  <Modal
    open={branch !== null}
    onClose={() => setOpenFor(null)}
    title={branch === null ? "" : `شاشة ${branch.name}`}
    subtitle="الرابط يفتح قائمة انتظار هذا الفرع فقط، بلا تسجيل دخول. ألغِه إن ضاع الجهاز."
    width="max-w-[560px]"
    footer={
      <div className="flex items-center justify-end gap-2">
        <button type="button" onClick={() => setOpenFor(null)} className="btn btn-ghost btn-sm">
          إغلاق
        </button>
        <button type="button" disabled={busy === "create"} onClick={() => void create()} className="btn btn-primary btn-sm">
          <Plus size={14} />
          {busy === "create" ? "جارٍ الإنشاء…" : "إنشاء رابط"}
        </button>
      </div>
    }
  >
    {branch === null ? null : (
      <div className="space-y-4">
        {/* Shown once, and said so: this is the only moment the link exists in full. */}
        {fresh === null ? null : (
          <div className="border-s-2 border-[var(--ink)] ps-2">
            <p className="text-[12px] font-semibold text-[var(--ink)]">
              رابط {branch.name} — انسخه الآن، لن يظهر مرة أخرى
            </p>
            <div className="mt-1 flex items-center gap-2">
              <input readOnly dir="ltr" value={`${typeof window === "undefined" ? "" : window.location.origin}/wall/${fresh}`} className="input flex-1" onFocus={(event) => event.currentTarget.select()} />
              <button type="button" onClick={() => void copy(fresh)} className="btn btn-ghost btn-sm shrink-0 border border-[var(--line)]">
                <Copy size={14} />
                نسخ
              </button>
              <a
                href={`/wall/${fresh}`}
                target="_blank"
                rel="noreferrer"
                className="btn btn-ghost btn-sm shrink-0 border border-[var(--line)]"
              >
                <MonitorSmartphone size={14} />
                افتح الشاشة
              </a>
            </div>
          </div>
        )}

        <label className="block">
          <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اسم الشاشة</span>
          <input
            value={label}
            onChange={(event) => setLabel(event.target.value)}
            placeholder="استقبال الفرع الرئيسي"
            maxLength={80}
            className="input"
          />
        </label>

        <div>
          <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2">
            <span className="block text-[12px] font-semibold text-[var(--muted)]">الشاشات المسجّلة</span>
            {tokens.length === 0 ? null : (
              <button
                type="button"
                disabled={busy === "forget-all"}
                onClick={() => setConfirmAll(true)}
                className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--alert)] hover:underline disabled:opacity-50"
              >
                <Trash2 size={12} />
                {`حذف الكل (${tokens.length})`}
              </button>
            )}
          </div>
          {confirmAll ? (
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2 border-s-2 border-[var(--alert)] bg-[var(--alert-soft)] px-2 py-1.5">
              <span className="text-[12px] font-semibold text-[var(--ink)]">
                {`سيُحذف ${tokens.length} سجل من هذا الفرع نهائيًا، وروابطها كلها تتوقف.`}
              </span>
              <span className="flex items-center gap-2">
                <button
                  type="button"
                  disabled={busy === "forget-all"}
                  onClick={() => void forgetAll()}
                  className="btn btn-danger btn-sm"
                >
                  {busy === "forget-all" ? "جارٍ الحذف…" : "تأكيد حذف الكل"}
                </button>
                <button type="button" onClick={() => setConfirmAll(false)} className="btn btn-soft btn-sm">
                  تراجع
                </button>
              </span>
            </div>
          ) : null}
          {loading ? (
            <p className="py-2 text-[12px] text-[var(--muted)]">جارٍ التحميل…</p>
          ) : tokens.length === 0 ? (
            <p className="py-2 text-[12px] text-[var(--muted)]">لا شاشات لهذا الفرع بعد.</p>
          ) : (
            <div className="divide-y divide-[var(--line-soft)] border-y border-[var(--line-soft)]">
              {tokens.map((one) => (
                <div key={one.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                  <span className="min-w-0">
                    <span className="block truncate text-[13px] text-[var(--ink)]">{one.label}</span>
                    <span className="block text-[12px] text-[var(--muted)]">
                      {one.revoked_at === null
                        ? one.last_seen_at === null
                          ? "لم تُقرأ بعد"
                          : `آخر قراءة ${stamp(one.last_seen_at)}`
                        : `أُلغي ${stamp(one.revoked_at)}`}
                    </span>
                  </span>
                  <span className="flex shrink-0 items-center gap-3">
                    {one.revoked_at === null ? (
                      <button
                        type="button"
                        disabled={busy === `revoke:${one.id}`}
                        onClick={() => void revoke(one.id)}
                        className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--ink)] hover:underline"
                      >
                        إلغاء الرابط
                      </button>
                    ) : (
                      <span className="text-[12px] text-[var(--muted)]">ملغى</span>
                    )}
                    {confirming === one.id ? (
                      <span className="flex items-center gap-2">
                        <button
                          type="button"
                          disabled={busy === `forget:${one.id}`}
                          onClick={() => void forget(one.id)}
                          className="btn btn-danger btn-sm"
                        >
                          {busy === `forget:${one.id}` ? "جارٍ الحذف…" : "تأكيد الحذف"}
                        </button>
                        <button type="button" onClick={() => setConfirming(null)} className="btn btn-soft btn-sm">
                          تراجع
                        </button>
                      </span>
                    ) : (
                      <button
                        type="button"
                        onClick={() => {
                          setConfirmAll(false);
                          setConfirming(one.id);
                        }}
                        className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--alert)] hover:underline"
                      >
                        <Trash2 size={12} />
                        حذف
                      </button>
                    )}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    )}
  </Modal>
  );

  const panel = (
    <section className="border-t border-[var(--line)] pt-4">
      <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-[14px] font-semibold text-[var(--ink)]">
          شاشات الانتظار
          <span className="text-[12px] font-normal text-[var(--muted)]">رابط لكل شاشة، يفتح يوم الفرع وحده</span>
        </h2>
      </div>

      {branches.length === 0 ? (
        <p className="border-b border-[var(--line-soft)] py-6 text-[12px] text-[var(--muted)]">
          لا فروع بعد. أضف فرعًا أولًا، ثم أنشئ لشاشته رابطًا.
        </p>
      ) : (
        <div className="divide-y divide-[var(--line-soft)] border-b border-[var(--line-soft)]">
          {branches.map((one) => (
            <div key={one.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <span className="flex min-w-0 items-center gap-2 text-[13px] text-[var(--ink)]">
                <MonitorSmartphone size={14} className="shrink-0 text-[var(--muted)]" />
                <span className="truncate">{one.name}</span>
                <span className="text-[12px] text-[var(--muted)]">{one.code}</span>
              </span>
              <button
                type="button"
                onClick={() => setOpenFor(one)}
                className="inline-flex shrink-0 items-center gap-1 text-[12px] font-semibold text-[var(--ink)] hover:underline"
              >
                إدارة الرابط
              </button>
            </div>
          ))}
        </div>
      )}

      {modal}

    </section>
  );

  // The branch page already lists its branches: repeating them here would be a second
  // list of the same thing, so it gets the screen's dialog and nothing else.
  return only === null ? panel : modal;
}
