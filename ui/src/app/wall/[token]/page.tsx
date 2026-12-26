import type { Metadata } from "next";
import { WallScreen } from "./screen";

/**
 * The waiting room, opened by its own link rather than by a session.
 *
 * This page is what a monitor by a door loads: no sign-in, no console, nothing to click.
 * The token in the address is the whole of what it knows, and the page asks for nothing
 * else - so the browser on the wall holds no account that can expire at midnight.
 */

// Nothing here may be prerendered or cached: the address is a token, and a page built at
// deploy time would be a page for a token nobody had yet. This is the project's own way
// of saying so - the same flag the patient file uses for its own address.
export const instant = false;

// The token is in the URL, so the page must not let it travel: no referrer to anything it
// ever links to, and no search engine that could put a centre's queue in an index.
export const metadata: Metadata = {
  referrer: "no-referrer",
  robots: { index: false, follow: false },
};

export default async function WallPage({ params }: { params: Promise<{ token: string }> }) {
  const { token } = await params;

  return <WallScreen token={token} />;
}
