"use client";

import { useSession } from "@/components/session";
import { isManager } from "@/lib/permissions";
import ClientPage from "./client";
import { DeskHome } from "./desk-home";
import { DoctorHome } from "./doctor-home";
import { ManagerHomeV2 } from "./manager-home-v2";

/**
 * Which home this member gets.
 *
 * A home belongs to a role, so the choice is made once, here, from the session's own
 * profile: the manager opens on the dashboard, and every other role keeps the day view
 * until its own home is built. Nothing is decided inside either screen, so neither can
 * show a block the other one's role was never given.
 */
export function Home() {
  const { profile } = useSession();

  if (profile === null) return <ClientPage />;
  if (isManager(profile)) return <ManagerHomeV2 />;
  if (profile.roles.includes("doctor")) return <DoctorHome />;
  if (profile.roles.includes("booking_employee")) return <DeskHome />;

  return <ClientPage />;
}
