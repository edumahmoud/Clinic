import type { NextConfig } from "next";

/**
 * The UI talks to the Laravel API on its own origin.
 *
 * One rewrite, so the browser never needs a second host or a CORS exception: the
 * session cookie the API sets is first-party, and a signed-in request is the same
 * request the API would have answered directly.
 */
const apiBase = process.env.API_BASE_URL ?? "http://127.0.0.1:8000";

// The dev server is reached through a preview host while the app is built: Next.js
// blocks its own dev assets from another origin unless that origin is named, and a
// blocked asset is a screen that never leaves its loading state. Only the hosts an
// environment names are allowed; a production build has none.
const devOrigins = (process.env.DEV_ORIGIN ?? "")
  .split(",")
  .map((origin) => origin.trim())
  .filter(Boolean);

const nextConfig: NextConfig = {
  /* config options here */
  allowedDevOrigins: devOrigins.length === 0 ? undefined : devOrigins,
  cacheComponents: true,
  devIndicators: false,
  partialPrefetching: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async rewrites() {
    return [
      {
        source: "/api/v1/:path*",
        destination: `${apiBase}/api/v1/:path*`,
      },
      // The address a browser asks for on its own, before it reads any declared icon.
      // It answered 404, so the tab's icon arrived only after the page had parsed and
      // the link tags had been read - one of the two reasons it blinked.
      { source: "/favicon.ico", destination: "/icon" },
    ];
  },
};

export default nextConfig;
