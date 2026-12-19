#!/usr/bin/env bash
#
# Twenty callers, one slot, separate processes and separate connections.
#
#   php artisan migrate --force && ./scripts/booking-race/run.sh
#
# Every attempt is its own process, so this is the race the product actually has: the
# patient's app, the front desk, and the same patient on two devices, all reaching the
# same row at the same moment. It prints what each caller got and what the database
# ended up holding.

set -uo pipefail

cd "$(dirname "$0")/../.."

RAW="$(php scripts/booking-race/seed.php 2>/tmp/race-seed.err)"
# The seed prints one JSON line; anything the runtime says around it is noise and is
# shown as it is when the line is not there.
SEED="$(printf '%s\n' "$RAW" | grep -E '^\{' | tail -1)"

if [ -z "$SEED" ]; then
  echo "   the seed printed no JSON; what it did print:"
  printf '%s\n' "$RAW" | head -6 | sed 's/^/   | /'
  head -6 /tmp/race-seed.err 2>/dev/null | sed 's/^/   ! /'
  exit 0
fi

PROVIDER="$(printf '%s' "$SEED" | jq -r '.provider')"
SLOT="$(printf '%s' "$SEED" | jq -r '.slot')"
CLINIC="$(printf '%s' "$SEED" | jq -r '.clinic_user')"
PATIENT_ONE="$(printf '%s' "$SEED" | jq -r '.patients[0].patient')"
PATIENT_TWO="$(printf '%s' "$SEED" | jq -r '.patients[1].patient')"

printf '   provider %s\n   slot     %s\n' "$PROVIDER" "$SLOT"

rm -f /tmp/attempt-*.json

# Twenty callers, started together and read afterwards. Even numbers are the patient's
# own app; odd numbers are the front desk booking for the same patient. The first two
# share one patient on purpose: the same phone number, two devices.
for i in $(seq 1 20); do
  if [ $((i % 2)) -eq 0 ]; then
    actor="$(printf '%s' "$SEED" | jq -r ".patients[$((i - 1))].user")"
    role="patient"
    patient="$(printf '%s' "$SEED" | jq -r ".patients[$((i - 1))].patient")"
    source="patient-app"
  else
    actor="$CLINIC"
    role="provider"
    patient="$PATIENT_ONE"
    source="front-desk"
  fi

  if [ "$i" -le 2 ]; then patient="$PATIENT_ONE"; source="same-phone"; fi

  (
    php scripts/booking-race/attempt.php "$PROVIDER" "$SLOT" "$patient" "$actor" "$role" "race-$i" \
      > "/tmp/attempt-${i}.json" 2>/tmp/attempt-${i}.err
  ) &
done
wait

WON=0
printf '   %-3s %-12s %-6s %-26s %-40s %s\n' "#" "source" "http" "reason" "message (the sentence the API returns)" "appointment"
for i in $(seq 1 20); do
  if [ $((i % 2)) -eq 0 ]; then source="patient-app"; else source="front-desk"; fi
  if [ "$i" -le 2 ]; then source="same-phone"; fi

  http="$(jq -r '.http // "?"' "/tmp/attempt-${i}.json" 2>/dev/null || echo '?')"
  reason="$(jq -r '.reason // "-"' "/tmp/attempt-${i}.json" 2>/dev/null || echo '?')"
  # The sentence the app puts on screen: the reason is for the logs, this is for the
  # patient, and the proof is worth nothing if it shows only the internal word.
  message="$(jq -r '.message // "-"' "/tmp/attempt-${i}.json" 2>/dev/null || echo '?')"
  appointment="$(jq -r '.appointment // "-"' "/tmp/attempt-${i}.json" 2>/dev/null || echo '?')"

  [ "$http" = "201" ] || [ "$http" = "200" ] && WON=$((WON + 1))

  printf '   %-3s %-12s %-6s %-26s %-40s %s\n' "$i" "$source" "$http" "$reason" "$message" "$appointment"
done

printf '   callers that got an appointment: %s\n' "$WON"

php -r '
  require "vendor/autoload.php";
  $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $slot = $argv[1];
  $appointment = Illuminate\Support\Facades\DB::table("appointments")->where("slot_id", $slot)->value("id");
  echo "   rows: ".json_encode([
    "appointments_for_slot" => Illuminate\Support\Facades\DB::table("appointments")->where("slot_id", $slot)->count(),
    "live_reservations" => Illuminate\Support\Facades\DB::table("appointment_reservations")->where("slot_id", $slot)->whereIn("state", ["active_hold", "active_approval_request", "confirmed"])->count(),
    "occupancy_blocks" => $appointment === null ? 0 : Illuminate\Support\Facades\DB::table("doctor_occupancy_blocks")->where("appointment_id", $appointment)->count(),
    "slot_status" => Illuminate\Support\Facades\DB::table("appointment_slots")->where("id", $slot)->value("status"),
  ], JSON_UNESCAPED_SLASHES).PHP_EOL;
' "$SLOT"
