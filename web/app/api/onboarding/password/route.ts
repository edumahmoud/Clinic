import { cookies } from "next/headers";
import { NextResponse } from "next/server";

import { apiFetch } from "@/lib/api";
import { COOKIE_MAX_AGE, TOKEN_COOKIE } from "@/lib/prefs";

type PasswordResponse = { token: string; next: string | null };

export async function POST(request: Request) {
  const jar = await cookies();
  const token = jar.get(TOKEN_COOKIE)?.value ?? null;

  if (token === null) {
    return NextResponse.json({ ok: false, reason: "unauthenticated" }, { status: 401 });
  }

  const body = (await request.json().catch(() => null)) as
    | { password?: string; password_confirmation?: string }
    | null;

  if (body?.password === undefined || body.password_confirmation === undefined) {
    return NextResponse.json({ ok: false, reason: "invalid_body" }, { status: 422 });
  }

  const result = await apiFetch<PasswordResponse>("/api/v1/auth/onboarding/password", {
    method: "POST",
    token,
    body: { password: body.password, password_confirmation: body.password_confirmation },
  });

  if (!result.ok) {
    return NextResponse.json(
      {
        ok: false,
        status: result.status,
        message: result.message,
        errors: result.errors,
        reason: result.reason,
      },
      { status: result.status === 0 ? 503 : result.status },
    );
  }

  const response = NextResponse.json({ ok: true, next: "/app" });

  response.cookies.set({
    name: TOKEN_COOKIE,
    value: result.data.token,
    httpOnly: true,
    sameSite: "lax",
    secure: process.env.NODE_ENV === "production",
    path: "/",
    maxAge: COOKIE_MAX_AGE,
  });

  return response;
}
