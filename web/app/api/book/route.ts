import { NextResponse } from 'next/server';
import { cookies } from 'next/headers';
import { ApiError, SESSION_COOKIE, apiFetch } from '@/lib/api';

type Booking = { appointment_id?: string; booking_reference?: string; status?: string; reason?: string };
type Patient = { patient: { id: string } };

function baseUrl(): string {
  return (process.env.API_BASE_URL ?? '').replace(/\/$/, '');
}

/**
 * The booking BFF.
 *
 * The token stays in the httpOnly cookie: this handler reads the caller's own patient
 * record, then books the slot with an Idempotency-Key so a double submit cannot
 * become two appointments.
 */
export async function POST(request: Request): Promise<NextResponse> {
  const cookieStore = await cookies();
  const token = cookieStore.get(SESSION_COOKIE)?.value;

  if (token === undefined) {
    return NextResponse.json({ reason: 'not_signed_in' }, { status: 401 });
  }

  const payload = (await request.json()) as { slot_id?: string; idempotency_key?: string };

  if (payload.slot_id === undefined || payload.slot_id === '') {
    return NextResponse.json({ reason: 'slot_required' }, { status: 422 });
  }

  let patientId: string;

  try {
    const patient = await apiFetch<Patient>('/api/v1/me/patient', {}, token);
    patientId = patient.patient.id;
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 404) {
      return NextResponse.json({ reason: 'patient_profile_required' }, { status: 409 });
    }

    return NextResponse.json({ reason: 'patient_profile_unavailable' }, { status: 502 });
  }

  const idempotencyKey = payload.idempotency_key ?? crypto.randomUUID();

  const response = await fetch(`${baseUrl()}/api/v1/appointments`, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: `Bearer ${token}`,
      'Idempotency-Key': idempotencyKey,
    },
    body: JSON.stringify({ slot_id: payload.slot_id, patient_id: patientId }),
    cache: 'no-store',
  });

  const body = (await response.json()) as Booking;

  if (!response.ok) {
    return NextResponse.json(
      { reason: body.reason ?? 'booking_failed', status: response.status },
      { status: response.status },
    );
  }

  return NextResponse.json({
    appointment_id: body.appointment_id ?? null,
    booking_reference: body.booking_reference ?? null,
    status: body.status ?? null,
  });
}
