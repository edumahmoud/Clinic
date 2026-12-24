"use client";

import type { LoadState } from "@/lib/visits";

/**
 * What a screen says when its data is not simply the day as it is.
 *
 * Three states, three sentences, and none of them is silence:
 *
 * - `error`: the read failed and there is nothing to draw. The screen must not draw an
 *   empty day instead - an empty day is a fact about the clinic, a failed read is a fact
 *   about the connection, and the desk acts differently on each.
 * - `stale`: rows were read once and are no longer being updated. They stay on screen,
 *   because the last known day is better than a blank one, but the screen says when they
 *   were last true so nobody reads an old list as the current one.
 * - `no-provider`: there is no centre to ask about yet. Not an empty day either.
 */
export function DataNotice({
  state,
  staleSince,
  onRetry,
  what = "البيانات",
}: {
  state: LoadState;
  staleSince?: string | null;
  onRetry?: () => void;
  what?: string;
}) {
  if (state === "error") {
    return (
      <div className="mb-3 flex flex-wrap items-center gap-2 border-s-2 border-[var(--alert)] ps-2 text-[12px] font-semibold text-[var(--alert)]">
        <span>تعذّر تحميل {what}. ما تراه ليس يومًا فارغًا، بل قراءة فاشلة.</span>
        {onRetry === undefined ? null : (
          <button type="button" onClick={onRetry} className="underline">
            إعادة المحاولة
          </button>
        )}
      </div>
    );
  }

  if (state === "stale") {
    return (
      <div className="mb-3 flex flex-wrap items-center gap-2 border-s-2 border-[var(--muted)] ps-2 text-[12px] font-semibold text-[var(--muted-strong)]">
        <span>
          {what} كما كانت آخر مرة نجح فيها التحديث
          {staleSince === null || staleSince === undefined
            ? ""
            : `، ${new Intl.DateTimeFormat("ar-EG-u-nu-latn", { hour: "2-digit", minute: "2-digit" }).format(new Date(staleSince))}`}
          . التحديث التالي سيعيد المحاولة.
        </span>
        {onRetry === undefined ? null : (
          <button type="button" onClick={onRetry} className="underline">
            حدّث الآن
          </button>
        )}
      </div>
    );
  }

  if (state === "no-provider") {
    return <p className="mb-3 text-[12px] text-[var(--muted)]">لم يُحدَّد مركز بعد، فلا شيء لتقرأه.</p>;
  }

  return null;
}
