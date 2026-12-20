import { NextResponse } from "next/server";

import { apiFetch } from "@/lib/api";
import { COOKIE_MAX_AGE, TOKEN_COOKIE } from "@/lib/prefs";

type VerifyResponse = { token: string; next: string | null };

export async function POST(request: Request) {
  const body = (await request.json().catch(() => null)) as { phone?: string; code?: string } | null;

  if (body?.phone === undefined || body?.code === undefined) {
    return NextResponse.json({ ok: false, reason: "invalid_body" }, { status: 422 });
  }

  const result = await apiFetch<VerifyResponse>("/api/v1/auth/onboarding/verify", {
    method: "POST",
    body: { phone: body.phone, code: body.code },
  });

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, status: result.status, message: result.message, errors: result.errors },
      { status: result.status === 0 ? 503 : result.status },
    );
  }

  const response = NextResponse.json({ ok: true, next: "/password" });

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
