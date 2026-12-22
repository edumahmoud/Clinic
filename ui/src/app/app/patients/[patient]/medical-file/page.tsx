import PatientMedicalFileClient from "./client";

export default async function PatientMedicalFilePage({
  params,
}: {
  params: Promise<{ patient: string }>;
}) {
  const { patient } = await params;

  return <PatientMedicalFileClient patientId={patient} />;
}
