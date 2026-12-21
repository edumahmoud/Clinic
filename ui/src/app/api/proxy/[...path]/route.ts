import { NextResponse } from 'next/server';
import { onboardingTokenFromCookies, sessionTokenFromCookies } from '@/lib/session';

/**
 * The browser's way in, with the credential kept here.
 *
 * A form in the browser cannot carry the httpOnly token, so it posts to this route and
 * this route adds it. Nothing secret reaches the page.
 */
const base = (): string => process.env.API_BASE_URL ?? 'http://127.0.0.1:8000';

const forward = async (request: Request, path: string[]): Promise<NextResponse> => {
  // The session's token when there is one, and the first sign-in's while the account is
  // still held: the API decides what each of them may reach. The onboarding routes take
  // the first sign-in's token ahead of the session one, because that is the only
  // credential the API accepts while a step is still owed.
  const onboarding = path[0] === 'auth' && path[1] === 'onboarding';
  const token = onboarding
    ? ((await onboardingTokenFromCookies()) ?? (await sessionTokenFromCookies()))
    : ((await sessionTokenFromCookies()) ?? (await onboardingTokenFromCookies()));
  const url = new URL(request.url);
  const target = `${base()}/api/v1/${path.join('/')}${url.search}`;
  const contentType = request.headers.get('content-type') ?? '';
  const body =
    request.method === 'GET' || request.method === 'DELETE'
      ? undefined
      : contentType.includes('multipart/form-data') || contentType.includes('application/octet-stream')
        ? await request.arrayBuffer()
        : await request.text();

  const answer = await fetch(target, {
    method: request.method,
    headers: {
      Accept: 'application/json',
      ...(body === undefined || body === '' ? {} : { 'Content-Type': contentType === '' ? 'application/json' : contentType }),
      ...(token === null ? {} : { authorization: `Bearer ${token}` }),
    },
    ...(body === undefined || body === '' ? {} : { body }),
    cache: 'no-store',
  });

  const text = await answer.text();

  return new NextResponse(text === '' ? '{}' : text, {
    status: answer.status,
    headers: { 'Content-Type': 'application/json' },
  });
};

export async function GET(request: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;

  return forward(request, path);
}

export async function POST(request: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;

  return forward(request, path);
}

export async function PUT(request: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;

  return forward(request, path);
}

export async function PATCH(request: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;

  return forward(request, path);
}

export async function DELETE(request: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;

  return forward(request, path);
}
