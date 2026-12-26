"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect } from "react";
import { useSession } from "@/components/session";
import { useCatalogue } from "@/lib/centre";
import { useDayVisits } from "@/lib/visits";
import { todayInBranch } from "@/lib/days";
import { QueueView, useClock } from "./view";

/**
 * The waiting room's screen, on the wall.
 *
 * It lives outside `/app` on purpose: that layout draws the console's shell, and this
 * screen is not a page inside the console - it is a monitor by the door. It carries no
 * navigation, no buttons and no patient names, only the references, the doctor and where
 * each visit stands.
 */
export function QueueLive() {
  const { mounted, signedIn, providerId, branding, branchId } = useSession();
  const router = useRouter();
  const now = useClock();

  // The day on the wall is the branch's day, and a branch is asked for its timezone - a
  // branch id is not a timezone, and passing one here is what emptied this screen. Until
  // the catalogue answers, the day falls back to the clinic's own, and `dayIn` refuses a
  // zone it cannot read rather than throwing inside the render.
  const catalogue = useCatalogue(providerId);
  const branches = catalogue.data.branches;
  const branch = branches.find((one) => one.id === branchId) ?? branches[0];
  const day = todayInBranch(branch?.timezone ?? "");
  const { visits, state, staleSince } = useDayVisits(providerId, day, branchId, true);

  // A screen with no session can only draw refusals: send it to the door to be signed in.
  useEffect(() => {
    if (mounted && !signedIn) router.replace("/");
  }, [mounted, signedIn, router]);

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[var(--surface)]">
      <QueueView
        rows={visits}
        state={state}
        staleSince={staleSince}
        branding={{ name: branding.name, colour: branding.colour, logoUrl: branding.logoUrl }}
        now={now}
      />
      <div className="shrink-0 px-8 pb-6 lg:px-12">
        <Link href="/app/desk" className="text-[13px] text-[var(--muted)] underline-offset-4 hover:underline">
          الخروج من شاشة الانتظار
        </Link>
      </div>
    </div>
  );
}
