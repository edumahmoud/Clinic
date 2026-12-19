#!/usr/bin/env bash
#
# One end-to-end journey over real HTTP, with no seeding: every row the journey
# needs is created through the API, the way a client would create it.
#
#   BASE_URL=http://127.0.0.1:8000 ./scripts/smoke-journey/run.sh
#
# It prints what actually came back — status code and the fields that matter — and
# keeps going when a step fails, so a failing run records where the surface breaks.
# Exit code is 0 unless a request could not be made at all; pass --strict to fail on
# the first unexpected status.

set -uo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
STRICT=0
[ "${1:-}" = "--strict" ] && STRICT=1

SUFFIX="$(date -u +%H%M%S)$(printf '%04d' $((RANDOM % 10000)))"
CLINIC_EMAIL="clinic.${SUFFIX}@example.test"
DOCTOR_EMAIL="doctor.${SUFFIX}@example.test"
PATIENT_EMAIL="patient.${SUFFIX}@example.test"
ADMIN_EMAIL="admin.${SUFFIX}@example.test"
PASSWORD='Smoke!Passw0rd2026'
LICENCE="$(date -u +%s)${RANDOM:0:2}"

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

step "three accounts register: the clinic, its doctor, and a patient"
call POST /api/v1/auth/register "" "{\"name\":\"Smoke Clinic\",\"email\":\"${CLINIC_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "clinic registration"
CLINIC_TOKEN="$(jqf '.token // .access_token // empty')"
field "clinic" "$CLINIC_EMAIL"

call POST /api/v1/auth/register "" "{\"name\":\"Smoke Doctor\",\"email\":\"${DOCTOR_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "doctor registration"
DOCTOR_TOKEN="$(jqf '.token // .access_token // empty')"
field "doctor" "$DOCTOR_EMAIL"

call POST /api/v1/auth/register "" "{\"name\":\"Smoke Patient\",\"email\":\"${PATIENT_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "patient registration"

call POST /api/v1/auth/token "" "{\"email\":\"${PATIENT_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 200 "patient sign-in"
PATIENT_TOKEN="$(jqf '.token // .access_token // empty')"
field "patient" "$PATIENT_EMAIL"

step "the patient and the doctor create their own profiles"
call POST /api/v1/me/patient "$PATIENT_TOKEN" '{"display_name":"Smoke Patient"}'
expect 201 "patient profile"
PATIENT_ID="$(jqf '.patient.id // empty')"
field "patient_id" "$PATIENT_ID"

call GET /api/v1/me/patient "$PATIENT_TOKEN"
expect 200 "patient profile read-back"

call POST /api/v1/me/doctor "$DOCTOR_TOKEN" "{\"license_number\":\"${LICENCE}\"}"
expect 201 "doctor profile"
DOCTOR_PROFILE_ID="$(jqf '.doctor.id // empty')"
field "doctor_profile_id" "$DOCTOR_PROFILE_ID"

step "one account is granted platform authority (operator bootstrap)"
call POST /api/v1/auth/register "" "{\"name\":\"Platform Admin\",\"email\":\"${ADMIN_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 201 "admin registration"
call POST /api/v1/auth/token "" "{\"email\":\"${ADMIN_EMAIL}\",\"password\":\"${PASSWORD}\"}"
expect 200 "admin sign-in"
ADMIN_TOKEN="$(jqf '.token // .access_token // empty')"
php artisan platform:grant-admin "$ADMIN_EMAIL" 2>&1 | sed 's/^/   /'

step "the clinic registers a provider"
call POST /api/v1/providers "$CLINIC_TOKEN" '{"provider_type":"clinic","legal_name":"Smoke Clinic LLC","display_name":"Smoke Clinic","country_code":"EG","default_currency":"EGP"}'
expect 201 "provider onboarding"
PROVIDER_ID="$(jqf '.provider.id // empty')"
field "provider_id" "$PROVIDER_ID"
field "status" "$(jqf '.provider.status')"
field "role" "$(jqf '.membership.role')"

step "the platform admin opens the provider; a clinic member cannot"
call GET "/api/v1/platform/providers?status=pending" "$ADMIN_TOKEN"
expect 200 "pending provider queue"
field "pending" "$(printf '%s' "$BODY" | jq -r '.meta.total')"

call POST "/api/v1/providers/${PROVIDER_ID}/status" "$ADMIN_TOKEN" '{"status":"active"}'
expect 200 "activation by the platform"
field "status" "$(jqf '.status')"

