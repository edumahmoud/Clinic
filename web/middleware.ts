import { NextResponse, type NextRequest } from "next/server";

import { TOKEN_COOKIE } from "@/lib/cookies";

/** A screen behind the session never renders without one: the cookie is the only
 * thing this edge can check, and the API checks the token again on every call. */
export function middleware(request: NextRequest) {
  const hasToken = request.cookies.get(TOKEN_COOKIE)?.value !== undefined;

  if (!hasToken) {
    const url = request.nextUrl.clone();
    url.pathname = "/login";
    url.search = "";

    return NextResponse.redirect(url);
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/app", "/app/:path*", "/onboarding", "/password"],
};
