# ClinicFlow web

Next.js (App Router) + TypeScript strict. Arabic is the default locale, English is the
second; direction comes from the locale through `<html dir>`, never from ad-hoc CSS.

## What exists

- `app/[locale]/` — the routed application. `middleware.ts` sends a bare path to `/ar`
  and prefixes an unknown first segment with the default locale.
- `lib/i18n.ts` — the locale list, direction helper and the two dictionaries.
- `app/globals.css` — the design tokens: teal green, white cards, a 390 × 844 mobile
  frame, and a system font stack that renders Arabic.
- `app/api/session/route.ts` — the BFF sign-in. It exchanges email and password for a
  bearer token at `POST /api/v1/auth/token` and keeps the token in an **httpOnly**
  cookie; the browser never holds it.
- `lib/api.ts` — the server-side API client. Every read is a server component or a
  route handler, so the token never reaches client JavaScript.
- Screens: home, sign in, provider list, one provider's offerings, availability for
  one offering, and the confirmation step.

## Running it

```bash
cd web
npm install
API_BASE_URL=http://127.0.0.1:8000 npm run dev
```

`API_BASE_URL` is the Laravel API root; without it the BFF refuses to start rather
than silently calling nothing.

## Checks

```bash
npm run typecheck
npm run lint
npm run build
```

## Not built yet

The booking call itself: it needs the caller's patient record id and the API does not
expose it yet. The confirmation screen says so instead of inventing one.