call POST "/api/v1/providers/${PROVIDER_ID}/status" "$CLINIC_TOKEN" '{"status":"active"}'
expect 403 "a clinic member cannot activate its own provider"

step "the clinic creates a branch, then edits it"
call POST "/api/v1/providers/${PROVIDER_ID}/branches" "$CLINIC_TOKEN" '{"code":"MAIN","name":"Main branch","city":"Cairo","timezone":"Africa/Cairo"}'
expect 201 "branch creation"
BRANCH_ID="$(jqf '.branch_id // empty')"
field "branch_id" "$BRANCH_ID"

call PATCH "/api/v1/providers/${PROVIDER_ID}/branches/${BRANCH_ID}" "$CLINIC_TOKEN" '{"name":"Main branch (edited)"}'
expect 200 "branch edit"

call GET "/api/v1/providers/${PROVIDER_ID}/branches" "$CLINIC_TOKEN"
expect 200 "branch list"
field "branches" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "name" "$(printf '%s' "$BODY" | jq -r '.data[0].name')"

step "the clinic creates a service and an offering"
call POST "/api/v1/providers/${PROVIDER_ID}/services" "$CLINIC_TOKEN" '{"service_code":"CONSULT","name_ar":"استشارة","name_en":"Consultation","default_duration_minutes":30}'
expect 201 "service creation"
SERVICE_ID="$(jqf '.service_id // empty')"
field "service_id" "$SERVICE_ID"

call POST "/api/v1/providers/${PROVIDER_ID}/offerings" "$CLINIC_TOKEN" "{\"branch_id\":\"${BRANCH_ID}\",\"doctor_profile_id\":\"${DOCTOR_PROFILE_ID}\",\"provider_service_id\":\"${SERVICE_ID}\",\"booking_mode\":\"instant\",\"duration_minutes\":30,\"price_minor\":25000,\"currency\":\"EGP\",\"collection_policy\":\"pay_at_clinic\"}"
expect 201 "offering creation"
OFFERING_ID="$(jqf '.offering_id // empty')"
field "offering_id" "$OFFERING_ID"

call PATCH "/api/v1/providers/${PROVIDER_ID}/offerings/${OFFERING_ID}" "$CLINIC_TOKEN" '{"price_minor":30000}'
expect 200 "offering edit"
call PATCH "/api/v1/providers/${PROVIDER_ID}/offerings/${OFFERING_ID}" "$CLINIC_TOKEN" '{"price_minor":25000}'
expect 200 "offering price restored"

step "the clinic publishes a weekly schedule and generates slots"
RULES='{"timezone":"Africa/Cairo","rules":[{"weekday":0,"local_start":"09:00","local_end":"12:00"},{"weekday":1,"local_start":"09:00","local_end":"12:00"},{"weekday":2,"local_start":"09:00","local_end":"12:00"},{"weekday":3,"local_start":"09:00","local_end":"12:00"},{"weekday":4,"local_start":"09:00","local_end":"12:00"},{"weekday":5,"local_start":"09:00","local_end":"12:00"},{"weekday":6,"local_start":"09:00","local_end":"12:00"}]}'
call POST "/api/v1/providers/${PROVIDER_ID}/offerings/${OFFERING_ID}/schedule" "$CLINIC_TOKEN" "$RULES"
expect 201 "schedule publication"
field "schedule_version" "$(jqf '.version')"

FROM="$(date -u +%F)"
TO="$(date -u -d "+7 days" +%F 2>/dev/null || date -u +%F)"
call POST "/api/v1/providers/${PROVIDER_ID}/offerings/${OFFERING_ID}/slots" "$CLINIC_TOKEN" "{\"from\":\"${FROM}\",\"to\":\"${TO}\"}"
expect 200 "slot generation"
field "slots_written" "$(jqf '.slots_written')"
field "schedule_version" "$(jqf '.schedule_version')"

step "the patient browses the marketplace with no membership at all"
call GET /api/v1/marketplace/providers "$PATIENT_TOKEN"
expect 200 "marketplace listing"
field "providers returned" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "ours listed" "$(printf '%s' "$BODY" | jq -r --arg p "$PROVIDER_ID" '[.data[] | select(.id == $p)] | length')"

call GET "/api/v1/marketplace/providers/${PROVIDER_ID}/offerings" "$PATIENT_TOKEN"
expect 200 "offerings"
field "offerings" "$(printf '%s' "$BODY" | jq -r '.offerings | length')"
field "price_minor" "$(printf '%s' "$BODY" | jq -r '.offerings[0].price_minor')"

