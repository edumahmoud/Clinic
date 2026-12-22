import PatientMedicalFileClient from "./client";

// The centre's shell reads the URL (the sidebar highlights the page the person is on),
// so this route is drawn per request like the other screens under `/app`, not from a
// build-time snapshot that does not know the patient in the address.
export const instant = false;

export default async function PatientMedicalFilePage({
  params,
}: {
  params: Promise<{ patient: string }>;
}) {
  const { patient } = await params;

  return <PatientMedicalFileClient patientId={patient} />;
}
