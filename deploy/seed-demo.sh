#!/usr/bin/env bash
# Demo data for the ClinicFlow deploy. Idempotent: it does nothing once the
# demo accounts exist. Every row is created through the public API, the way a
# real clinic would create it, so the seeded data satisfies the domain rules
# instead of being written around them.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1

BASE="http://127.0.0.1:8000"
ADMIN_EMAIL="admin@clinicflow.demo"
ADMIN_PASS="ClinicFlow2026!"
DOC1_EMAIL="doctor.nour@clinicflow.demo"
DOC2_EMAIL="doctor.hassan@clinicflow.demo"
STAFF_EMAIL="reception@clinicflow.demo"
PAT1_EMAIL="patient.sara@clinicflow.demo"
PAT2_EMAIL="patient.omar@clinicflow.demo"
PAT3_EMAIL="patient.mona@clinicflow.demo"
DEMO_PASS="ClinicFlow2026!"

already="$(./php artisan tinker --execute="echo App\\Models\\User::where('email','${DOC1_EMAIL}')->exists() ? 'yes' : 'no';" 2>/dev/null | tail -1)"
if [ "${already}" = "yes" ]; then
  echo "seed: demo data already present, nothing to do"
  exit 0
fi

STATUS=""
BODY=""
call() {
  local method="$1" path="$2" token="${3:-}" body="${4:-}" key="${5:-}"
  local args=(-sS -o /tmp/seed-body.json -w '%{http_code}' -X "$method" "${BASE}${path}" -H 'Accept: application/json')
  [ -n "$token" ] && args+=(-H "Authorization: Bearer ${token}")
  [ -n "$key" ] && args+=(-H "Idempotency-Key: ${key}")
  if [ -n "$body" ]; then args+=(-H 'Content-Type: application/json' -d "$body"); fi
  STATUS="$(curl "${args[@]}" 2>/dev/null || echo 000)"
  BODY="$(cat /tmp/seed-body.json 2>/dev/null || true)"
}
jqf() { printf '%s' "$BODY" | jq -r "$1" 2>/dev/null; }
step() { printf '\n-- %s\n' "$1"; }
note() { printf '   %s: %s\n' "$1" "$2"; }

register() {
  call POST /api/v1/auth/register "" "{\"name\":\"$2\",\"email\":\"$1\",\"password\":\"${DEMO_PASS}\"}"
  note "register $1" "$STATUS"
  jqf '.token // .access_token // empty'
}

step "accounts"
ADMIN_TOKEN="$(register "$ADMIN_EMAIL" "ClinicFlow Admin")"
DOC1_TOKEN="$(register "$DOC1_EMAIL" "د. نور السيد")"
DOC2_TOKEN="$(register "$DOC2_EMAIL" "د. حسن عبد الله")"
STAFF_TOKEN="$(register "$STAFF_EMAIL" "سلمى الاستقبال")"
PAT1_TOKEN="$(register "$PAT1_EMAIL" "سارة إبراهيم")"
PAT2_TOKEN="$(register "$PAT2_EMAIL" "عمر خالد")"
PAT3_TOKEN="$(register "$PAT3_EMAIL" "منى فؤاد")"

step "doctor and patient profiles"
call POST /api/v1/me/doctor "$DOC1_TOKEN" "{\"license_number\":\"DEMO-EG-1001\"}"
DOC1_PROFILE="$(jqf '.doctor.id // empty')"; note "doctor1 profile" "$STATUS $DOC1_PROFILE"
call POST /api/v1/me/doctor "$DOC2_TOKEN" "{\"license_number\":\"DEMO-EG-1002\"}"
DOC2_PROFILE="$(jqf '.doctor.id // empty')"; note "doctor2 profile" "$STATUS $DOC2_PROFILE"
call POST /api/v1/me/patient "$PAT1_TOKEN" '{"display_name":"سارة إبراهيم"}'
PAT1_ID="$(jqf '.patient.id // empty')"; note "patient1" "$STATUS"
call POST /api/v1/me/patient "$PAT2_TOKEN" '{"display_name":"عمر خالد"}'
PAT2_ID="$(jqf '.patient.id // empty')"; note "patient2" "$STATUS"
call POST /api/v1/me/patient "$PAT3_TOKEN" '{"display_name":"منى فؤاد"}'
PAT3_ID="$(jqf '.patient.id // empty')"; note "patient3" "$STATUS"