call GET "/api/v1/marketplace/offerings/${OFFERING_ID}/availability?from=${FROM}&to=${TO}" "$PATIENT_TOKEN"
expect 200 "availability"
SLOT_ONE="$(printf '%s' "$BODY" | jq -r '.slots[0].id // empty')"
field "slots returned" "$(printf '%s' "$BODY" | jq -r '.slots | length')"
field "first slot" "$SLOT_ONE"
field "timezone" "$(printf '%s' "$BODY" | jq -r '.timezone')"

step "the patient books the first slot"
call POST /api/v1/appointments "$PATIENT_TOKEN" "{\"slot_id\":\"${SLOT_ONE}\",\"patient_id\":\"${PATIENT_ID}\"}" -H 'Idempotency-Key: smoke-book-1'
expect 201 "booking"
APPOINTMENT_ID="$(jqf '.appointment_id // empty')"
REFERENCE="$(jqf '.booking_reference // empty')"
field "status" "$(jqf '.status')"
field "booking_reference" "$REFERENCE"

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

step "the clinic reads the appointment and checks the patient in"
call GET "/api/v1/providers/${PROVIDER_ID}/appointments" "$CLINIC_TOKEN"
expect 200 "provider appointment list"
field "appointments" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "first status" "$(printf '%s' "$BODY" | jq -r '.data[0].status')"
field "reference in list" "$(printf '%s' "$BODY" | jq -r '.data[0].booking_reference')"

call POST "/api/v1/providers/${PROVIDER_ID}/appointments/${APPOINTMENT_ID}/check-in" "$CLINIC_TOKEN" '{}'
expect 200 "check-in"
field "status" "$(jqf '.status')"
field "booking_reference" "$(jqf '.booking_reference')"

step "the outbox is drained (in production the scheduler runs this every minute)"
php artisan outbox:dispatch 2>/tmp/smoke-dispatch.err | sed 's/^/   /' || note "$(head -5 /tmp/smoke-dispatch.err)"

step "both inboxes"
call GET /api/v1/me/notifications "$CLINIC_TOKEN"
expect 200 "clinic inbox"
field "unread" "$(printf '%s' "$BODY" | jq -r '.meta.unread')"
field "types" "$(printf '%s' "$BODY" | jq -r '[.data[].event_type] | join(",")')"

call GET /api/v1/me/appointments "$PATIENT_TOKEN"
expect 200 "patient appointments"
field "appointments" "$(printf '%s' "$BODY" | jq -r '.data | length')"
field "status" "$(printf '%s' "$BODY" | jq -r '.data[0].status')"
field "reference in list" "$(printf '%s' "$BODY" | jq -r '.data[0].booking_reference')"

call GET "/api/v1/me/appointments/${APPOINTMENT_ID}" "$PATIENT_TOKEN"
expect 200 "appointment detail"
field "booking_reference" "$(jqf '.appointment.booking_reference // .booking_reference')"

call GET /api/v1/me/notifications "$PATIENT_TOKEN"
expect 200 "patient inbox"
field "unread" "$(printf '%s' "$BODY" | jq -r '.meta.unread')"
field "types" "$(printf '%s' "$BODY" | jq -r '[.data[].event_type] | join(",")')"

step "the clinic reads its reports"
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

# --- the booking race -------------------------------------------------------------
#
# One slot, twenty callers, two doors: the patient's own token and the clinic's. They
# are fired together, before any answer is read, so they meet at the same row. What
# the run proves is the promise the product makes: exactly one of them gets the
# appointment, every other one is told why, and the slot ends with one appointment.
step "twenty callers race for one slot (patient app and front desk together)"
# A second time to race over: the clinic's published week is materialised three weeks
# ahead, and the slot the journey already booked is taken out of the pool.
RACE_TO="$(date -u -d "${FROM} + 21 days" +%F 2>/dev/null || echo "$TO")"
call POST "/api/v1/providers/${PROVIDER_ID}/offerings/${OFFERING_ID}/slots" "$CLINIC_TOKEN" "{\"from\":\"${FROM}\",\"to\":\"${RACE_TO}\"}"
field "slots written" "$(jqf '.slots_written // .written // empty')"
call GET "/api/v1/marketplace/offerings/${OFFERING_ID}/availability?from=${FROM}&to=${RACE_TO}" "$PATIENT_TOKEN"
field "slots offered" "$(printf '%s' "$BODY" | jq -r '.slots | length')"
RACE_SLOT="$(printf '%s' "$BODY" | jq -r --arg taken "$SLOT_ONE" '[.slots[] | select(.id != $taken)][0].id // empty')"
field "slot under race" "$RACE_SLOT"

