import { cookies } from "next/headers";
import { NextResponse } from "next/server";

import { apiFetch } from "@/lib/api";
import { COOKIE_MAX_AGE, TOKEN_COOKIE } from "@/lib/prefs";

type TokenResponse = {
  user: { id: string; name: string; email: string | null; phone: string | null };
  token: string;
  next: string | null;
};

/** Where a signed-in account goes next, from the step it still owes. */
function nextPath(next: string | null | undefined): string {
  if (next === "phone" || next === "code") {
    return "/onboarding";
  }

  if (next === "password") {
    return "/password";
  }

  return "/app";
}

export async function POST(request: Request) {
  const body = (await request.json().catch(() => null)) as { email?: string; password?: string } | null;

  if (body?.email === undefined || body?.password === undefined) {
    return NextResponse.json({ ok: false, reason: "invalid_body" }, { status: 422 });
  }

  const result = await apiFetch<TokenResponse>("/api/v1/auth/token", {
    method: "POST",
    body: { email: body.email, password: body.password },
  });

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, status: result.status, message: result.message, errors: result.errors },
      { status: result.status === 0 ? 503 : result.status },
    );
  }

  const response = NextResponse.json({ ok: true, next: nextPath(result.data.next) });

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

export async function DELETE() {
  const jar = await cookies();
  const token = jar.get(TOKEN_COOKIE)?.value ?? null;

  if (token !== null) {
    await apiFetch("/api/v1/auth/logout", { method: "POST", token });
  }

  const response = NextResponse.json({ ok: true });
  response.cookies.set({ name: TOKEN_COOKIE, value: "", path: "/", maxAge: 0 });

  return response;
}
