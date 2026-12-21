# Patient picture, branch hours, and the branches a patient may read

Three answers the mobile client depends on, and the shape each one keeps.

## The patient's picture

`POST /api/v1/auth/patient/photo` (multipart, field `photo`, jpeg/png/webp, ≤ 2 MB)
answers `{ "photo_url": "<absolute url>" }`.

The bytes are stored on the patient's row (`patient_photos`), not on a disk: the hosts
this runs on give a deployment no persistent filesystem, and a file written to one is
gone after the next cold start. `GET /api/v1/patients/{patient}/photo?v=<hash>` serves
them, needs no token, and answers `image/*` with `Cache-Control: public, max-age=86400`.
The `v` is the first twelve characters of the sha256 of the bytes, so a replaced picture
answers at a new URL and a client's cache cannot show the old face.

The URL is built from the router's own path and the host the request arrived on, never
from `APP_URL`: a deployment whose `APP_URL` carries the API prefix produced
`/api/api/v1/...` and a picture that never loaded.

Clearing is `DELETE /api/v1/auth/patient/photo` → `{ "photo_url": null }`; the old URL
answers 404 from then on, and `max-age` is a day, not a year, so that wait is bounded.

## Branch hours

`opening_hours` is a flat string per day: `{"sat": "09:00-17:00", "fri": "مغلق"}`.

The catalogue writes that shape. A row that carries an object per day
(`{"open": "09:00", "close": "17:00"}`) is still read, and answers in the flat shape —
casting it to a string was a 500 on every branch card.

## The branches a patient may read

`GET /api/v1/marketplace/providers/{provider}/branches` — any signed-in patient, no
membership in the centre, `401` without a token. Each item is the same
`BranchProfile::public` shape the centre's own staff read: `id`, `name`, `address`,
`address_line`, `city`, `phone`, `opening_hours`, `latitude`, `longitude`, `timezone`.

The catalogue's `GET /api/v1/providers/{provider}/branches` stays where it is: it needs a
membership, because it answers the centre's own working view.
