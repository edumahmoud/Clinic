import { Suspense } from "react";
import { QueueLive } from "./client";

/**
 * The waiting room's screen, on the wall.
 *
 * The screen is about the clinic's own now - today's date in the branch's timezone, and
 * the visits in it - so the parts that read the clock stream in rather than being frozen
 * into the build: the shell of the page renders, and the live queue follows it.
 */
export default function QueuePage() {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[var(--surface)]" />}>
      <QueueLive />
    </Suspense>
  );
}
