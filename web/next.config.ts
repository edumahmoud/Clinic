import type { NextConfig } from 'next';

const config: NextConfig = {
  // The web client talks to the API through its own BFF routes; the browser never
  // holds the bearer token.
  reactStrictMode: true,
};

export default config;
