/**
 * The tab's icon, from the centre's own identity.
 *
 * A favicon in `public/` is one file for every deployment and every centre. This is a
 * route instead: it asks the API which centre this is, and answers with that centre's
 * logo - the same bytes the header and the sign-in screen draw - or, when the centre has
 * uploaded none, with its initial on its own colour.
 *
 * The answer is cached briefly: long enough that a browser asking for four sizes does
 * not mean four round trips, short enough that a logo replaced in settings shows up
 * without anyone clearing a cache.
 */
const base = (): string => process.env.API_BASE_URL ?? "http://127.0.0.1:8000";

interface Branding {
  provider_id?: string | null;
  name_ar?: string | null;
  display_name?: string | null;
  color?: string | null;
  logo_url?: string | null;
}

/** The first letter of the centre's name, which is what the app draws when there is no logo. */
const initial = (name: string): string => {
  const clean = name.replace(/^مركز\s+/, "").trim();
  const first = clean.split(/\s+/).filter(Boolean)[0] ?? "";

  return first.slice(0, 1) || "م";
};

/**
 * The tab's mark: a letter on a colour.
 *
 * A centre that has not chosen a colour yet is drawn in ink on a neutral tile, not on a
 * brand colour the deployment invented: the console's own default is the fallback for a
 * centre that exists, and a deployment with no centre at all gets no identity at all.
 */
const mark = (letter: string, colour: string, ink: string): string =>
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="${colour}"/>` +
  `<text x="32" y="45" font-family="system-ui, sans-serif" font-size="34" font-weight="700" text-anchor="middle" fill="${ink}">${letter}</text></svg>`;

export async function GET(request: Request): Promise<Response> {
  const size = Math.min(Math.max(Number(new URL(request.url).searchParams.get("size") ?? "32") || 32, 16), 512);

  const branding = await fetch(`${base()}/api/v1/branding`, { cache: "no-store" })
    .then((answer) => (answer.ok ? (answer.json() as Promise<Branding>) : null))
    .catch(() => null);

  const logo = branding?.logo_url ?? null;

  if (typeof logo === "string" && logo !== "") {
    const absolute = logo.startsWith("http") ? logo : `${base()}${logo}`;
    const picture = await fetch(absolute, { cache: "no-store" }).catch(() => null);

    if (picture !== null && picture.ok) {
      const bytes = await picture.arrayBuffer();
      const type = picture.headers.get("content-type") ?? "image/png";

      return new Response(bytes, {
        status: 200,
        headers: {
          "Content-Type": type,
          "Cache-Control": "public, max-age=86400, s-maxage=86400, stale-while-revalidate=604800",
        },
      });
    }
  }

  // A deployment with no centre has no identity to wear: a neutral tile, not a brand.
  const hasCentre = typeof branding?.provider_id === "string" && branding.provider_id !== "";

  if (!hasCentre) {
    const neutral = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#eef1ef"/><rect x="20" y="20" width="24" height="24" rx="6" fill="#9aa7a0"/></svg>`;

    return new Response(neutral, {
      status: 200,
      headers: {
        "Content-Type": "image/svg+xml",
        "Cache-Control": "public, max-age=300, s-maxage=300",
        "X-Icon-Size": String(size),
      },
    });
  }

  const colour = branding?.color ?? "#2f6455";
  const name = branding?.name_ar ?? branding?.display_name ?? "";
  const svg = mark(initial(name), colour, "#ffffff");

  return new Response(svg, {
    status: 200,
    headers: {
      "Content-Type": "image/svg+xml",
      "Cache-Control": "public, max-age=86400, s-maxage=86400, stale-while-revalidate=604800",
      "X-Icon-Size": String(size),
    },
  });
}
