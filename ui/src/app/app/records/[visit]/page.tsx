import RecordVisitClient from "./client";

// The visit's own page: the shell reads the address (the sidebar highlights where the
// person is), so it is drawn per request like the rest of `/app`.
export const instant = false;

export default async function RecordVisitPage({ params }: { params: Promise<{ visit: string }> }) {
  const { visit } = await params;

  return <RecordVisitClient visitId={visit} />;
}