if [ -n "$RACE_SLOT" ]; then
  rm -f /tmp/race-*.json /tmp/race-*.status
  for i in $(seq 1 20); do
    if [ $((i % 2)) -eq 0 ]; then race_token="$PATIENT_TOKEN"; else race_token="$CLINIC_TOKEN"; fi
    (
      curl -sS -o "/tmp/race-${i}.json" -w '%{http_code}' -X POST "${BASE_URL}/api/v1/appointments" \
        -H "Authorization: Bearer ${race_token}" -H 'Accept: application/json' \
        -H 'Content-Type: application/json' \
        -H "Idempotency-Key: race-${SUFFIX}-${i}" \
        -d "{\"slot_id\":\"${RACE_SLOT}\",\"patient_id\":\"${PATIENT_ID}\"}" \
        > "/tmp/race-${i}.status" 2>/dev/null
    ) &
  done
  wait

  RACE_OK=0
  printf '   %-3s %-12s %-6s %-26s %s\n' "#" "source" "http" "reason" "appointment"
  for i in $(seq 1 20); do
    if [ $((i % 2)) -eq 0 ]; then race_source="patient-app"; else race_source="front-desk"; fi
    race_http="$(cat "/tmp/race-${i}.status" 2>/dev/null || echo 000)"
    race_reason="$(jq -r '.reason // "-"' "/tmp/race-${i}.json" 2>/dev/null || echo '-')"
    race_id="$(jq -r '.appointment_id // "-"' "/tmp/race-${i}.json" 2>/dev/null || echo '-')"
    if [ "$race_http" = "201" ] || [ "$race_http" = "200" ]; then RACE_OK=$((RACE_OK + 1)); fi
    printf '   %-3s %-12s %-6s %-26s %s\n' "$i" "$race_source" "$race_http" "$race_reason" "$race_id"
  done
  field "callers that got an appointment" "$RACE_OK"

  rm -f /tmp/same-*.json /tmp/same-*.status
  for i in 1 2; do
    (
      curl -sS -o "/tmp/same-${i}.json" -w '%{http_code}' -X POST "${BASE_URL}/api/v1/appointments" \
        -H "Authorization: Bearer ${PATIENT_TOKEN}" -H 'Accept: application/json' \
        -H 'Content-Type: application/json' \
        -H "Idempotency-Key: same-${SUFFIX}-${i}" \
        -d "{\"slot_id\":\"${RACE_SLOT}\",\"patient_id\":\"${PATIENT_ID}\"}" \
        > "/tmp/same-${i}.status" 2>/dev/null
    ) &
  done
  wait

  printf '   %-3s %-12s %-6s %-26s %s\n' "#" "same-phone" "http" "reason" "appointment"
  for i in 1 2; do
    printf '   %-3s %-12s %-6s %-26s %s\n' "$i" "same-phone" \
      "$(cat "/tmp/same-${i}.status" 2>/dev/null || echo 000)" \
      "$(jq -r '.reason // "-"' "/tmp/same-${i}.json" 2>/dev/null || echo '-')" \
      "$(jq -r '.appointment_id // "-"' "/tmp/same-${i}.json" 2>/dev/null || echo '-')"
  done

  php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $slot = $argv[1];
    $appointment = Illuminate\Support\Facades\DB::table("appointments")->where("slot_id", $slot)->value("id");
    echo json_encode([
      "appointments_for_slot" => Illuminate\Support\Facades\DB::table("appointments")->where("slot_id", $slot)->count(),
      "live_reservations" => Illuminate\Support\Facades\DB::table("appointment_reservations")->where("slot_id", $slot)->whereIn("state", ["active_hold", "active_approval_request", "confirmed"])->count(),
      "occupancy_blocks" => Illuminate\Support\Facades\DB::table("doctor_occupancy_blocks")->where("appointment_id", $appointment)->count(),
      "slot_status" => Illuminate\Support\Facades\DB::table("appointment_slots")->where("id", $slot)->value("status"),
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;
  ' "$RACE_SLOT" | sed 's/^/   rows: /'
fi

printf '\n== SUMMARY\n'
field "steps" "$STEP"
field "unexpected statuses" "$FAILURES"
field "booking_reference" "$REFERENCE"
field "provider_id" "$PROVIDER_ID"

[ "$FAILURES" -gt 0 ] && [ "$STRICT" = "1" ] && exit 1
exit 0
