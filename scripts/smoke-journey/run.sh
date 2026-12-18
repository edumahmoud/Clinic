#!/usr/bin/env bash
#
# One end-to-end journey over real HTTP: register, onboard a provider, browse the
# marketplace, book, race a duplicate, replay an idempotency key, approve, read the
# inboxes, and read the reports.
#
# It prints what actually came back — status code and the fields that matter — and
# keeps going when a step fails, so a failing run is a record of where the surface
# breaks rather than a stack trace.
#
#   BASE_URL=http://127.0.0.1:8000 ./scripts/smoke-journey/run.sh
#
# The catalogue (branch, service, offering, slots) has no HTTP write surface yet, so
# `smoke:seed` fills it in. Set SEED=0 to skip that when the provider already has
# offerings. Exit code is 0 unless a request could not be made at all; pass --strict
# to fail on the first unexpected status.

set -uo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
SEED="${SEED:-1}"
STRICT=0
[ "${1:-}" = "--strict" ] && STRICT=1

SUFFIX="$(date -u +%H%M%S)$(printf '%04d' $((RANDOM % 10000)))"
CLINIC_EMAIL="clinic.${SUFFIX}@example.test"
PATIENT_EMAIL="patient.${SUFFIX}@example.test"
PASSWORD='Smoke!Passw0rd2026'

FAILURES=0
STEP=0

say() { printf '\n== %s\n' "$1"; }
note() { printf '   %s\n' "$1"; }
field() { printf '   %-22s %s\n' "$1" "$2"; }

# call METHOD PATH TOKEN BODY [extra curl args...] -> sets STATUS and BODY
call() {
  local method="$1" path="$2" token="$3" body="${4:-}"
  local shift_by=4
  [ "$#" -lt 4 ] && shift_by="$#"
  shift "$shift_by" 
  local args=(-sS -o /tmp/smoke-body.json -w '%{http_code}' -X "$method" "${BASE_URL}${path}")
  [ -n "$token" ] && args+=(-H "Authorization: Bearer ${token}")
  args+=(-H 'Accept: application/json')
  if [ -n "$body" ]; then
    args+=(-H 'Content-Type: application/json' -d "$body")
  fi
  args+=("$@")

  STATUS="$(curl "${args[@]}" 2>/tmp/smoke-curl.err)" || STATUS="000"
  BODY="$(cat /tmp/smoke-body.json 2>/dev/null || true)"
}

step() {
  STEP=$((STEP + 1))
  say "STEP ${STEP}: $1"
}

expect() {
  local want="$1" what="$2"
  if [ "$STATUS" = "$want" ]; then
    printf '   status %s (as expected)\n' "$STATUS"
  else
    printf '   status %s — expected %s (%s)\n' "$STATUS" "$want" "$what"
    FAILURES=$((FAILURES + 1))
    note "body: $(printf '%s' "$BODY" | head -c 400)"
    [ "$STRICT" = "1" ] && exit 1
  fi
}

jqf() { printf '%s' "$BODY" | jq -r "$1" 2>/dev/null; }

step "register the clinic account"
call POST /api/v1/auth/register "" "{\"name\":\"Smoke Clinic\",\"email\":\"${CLINIC_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "registration"
CLINIC_TOKEN="$(jqf '.token // .access_token // empty')"
field "email" "$CLINIC_EMAIL"
field "token" "$(printf '%s' "$CLINIC_TOKEN" | head -c 12)…"

step "register the patient account and sign in with a token"
call POST /api/v1/auth/register "" "{\"name\":\"Smoke Patient\",\"email\":\"${PATIENT_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "registration"
call POST /api/v1/auth/token "" "{\"email\":\"${PATIENT_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 200 "sign-in"
PATIENT_TOKEN="$(jqf '.token // .access_token // empty')"
field "email" "$PATIENT_EMAIL"
field "token" "$(printf '%s' "$PATIENT_TOKEN" | head -c 12)…"

