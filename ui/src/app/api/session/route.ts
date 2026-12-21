import { NextResponse } from 'next/server';
import { ONBOARDING_COOKIE, SESSION_COOKIE } from '@/lib/session';

/**
 * Sign-in, held on this side.
 *
 * The browser never keeps the token: the API answers with one, this route puts it in an
 * httpOnly cookie, and every server render sends it back as a bearer. That works whether
 * or not the API treats this origin as stateful, and it keeps the credential out of the
 * page.
 *
 * An account still owing its first password is a different door: the token it earns
 * opens that flow and nothing else, so it is kept in the onboarding cookie instead -
 * never in the session one, or the app's screens would be handed a credential the API
 * refuses on every route.
 */
const base = (): string => process.env.API_BASE_URL ?? 'http://127.0.0.1:8000';

type Body = { email?: unknown; password?: unknown };

type Answer = {
  token?: unknown;
  next?: unknown;
  reason?: unknown;
  user?: { phone?: unknown; platform_admin?: unknown } | null;
};

const keep = (response: NextResponse, name: string, token: string): void => {
  response.cookies.set(name, token, {
    httpOnly: true,
    sameSite: 'lax',
    path: '/',
    secure: process.env.NODE_ENV === 'production',
    maxAge: 60 * 60 * 8,
  });
};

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

  const payload = (await answer.json().catch(() => ({}))) as Answer & { error?: unknown };

  // A code that never left the building is a real failure, not a sign-in waiting for one:
  // the desk is told the code was not sent and can try again, instead of being sent on to
  // a verification screen that would wait for a code no phone will receive.
  if (payload.error === 'code_not_sent') {
    return NextResponse.json({ ok: false, reason: 'code_not_sent' }, { status: 502 });
  }

  if (!answer.ok) {
    const code = typeof payload.reason === 'string' ? payload.reason : '';

    // An address with no account and a wrong password are different answers. On a
    // deployment with nobody in it yet the first one is not a mistake at all: there is
    // nothing to sign in to, so the person is sent to the screen that starts it.
    if (code === 'account_not_found') {
      const setup = await fetch(`${base()}/api/v1/setup/status`, { cache: 'no-store' })
        .then(async (state) => (state.ok ? ((await state.json()) as { needs_setup?: unknown }) : { needs_setup: false }))
        .catch(() => ({ needs_setup: false }));

      return NextResponse.json(
        { ok: false, reason: setup.needs_setup === true ? 'needs_setup' : 'account_not_found' },
        { status: setup.needs_setup === true ? 409 : 422 },
      );
    }

    if (code === 'bad_password') {
      return NextResponse.json({ ok: false, reason: 'bad_password' }, { status: 422 });
    }

    const reason =
      answer.status === 429 ? 'throttled' : answer.status === 403 ? 'inactive' : 'credentials';

    return NextResponse.json({ ok: false, reason }, { status: answer.status });
  }

  const token = typeof payload.token === 'string' ? payload.token : '';

  if (token === '') {
    return NextResponse.json({ ok: false, reason: 'unreachable' }, { status: 502 });
  }

  // The account owes a step before the app opens: the flow's own token is kept, and the
  // answer says where to go.
  if (typeof payload.next === 'string' && payload.next !== '') {
    const phone = typeof payload.user?.phone === 'string' ? payload.user.phone : null;
    const response = NextResponse.json(
      { ok: false, reason: 'onboarding', step: payload.next, phone },
      { status: 409 },
    );

    keep(response, ONBOARDING_COOKIE, token);

    return response;
  }

  // The web is the staff's surface. A patient signs in from the ClinicFlow app, and the
  // API keeps serving that app exactly as before; what this route refuses is handing a
  // patient's session to a browser. The test is the account's role, not the absence of a
  // membership: an administrator who has not made their centre yet is staff and must get
  // in, or finishing the setup would lock them out of their own deployment.
  const [patientProfile, memberships] = await Promise.all([
    fetch(`${base()}/api/v1/me/patient`, {
      headers: { Accept: 'application/json', authorization: `Bearer ${token}` },
      cache: 'no-store',
    })
      .then((answer) => answer.ok)
      .catch(() => false),
    fetch(`${base()}/api/v1/me/memberships`, {
      headers: { Accept: 'application/json', authorization: `Bearer ${token}` },
      cache: 'no-store',
    })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as { data?: unknown[] }) : { data: [] }))
      .catch(() => ({ data: [] })),
  ]);

  const staff = (memberships.data ?? []).length > 0 || payload.user?.platform_admin === true;

  if (patientProfile && !staff) {
    return NextResponse.json({ ok: false, reason: 'patient_app_only' }, { status: 403 });
  }

  const response = NextResponse.json({ ok: true });
  response.cookies.delete(ONBOARDING_COOKIE);
  keep(response, SESSION_COOKIE, token);

  return response;
}

export async function DELETE(): Promise<NextResponse> {
  const response = NextResponse.json({ ok: true });
  response.cookies.delete(SESSION_COOKIE);
  response.cookies.delete(ONBOARDING_COOKIE);

  return response;
}