step "clinic (the admin account owns it, so it holds the manager membership)"
call POST /api/v1/providers "$ADMIN_TOKEN" '{"provider_type":"clinic","legal_name":"مركز إتقان لطب الأسنان الطبية","display_name":"مركز إتقان لطب الأسنان","country_code":"EG","default_currency":"EGP"}'
PROVIDER_ID="$(jqf '.provider.id // empty')"; note "provider" "$STATUS $PROVIDER_ID"
note "membership role" "$(jqf '.membership.role')"
call POST "/api/v1/providers/${PROVIDER_ID}/status" "$ADMIN_TOKEN" '{"status":"active"}'
note "activate" "$STATUS"

step "branches"
call POST "/api/v1/providers/${PROVIDER_ID}/branches" "$ADMIN_TOKEN" '{"code":"MAIN","name":"فرع مدينة نصر","address_line":"١٢ شارع عباس العقاد","city":"القاهرة","timezone":"Africa/Cairo"}'
BR1="$(jqf '.branch_id // empty')"; note "branch1" "$STATUS $BR1"
call POST "/api/v1/providers/${PROVIDER_ID}/branches" "$ADMIN_TOKEN" '{"code":"ZAMALEK","name":"فرع الزمالك","address_line":"٥ شارع البرازيل","city":"القاهرة","timezone":"Africa/Cairo"}'
BR2="$(jqf '.branch_id // empty')"; note "branch2" "$STATUS $BR2"

step "services"
call POST "/api/v1/providers/${PROVIDER_ID}/services" "$ADMIN_TOKEN" '{"service_code":"CONSULT","name_ar":"استشارة باطنة","name_en":"Internal medicine consultation","default_duration_minutes":30}'
SV1="$(jqf '.service_id // empty')"; note "service1" "$STATUS $SV1"
call POST "/api/v1/providers/${PROVIDER_ID}/services" "$ADMIN_TOKEN" '{"service_code":"FOLLOWUP","name_ar":"متابعة","name_en":"Follow-up visit","default_duration_minutes":20}'
SV2="$(jqf '.service_id // empty')"; note "service2" "$STATUS $SV2"

step "staff membership"
call POST "/api/v1/providers/${PROVIDER_ID}/members" "$ADMIN_TOKEN" "{\"email\":\"${STAFF_EMAIL}\",\"role\":\"receptionist\"}"
note "reception member" "$STATUS $(jqf '.membership.role // .role // .message // empty')"
call POST "/api/v1/providers/${PROVIDER_ID}/members" "$ADMIN_TOKEN" "{\"email\":\"${DOC1_EMAIL}\",\"role\":\"doctor\"}"
note "doctor1 member" "$STATUS"
call POST "/api/v1/providers/${PROVIDER_ID}/members" "$ADMIN_TOKEN" "{\"email\":\"${DOC2_EMAIL}\",\"role\":\"doctor\"}"
note "doctor2 member" "$STATUS"

step "offerings"
OFFER() {
  call POST "/api/v1/providers/${PROVIDER_ID}/offerings" "$ADMIN_TOKEN" "{\"branch_id\":\"$1\",\"doctor_profile_id\":\"$2\",\"provider_service_id\":\"$3\",\"booking_mode\":\"instant\",\"duration_minutes\":$5,\"price_minor\":$4,\"currency\":\"EGP\",\"collection_policy\":\"pay_at_clinic\"}"
  jqf '.offering_id // empty'
}
OFF1="$(OFFER "$BR1" "$DOC1_PROFILE" "$SV1" 35000 30)"; note "offering1" "$STATUS $OFF1"
OFF2="$(OFFER "$BR2" "$DOC2_PROFILE" "$SV2" 25000 20)"; note "offering2" "$STATUS $OFF2"

