import CentreSignIn from "./client";

/**
 * A centre's own door, addressed by its code.
 *
 * The code is read on the server and handed to the screen, which asks the API which centre
 * it names: a door drawn from a build-time snapshot would show yesterday's name and colour.
 * It blocks rather than streaming a placeholder, because a door that first draws one
 * institution and then another is worse than a door that takes a moment.
 */

export const instant = false;

export default async function CentrePage({ params }: { params: Promise<{ code: string }> }) {
  const { code } = await params;

  return <CentreSignIn code={code} />;
}
