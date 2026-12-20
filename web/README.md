# ClinicFlow web

The clinic's browser surface. Next.js (App Router) and TypeScript, over the Laravel API
in the repository root. The API is the only backend: this app holds no business rule of
its own.

## Running it

```bash
cp .env.example .env.local     # API_BASE_URL points at the Laravel app
npm install
npm run dev                    # http://localhost:3000
```

```bash
npm run build                  # production build, type-checked
npm start
npm run typecheck
```

## How the session works

The browser never calls the API and never sees a token.

1. `POST /api/session` (a route handler in this app) calls `POST /api/v1/auth/token` on the
   API, then writes the bearer token into an `httpOnly`, `SameSite=Lax` cookie.
2. Every server component and route handler forwards that cookie's token as
   `Authorization: Bearer …`.
3. `middleware.ts` refuses to render an `/app`, `/onboarding` or `/password` screen without
   the cookie; the API checks the token again on every call, and answers `403` with the
   step an account still owes (`phone_unverified`, `password_change_required`), which the
   layouts turn into a redirect.

Nothing is kept in `localStorage`. Signing out revokes the token at the API and clears the
cookie.

## Screens and the API

| Screen | Route | API |
| --- | --- | --- |
| Sign in | `/login` | `POST /auth/token` |
| First sign-in | `/onboarding` | `POST /auth/onboarding/code`, `/verify`, `/password` |
| Replace the temporary password | `/password` | `POST /auth/password` |
| Workspace | `/app` | `GET /auth/me`, `GET /me/memberships`, `GET /me/notifications` |

A section joins the sidebar (`lib/nav.ts`) the day its page exists, so the chrome never
links to a page that is not there.

## Look and language

`app/globals.css` holds the tokens, ported from the Flutter theme
(`lib/core/theme/app_theme.dart`): the same palette, spacing scale, radii and typeface
(IBM Plex Sans Arabic). Components use semantic classes only (`bg-surface`, `text-ink`,
`border-line`, `bg-brand`), never a hex value.

Arabic (`ar`), Egyptian Arabic (`ar-EG`) and English (`en`) are cookie-selected, and the
document's `dir` follows the language on the server. Layout uses logical properties
(`ms`/`me`, `ps`/`pe`, `start`/`end`), so a screen mirrors without a second stylesheet.
The theme (light/dark) and the accent colour are cookies too, applied to `<html>` before
the first paint.
