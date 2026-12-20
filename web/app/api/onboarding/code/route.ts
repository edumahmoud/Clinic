import { NextResponse } from "next/server";

import { apiFetch } from "@/lib/api";

type CodeResponse = {
  phone: string;
  next: string;
  sent: boolean;
  delivery: string;
  demo_code?: string;
};

/** The code step carries no session: it is keyed by the number itself. */
export async function POST(request: Request) {
  const body = (await request.json().catch(() => null)) as { phone?: string } | null;

  if (body?.phone === undefined) {
    return NextResponse.json({ ok: false, reason: "invalid_body" }, { status: 422 });
  }

  const result = await apiFetch<CodeResponse>("/api/v1/auth/onboarding/code", {
    method: "POST",
    body: { phone: body.phone },
  });

  if (!result.ok) {
    return NextResponse.json(
      { ok: false, status: result.status, message: result.message, errors: result.errors },
      { status: result.status === 0 ? 503 : result.status },
    );
  }

  return NextResponse.json({
    ok: true,
    sent: result.data.sent,
    delivery: result.data.delivery,
    demoCode: result.data.demo_code ?? null,
  });
}