step "the clinic account registers a provider"
call POST /api/v1/providers "$CLINIC_TOKEN" '{"provider_type":"clinic","legal_name":"Smoke Clinic LLC","display_name":"Smoke Clinic","country_code":"EG","default_currency":"EGP"}'
expect 201 "provider onboarding"
PROVIDER_ID="$(jqf '.provider.id // empty')"
field "provider_id" "$PROVIDER_ID"
field "status" "$(jqf '.provider.status')"
field "role" "$(jqf '.membership.role')"

if [ "$SEED" = "1" ]; then
  step "seed the catalogue (no HTTP route exists for branch, service, offering or slots)"
  SEED_JSON="$(php artisan smoke:seed --provider="$PROVIDER_ID" --patient-email="$PATIENT_EMAIL" 2>/tmp/smoke-seed.err)"
  if [ -z "$SEED_JSON" ]; then
    printf '   seed failed:\n%s\n' "$(cat /tmp/smoke-seed.err | head -20)"
    FAILURES=$((FAILURES + 1))
    exit 1
  fi
  OFFERING_ID="$(printf '%s' "$SEED_JSON" | jq -r '.offering_id')"
  PATIENT_ID="$(printf '%s' "$SEED_JSON" | jq -r '.patient_id')"
  SLOT_ONE="$(printf '%s' "$SEED_JSON" | jq -r '.first_slot')"
  SLOT_TWO="$(printf '%s' "$SEED_JSON" | jq -r '.second_slot')"
  SLOT_DATE="$(printf '%s' "$SEED_JSON" | jq -r '.first_starts_at' | cut -d' ' -f1)"
  field "offering_id" "$OFFERING_ID"
  field "patient_id" "$PATIENT_ID"
  field "first_slot" "$SLOT_ONE"
else
  OFFERING_ID="${OFFERING_ID:?set OFFERING_ID when SEED=0}"
  PATIENT_ID="${PATIENT_ID:?set PATIENT_ID when SEED=0}"
  SLOT_ONE="${SLOT_ONE:?set SLOT_ONE when SEED=0}"
  SLOT_TWO="${SLOT_TWO:-$SLOT_ONE}"
  SLOT_DATE="${SLOT_DATE:-$(date -u +%F)}"
fi

step "the patient browses the marketplace with no membership at all"
call GET /api/v1/marketplace/providers "$PATIENT_TOKEN"
expect 200 "marketplace listing"
field "providers returned" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "ours listed" "$(printf '%s' "$BODY" | jq -r --arg p "$PROVIDER_ID" '[.data[] | select(.id == $p)] | length')"

call GET "/api/v1/marketplace/providers/${PROVIDER_ID}/offerings" "$PATIENT_TOKEN"
expect 200 "offerings"
field "services" "$(printf '%s' "$BODY" | jq -r '.services | length')"
field "offerings" "$(printf '%s' "$BODY" | jq -r '.offerings | length')"
field "price_minor" "$(printf '%s' "$BODY" | jq -r '.offerings[0].price_minor')"

FROM="$(date -u -d "$SLOT_DATE" +%F 2>/dev/null || date -u +%F)"
TO="$(date -u -d "$SLOT_DATE +14 days" +%F 2>/dev/null || date -u +%F)"
call GET "/api/v1/marketplace/offerings/${OFFERING_ID}/availability?from=${FROM}&to=${TO}" "$PATIENT_TOKEN"
expect 200 "availability"
field "slots returned" "$(printf '%s' "$BODY" | jq -r '.slots | length')"
field "timezone" "$(printf '%s' "$BODY" | jq -r '.timezone')"

step "the patient books the first slot"
call POST /api/v1/appointments "$PATIENT_TOKEN" "{\"slot_id\":\"${SLOT_ONE}\",\"patient_id\":\"${PATIENT_ID}\"}" -H 'Idempotency-Key: smoke-book-1'
expect 201 "booking"
APPOINTMENT_ID="$(jqf '.appointment_id // empty')"
REFERENCE="$(jqf '.booking_reference // empty')"
field "status" "$(jqf '.status')"
field "booking_reference" "$REFERENCE"
field "appointment_id" "$APPOINTMENT_ID"

