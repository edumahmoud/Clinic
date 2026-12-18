# HTTP smoke journey

One script that walks the whole backend the way a client would, and prints what
actually came back.

```bash
# from the repository root, with the app serving on 127.0.0.1:8000
php artisan serve --port=8000 &
BASE_URL=http://127.0.0.1:8000 ./scripts/smoke-journey/run.sh
```

What it does: registers a clinic account and a patient account, onboards a provider
over HTTP, browses the marketplace with no membership, books a slot, races a second
booking of the same slot (expects 409), replays the first booking with the same
idempotency key (expects one appointment), approves it as the clinic, drains the
outbox, reads both inboxes and the three reports.

Exit code is 0 even when a step returns an unexpected status: the point is the
record, and the summary prints how many were unexpected. `--strict` fails on the
first one.

## Why it seeds

The catalogue has no HTTP write surface yet: there is no route to create a branch,
a service, an offering, a schedule or slots. `php artisan smoke:seed` fills those in
so the booking and reporting half can be exercised over real HTTP. Set `SEED=0` and
pass `OFFERING_ID`, `PATIENT_ID` and `SLOT_ONE` to run against a provider that
already has inventory.
