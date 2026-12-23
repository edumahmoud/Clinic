import ClientPage from "./client";

export const instant = false;

export default async function Page({ params }: { params: Promise<{ patient: string }> }) {
  const { patient } = await params;

  return <ClientPage patientId={patient} />;
}
