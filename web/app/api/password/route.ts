import { cookies } from "next/headers";
import { NextResponse } from "next/server";

import { apiFetch } from "@/lib/api";
import { TOKEN_COOKIE } from "@/lib/prefs";

export async function POST(request: Request) {
  const jar = await cookies();
  const token = jar.get(TOKEN_COOKIE)?.value ?? null;

  if (token === null) {
    return NextResponse.json({ ok: false, reason: "unauthenticated" }, { status: 401 });
  }

  const body = (await request.json().catch(() => null)) as
    | { current_password?: string; password?: string }
    | null;

  if (body?.current_password === undefined || body.password === undefined) {
    return NextResponse.json({ ok: false, reason: "invalid_body" }, { status: 422 });
  }

  const result = await apiFetch("/api/v1/auth/password", {
    method: "POST",
    token,
    body: { current_password: body.current_password, password: body.password },
  });

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, status: result.status, message: result.message, errors: result.errors },
      { status: result.status === 0 ? 503 : result.status },
    );
  }

  return NextResponse.json({ ok: true });
}
