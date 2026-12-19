# Deployment

Vercel builds this repository with the PHP runtime in `vercel.json`. The Framework
Preset has to stay **Other**: a `Container` preset builds the image instead, and a
Hobby account cannot push to the container registry. The image itself lives in
`docker/Dockerfile`, never in the root, because a root Dockerfile makes Vercel pick the
container path over `vercel.json`.

Behind the platform proxy, set `TRUSTED_PROXIES` (Vercel's addresses are not fixed, so `*`).
