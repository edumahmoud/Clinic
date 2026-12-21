import { NextResponse } from 'next/server';

/**
 * Sign-in, held on this side.
 *
 * The browser never keeps the token: the API answers with one, this route puts it in an
 * httpOnly cookie, and every server render sends it back as a bearer. That works whether
 * or not the API treats this origin as stateful, and it keeps the credential out of the
 * page.
 */
const base = (): string => process.env.API_BASE_URL ?? 'http://127.0.0.1:8000';

type Body = { email?: unknown; password?: unknown };

export async function POST(request: Request): Promise<NextResponse> {
  const body = (await request.json().catch(() => null)) as Body | null;
  const email = typeof body?.email === 'string' ? body.email.trim() : '';
  const password = typeof body?.password === 'string' ? body.password : '';

  if (email === '' || password === '') {
    return NextResponse.json({ ok: false, reason: 'invalid' }, { status: 400 });
  }

  let answer: Response;

  try {
    answer = await fetch(`${base()}/api/v1/auth/login`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
      cache: 'no-store',
    });
  } catch {
    return NextResponse.json({ ok: false, reason: 'unreachable' }, { status: 502 });
  }

  const payload = (await answer.json().catch(() => ({}))) as { token?: unknown; next?: unknown; error?: unknown };

  // A code that never left the building is a real failure, not a sign-in waiting for one:
  // the desk is told the code was not sent and can try again, instead of being sent on to a
  // verification screen that would wait for a code no phone will receive.
  if (payload.error === 'code_not_sent') {
    return NextResponse.json({ ok: false, reason: 'code_not_sent' }, { status: 502 });
  }

  if (!answer.ok) {
    const reason =
      answer.status === 429 ? 'throttled' : answer.status === 403 ? 'inactive' : 'credentials';

    return NextResponse.json({ ok: false, reason }, { status: answer.status });
  }

  // An account still owing its first password gets a token for that flow alone; holding
  // it here would sign the person in to screens the API refuses, so it is not kept.
  if (typeof payload.next === 'string' && payload.next !== '') {
    return NextResponse.json({ ok: false, reason: 'onboarding', step: payload.next }, { status: 409 });
  }

  if (typeof payload.token !== 'string' || payload.token === '') {
    return NextResponse.json({ ok: false, reason: 'unreachable' }, { status: 502 });
  }

  const response = NextResponse.json({ ok: true });
  response.cookies.set('clinic_session', payload.token, {
    httpOnly: true,
    sameSite: 'lax',
    path: '/',
    secure: process.env.NODE_ENV === 'production',
    maxAge: 60 * 60 * 8,
  });

  return response;
}

export async function DELETE(): Promise<NextResponse> {
  const response = NextResponse.json({ ok: true });
  response.cookies.delete('clinic_session');

  return response;
}
