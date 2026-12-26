"use client";

import { QueueView, useClock } from "../../view";

/**
 * The same screen with nothing in it: the state a new centre sees first.
 *
 * It is drawn rather than described because "empty" is the hard state to get right: the
 * three panels have to keep their shape and say their own sentence, not collapse into
 * blank boxes that read as a broken screen on a wall nobody is watching.
 */
export default function QueueEmptyPreviewPage() {
  const now = useClock();

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[var(--surface)]">
      <QueueView
        rows={[]}
        state="ready"
        staleSince={null}
        branding={{ name: "عيادة إتقان", colour: null, logoUrl: null }}
        now={now}
      />
    </div>
  );
}