step "schedule and slots"
RULES='{"timezone":"Africa/Cairo","rules":[{"weekday":0,"local_start":"10:00","local_end":"16:00"},{"weekday":1,"local_start":"10:00","local_end":"16:00"},{"weekday":2,"local_start":"10:00","local_end":"16:00"},{"weekday":3,"local_start":"10:00","local_end":"16:00"},{"weekday":4,"local_start":"10:00","local_end":"16:00"},{"weekday":6,"local_start":"10:00","local_end":"14:00"}]}'
FROM="$(date -u +%F)"
TO="$(date -u -d '+10 days' +%F 2>/dev/null || date -u +%F)"
for off in "$OFF1" "$OFF2"; do
  [ -z "$off" ] && continue
  call POST "/api/v1/providers/${PROVIDER_ID}/offerings/${off}/schedule" "$ADMIN_TOKEN" "$RULES"
  note "schedule $off" "$STATUS"
  call POST "/api/v1/providers/${PROVIDER_ID}/offerings/${off}/slots" "$ADMIN_TOKEN" "{\"from\":\"${FROM}\",\"to\":\"${TO}\"}"
  note "slots $off" "$STATUS $(jqf '.slots_written')"
done

step "appointments"
call GET "/api/v1/marketplace/offerings/${OFF1}/availability?from=${FROM}&to=${TO}" "$PAT1_TOKEN"
mapfile -t SLOTS1 < <(printf '%s' "$BODY" | jq -r '.slots[].id' 2>/dev/null | head -4)
call GET "/api/v1/marketplace/offerings/${OFF2}/availability?from=${FROM}&to=${TO}" "$PAT2_TOKEN"
mapfile -t SLOTS2 < <(printf '%s' "$BODY" | jq -r '.slots[].id' 2>/dev/null | head -2)
note "slots found" "${#SLOTS1[@]} + ${#SLOTS2[@]}"

BOOK() {
  call POST /api/v1/appointments "$3" "{\"slot_id\":\"$1\",\"patient_id\":\"$2\"}" "$4"
  jqf '.appointment_id // empty'
}
A1="$(BOOK "${SLOTS1[0]:-}" "$PAT1_ID" "$PAT1_TOKEN" demo-1)"
A2="$(BOOK "${SLOTS1[1]:-}" "$PAT2_ID" "$PAT2_TOKEN" demo-2)"
A3="$(BOOK "${SLOTS1[2]:-}" "$PAT3_ID" "$PAT3_TOKEN" demo-3)"
A4="$(BOOK "${SLOTS2[0]:-}" "$PAT1_ID" "$PAT1_TOKEN" demo-4)"
A5="$(BOOK "${SLOTS2[1]:-}" "$PAT2_ID" "$PAT2_TOKEN" demo-5)"
note "booked" "$A1 $A2 $A3 $A4 $A5"

TRANS() {
  [ -z "$1" ] && return 0
  call POST "/api/v1/providers/${PROVIDER_ID}/appointments/$1/$2" "$ADMIN_TOKEN" '{}'
  note "transition $2 $1" "$STATUS"
}
TRANS "$A1" check-in
TRANS "$A1" complete
TRANS "$A2" check-in
TRANS "$A3" cancel
TRANS "$A4" no-show

step "visit note for the completed visit"
if [ -n "$A1" ]; then
  call POST "/api/v1/providers/${PROVIDER_ID}/appointments/${A1}/medical-record" "$ADMIN_TOKEN" '{"chief_complaint":"صداع متكرر من أسبوع","diagnosis":"ارتفاع بسيط في ضغط الدم","plan":"متابعة بعد أسبوعين وتحليل دم"}'
  note "medical record" "$STATUS"
fi

echo "seed: done"
