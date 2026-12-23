import test from "node:test";
import assert from "node:assert/strict";

import { proxied } from "../src/lib/url.js";

/**
 * A picture is drawn through this origin or not at all.
 *
 * The API answers with both shapes: a relative path for some rows, and a full URL for a
 * route name rendered into an address. The absolute one used to be pasted behind the
 * proxy prefix, which produced `/api/proxyhttps://…` and a broken image beside a service
 * that had a picture.
 */

test("a relative API path goes through the proxy", () => {
  assert.equal(proxied("/api/v1/services/s1/photo"), "/api/proxy/services/s1/photo");
  assert.equal(proxied("/api/v1/providers/p1/logo?v=abc"), "/api/proxy/providers/p1/logo?v=abc");
});

test("an absolute address keeps only its path and query", () => {
  assert.equal(
    proxied("https://api.clinicflow.test/api/v1/services/s1/photo?v=abc123"),
    "/api/proxy/services/s1/photo?v=abc123",
  );
  assert.equal(proxied("http://127.0.0.1:8000/api/v1/doctors/d1/photo"), "/api/proxy/doctors/d1/photo");
});

test("nothing stays nothing", () => {
  assert.equal(proxied(null), null);
  assert.equal(proxied(undefined), null);
  assert.equal(proxied(""), null);
});

test("an address already drawn through the proxy is left alone", () => {
  // The session proxies the centre's logo once; a screen that proxies it again used to
  // ask for `/api/proxy/api/proxy/...`, which is a route nobody serves - the header logo
  // was a broken image while the same bytes drew fine elsewhere.
  assert.equal(proxied("/api/proxy/providers/p1/logo"), "/api/proxy/providers/p1/logo");
  assert.equal(proxied("/api/proxy/auth/me/photo?v=abc"), "/api/proxy/auth/me/photo?v=abc");
  assert.equal(proxied(proxied("/api/v1/providers/p1/logo?v=1")), proxied("/api/v1/providers/p1/logo?v=1"));
});

test("a path without the api prefix still goes through the proxy once", () => {
  // The platform deployment rewrites /api/v1 to /v1, so a route rendered there comes back
  // as `/v1/auth/me/photo`. The proxy adds /api/v1 itself, so the /v1 had to go: an
  // uploaded profile picture was stored in exactly this shape and drew as a broken image.
  assert.equal(proxied("/v1/auth/me/photo?v=14f0cba738cb"), "/api/proxy/auth/me/photo?v=14f0cba738cb");
  assert.equal(proxied("/v1/doctors/d1/photo"), "/api/proxy/doctors/d1/photo");
  assert.equal(
    proxied("https://clinic-azure-eta.vercel.app/v1/auth/me/photo?v=abc"),
    "/api/proxy/auth/me/photo?v=abc",
  );
  // A path that only looks like a prefix keeps its segment.
  assert.equal(proxied("/v1beta/thing"), "/api/proxy/v1beta/thing");
});
