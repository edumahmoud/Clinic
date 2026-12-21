import type { NextConfig } from "next";

/**
 * The UI talks to the Laravel API on its own origin.
 *
 * One rewrite, so the browser never needs a second host or a CORS exception: the
 * session cookie the API sets is first-party, and a signed-in request is the same
 * request the API would have answered directly.
 */
const apiBase = process.env.API_BASE_URL ?? "http://127.0.0.1:8000";

const nextConfig: NextConfig = {
  /* config options here */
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
    ];
  },
};

export default nextConfig;
