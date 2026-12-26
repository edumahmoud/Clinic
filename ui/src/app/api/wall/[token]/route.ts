import { NextResponse } from "next/server";

/**
 * The wall screen's one read, forwarded to the API without a session.
 *
 * The monitor's browser talks only to this origin, and the API's address stays on the
 * server, as it does for every other screen. The token is passed through untouched: it is
 * not logged, not stored, and not echoed back in an error.
 */
export async function GET(_request: Request, context: { params: Promise<{ token: string }> }) {
  const { token } = await context.params;
  const base = process.env.API_BASE_URL ?? "http://127.0.0.1:8000";

  const answer = await fetch(`${base.replace(/\/$/, "")}/api/v1/display/${encodeURIComponent(token)}`, {
    cache: "no-store",
    headers: { Accept: "application/json" },
  }).catch(() => null);

  if (answer === null) {
    return NextResponse.json({ reason: "unreachable" }, { status: 502 });
  }

  const body = await answer.text();

  return new NextResponse(body, {
    status: answer.status,
    headers: {
      "Content-Type": "application/json",
      "Cache-Control": "no-store, max-age=0",
      "Referrer-Policy": "no-referrer",
    },
  });
}
