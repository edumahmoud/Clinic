import { NextResponse, type NextRequest } from "next/server";
import { firstRunDestination } from "@/lib/first-run.js";

/**
 * The first-run doors, closed on the server once their work is done.
 *
 * Hiding the wizard in the browser is not enough: a link, a bookmark or a reload would
 * still open it. This runs before the page is sent, asks the API the same questions the
 * screens ask - is the deployment set up, who is signed in, which centres do they work
 * in - and answers with a redirect instead of the wizard when there is nothing left to do.
 *
 * The writes behind both screens enforce their own rules: `POST setup/admin` answers 403
 * `setup_complete` the moment an account exists, and creating a centre needs a session.
 */

const base = (): string => process.env.API_BASE_URL ?? "http://127.0.0.1:8000";

interface Facts {
  needsSetup: boolean | null;
  signedIn: boolean;
  membershipCount: number;
}

const needsSetup = async (): Promise<boolean | null> =>
  fetch(`${base()}/api/v1/setup/status`, { cache: "no-store" })
    .then(async (answer) => {
      if (!answer.ok) return null;

      const body = (await answer.json()) as { needs_setup?: unknown };

      return body.needs_setup === true;
    })
    .catch(() => null);

const readFacts = async (token: string | null): Promise<Omit<Facts, "needsSetup">> => {
  if (token === null) return { signedIn: false, membershipCount: 0 };

  const auth = { Accept: "application/json", authorization: `Bearer ${token}` };
  const me = await fetch(`${base()}/api/v1/auth/me`, { headers: auth, cache: "no-store" }).catch(() => null);

  // The API said no session, or did not answer at all: nothing here can be concluded
  // about a membership, so the account is treated as not signed in for this decision.
  if (me === null || !me.ok) return { signedIn: false, membershipCount: 0 };

  const memberships = await fetch(`${base()}/api/v1/me/memberships`, { headers: auth, cache: "no-store" })
    .then(async (answer) =>
      answer.ok ? ((await answer.json()) as { data?: Array<{ membership_status?: unknown }> }) : { data: [] },
    )
    .catch(() => ({ data: [] }));

  const active = (memberships.data ?? []).filter((row) => row.membership_status === "active").length;

  return { signedIn: true, membershipCount: active };
};

export async function proxy(request: NextRequest): Promise<NextResponse> {
  const token = request.cookies.get("clinic_session")?.value ?? null;
  const facts = await readFacts(token);
  const kind = request.nextUrl.pathname === "/setup" ? "setup" : "start";
  const state: Facts =
    kind === "setup"
      ? { ...facts, needsSetup: await needsSetup() }
      : { ...facts, needsSetup: false };
  const target = firstRunDestination(kind, state);

  if (target === null) return NextResponse.next();

  return NextResponse.redirect(new URL(target, request.url));
}

export const config = {
  matcher: ["/setup", "/start"],
};
