import { redirect } from "next/navigation";

import { AppShell } from "@/components/app-shell";
import { navFor } from "@/lib/nav";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession, readUnreadCount } from "@/lib/session";

export default async function AppLayout({ children }: { children: React.ReactNode }) {
  const session = await readSession();

  if (session.kind === "anonymous") {
    redirect("/login");
  }

  if (session.kind === "blocked") {
    redirect(session.blocked === "phone" ? "/onboarding" : "/password");
  }

  const [memberships, unread, prefs] = await Promise.all([
    readMemberships(session.token),
    readUnreadCount(session.token),
    readPrefs(),
  ]);

  return (
    <AppShell
      user={session.user}
      memberships={memberships}
      unread={unread}
      prefs={prefs}
      nav={navFor(memberships, session.user.platform_admin === true)}
    >
      {children}
    </AppShell>
  );
}