step "the same slot is booked again with a new key (must be a 409)"
call POST /api/v1/appointments "$PATIENT_TOKEN" "{\"slot_id\":\"${SLOT_ONE}\",\"patient_id\":\"${PATIENT_ID}\"}" -H 'Idempotency-Key: smoke-book-2'
expect 409 "second booking of the same slot"
field "reason" "$(jqf '.reason')"

step "the first booking is retried with the same idempotency key (must be one booking)"
call POST /api/v1/appointments "$PATIENT_TOKEN" "{\"slot_id\":\"${SLOT_ONE}\",\"patient_id\":\"${PATIENT_ID}\"}" -H 'Idempotency-Key: smoke-book-1'
expect 200 "idempotent replay"
field "appointment_id" "$(jqf '.appointment_id // empty')"
field "booking_reference" "$(jqf '.booking_reference // empty')"
field "replayed" "$(jqf '.replayed')"

step "the clinic reads the appointment and approves it"
call GET "/api/v1/providers/${PROVIDER_ID}/appointments" "$CLINIC_TOKEN"
expect 200 "provider appointment list"
field "appointments" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "first status" "$(printf '%s' "$BODY" | jq -r '.data[0].status')"

call POST "/api/v1/providers/${PROVIDER_ID}/appointments/${APPOINTMENT_ID}/approve" "$CLINIC_TOKEN" '{}'
expect 200 "approve"
field "status" "$(jqf '.status')"
field "booking_reference" "$(jqf '.booking_reference')"

step "the outbox is drained (in production the scheduler runs this every minute)"
if [ "$SEED" = "1" ]; then
  php artisan outbox:dispatch 2>/tmp/smoke-dispatch.err | sed 's/^/   /' || note "$(head -5 /tmp/smoke-dispatch.err)"
else
  note "skipped: SEED=0 assumes a running scheduler"
fi

step "the clinic reads its own inbox"
call GET /api/v1/me/notifications "$CLINIC_TOKEN"
expect 200 "clinic inbox"
field "unread" "$(printf '%s' "$BODY" | jq -r '.meta.unread')"
field "types" "$(printf '%s' "$BODY" | jq -r '[.data[].event_type] | join(",")')"

step "the patient reads their appointments and their inbox"
call GET /api/v1/me/appointments "$PATIENT_TOKEN"
expect 200 "patient appointments"
field "appointments" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "status" "$(printf '%s' "$BODY" | jq -r '.data[0].status')"
field "booking_reference" "$(printf '%s' "$BODY" | jq -r '.data[0].booking_reference')"

call GET /api/v1/me/notifications "$PATIENT_TOKEN"
expect 200 "patient inbox"
field "unread" "$(printf '%s' "$BODY" | jq -r '.meta.unread')"
field "types" "$(printf '%s' "$BODY" | jq -r '[.data[].event_type] | join(",")')"

step "the clinic reads its reports for the booking window"
call GET "/api/v1/providers/${PROVIDER_ID}/reports/appointments?from=${FROM}&to=${TO}" "$CLINIC_TOKEN"
expect 200 "appointments report"
field "appointments" "$(jqf '.totals.appointments')"
field "by_status" "$(printf '%s' "$BODY" | jq -c '.totals.by_status')"
field "day_basis" "$(jqf '.range.day_basis')"

call GET "/api/v1/providers/${PROVIDER_ID}/reports/revenue?from=${FROM}&to=${TO}" "$CLINIC_TOKEN"
expect 200 "revenue report"
field "totals" "$(printf '%s' "$BODY" | jq -c '.totals')"

call GET "/api/v1/providers/${PROVIDER_ID}/reports/rates?from=${FROM}&to=${TO}" "$CLINIC_TOKEN"
expect 200 "rates report"
field "counts" "$(printf '%s' "$BODY" | jq -c '.counts')"
field "no_show_rate" "$(jqf '.no_show_rate')"
field "cancellation_rate" "$(jqf '.cancellation_rate')"

printf '\n== SUMMARY\n'
field "steps" "$STEP"
field "unexpected statuses" "$FAILURES"
field "booking_reference" "$REFERENCE"
field "provider_id" "$PROVIDER_ID"

[ "$FAILURES" -gt 0 ] && [ "$STRICT" = "1" ] && exit 1
exit 0
