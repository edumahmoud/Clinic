import { NextResponse } from 'next/server';
import { SESSION_COOKIE } from '@/lib/api';

const MAX_AGE_SECONDS = 60 * 60 * 8;

type TokenResponse = { token?: string; message?: string };

/**
 * The BFF sign-in: the browser posts credentials here, this handler exchanges them
 * for a bearer token and keeps the token in an httpOnly cookie. The token never
 * reaches client JavaScript.
 */
export async function POST(request: Request): Promise<NextResponse> {
  const baseUrl = process.env.API_BASE_URL;

  if (baseUrl === undefined || baseUrl === '') {
    return NextResponse.json({ message: 'API_BASE_URL is not configured.' }, { status: 500 });
  }

  const payload = (await request.json()) as { email?: string; password?: string };

  const response = await fetch(`${baseUrl.replace(/\/$/, '')}/api/v1/auth/token`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: payload.email ?? '', password: payload.password ?? '' }),
    cache: 'no-store',
  });

  const body = (await response.json()) as TokenResponse;

  if (!response.ok || body.token === undefined) {
    return NextResponse.json({ message: body.message ?? 'Sign in failed.' }, { status: response.status });
  }

  const next = NextResponse.json({ status: 'signed_in' });

  next.cookies.set(SESSION_COOKIE, body.token, {
    httpOnly: true,
    sameSite: 'lax',
    secure: process.env.NODE_ENV === 'production',
    path: '/',
    maxAge: MAX_AGE_SECONDS,
  });

  return next;
}

export async function DELETE(): Promise<NextResponse> {
  const next = NextResponse.json({ status: 'signed_out' });

  next.cookies.delete(SESSION_COOKIE);

  return next;
}
