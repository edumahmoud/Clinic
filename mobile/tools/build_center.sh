#!/usr/bin/env bash
# Build one centre's ClinicFlow APK from the shared code.
#
#   tools/build_center.sh \
#     --provider d5eb2c1a-3d0f-4217-81fd-cd028ebe1760 \
#     --icon centers/nour/icon.png \
#     --package com.clinicflow.itqan
#
# The centre's name is not a build input: the app reads it from the platform,
# so renaming a centre there renames it in every phone.
#
# It copies the logo into the app (sign-in mark + launcher icon), builds a
# release APK for the two phone ABIs, aligns it, signs it with v1+v2+v3, and
# prints the path, size and sha256. Nothing is uploaded anywhere.
#
# Signing: by default the debug keystore, which is what the review builds use.
# For a store build, point KEYSTORE / KEYSTORE_PASS / KEY_ALIAS / KEY_PASS at a
# real keystore:
#
#   KEYSTORE=~/keys/nour.jks KEYSTORE_PASS=... KEY_ALIAS=nour KEY_PASS=... \
#     tools/build_center.sh --provider ... --package ...
set -euo pipefail

usage() {
  sed -n '2,20p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
}

PROVIDER=""
ICON=""
PACKAGE=""
OUT=""
API="${API_BASE_URL:-https://clinic-azure-eta.vercel.app/api/v1}"
WEB_URL="${WEB_APP_URL:-https://clinic-azure-eta.vercel.app}"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --provider) PROVIDER="${2:-}"; shift 2 ;;
    --name) shift 2 ;;  # accepted and ignored: the platform owns the name
    --icon) ICON="${2:-}"; shift 2 ;;
    --package) PACKAGE="${2:-}"; shift 2 ;;
    --out) OUT="${2:-}"; shift 2 ;;
    --api) API="${2:-}"; shift 2 ;;
    -h|--help) usage; exit 0 ;;
    *) echo "unknown option: $1" >&2; usage; exit 2 ;;
  esac
done

[[ -n "$PROVIDER" ]] || { echo "--provider is required (the centre's provider id)" >&2; exit 2; }
[[ -n "$PACKAGE" ]] || { echo "--package is required (e.g. com.clinicflow.itqan)" >&2; exit 2; }
if [[ -n "$ICON" && ! -f "$ICON" ]]; then
  echo "icon not found: $ICON" >&2
  exit 2
fi

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

SDK="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/android-sdk}}"
BUILD_TOOLS="$SDK/build-tools/$(ls "$SDK/build-tools" | sort -V | tail -1)"
[[ -x "$BUILD_TOOLS/apksigner" ]] || { echo "apksigner not found under $SDK/build-tools" >&2; exit 1; }

# Signing. Every build is signed with the project's own keystore, which is kept
# in the vault and in Drive so a rebuilt machine cannot change the key. The
# debug keystore is only a fallback for a machine that has neither.
KEYSTORE="${KEYSTORE:-}"
if [[ -z "$KEYSTORE" && -f "$ROOT/android/clinicflow-release.jks" ]]; then
  KEYSTORE="$ROOT/android/clinicflow-release.jks"
  KEY_ALIAS="${KEY_ALIAS:-clinicflow}"
  if [[ -z "${KEYSTORE_PASS:-}" && -f "$ROOT/android/clinicflow-release.pass" ]]; then
    KEYSTORE_PASS="$(cat "$ROOT/android/clinicflow-release.pass")"
  fi
fi
KEYSTORE="${KEYSTORE:-$HOME/.android/debug.keystore}"
KEYSTORE_PASS="${KEYSTORE_PASS:-android}"
KEY_ALIAS="${KEY_ALIAS:-androiddebugkey}"
KEY_PASS="${KEY_PASS:-${KEYSTORE_PASS}}"

ICON_ASSET=""
if [[ -n "$ICON" ]]; then
  ICON_ASSET="assets/branding/center_icon.png"
  python3 tools/make_icon.py "$ICON" "$ICON_ASSET"
fi

# The launcher icon is the brand's own lockup on the coral band's colour, not
# the centre's square upload: that square is the in-app mark only.
python3 tools/make_launcher_icon.py assets/branding/center_icon.png "${CENTRE_COLOUR:-#FFFFFF}"

SYMBOLS="${SYMBOLS_DIR:-$ROOT/build/symbols/$(echo "$PACKAGE" | tr '.' '-')}"
mkdir -p "$SYMBOLS"

echo "building $PACKAGE for provider $PROVIDER"
ORG_GRADLE_PROJECT_appPackageId="$PACKAGE" flutter build apk --release \
  --obfuscate --split-debug-info="$SYMBOLS" \
  --target-platform=android-arm,android-arm64 \
  --dart-define=API_BASE_URL="$API" \
  --dart-define=WEB_APP_URL="$WEB_URL" \
  --dart-define=APP_PACKAGE_ID="$PACKAGE" \
  --dart-define=CENTER_PROVIDER_ID="$PROVIDER" \
  ${ICON_ASSET:+--dart-define=CENTER_ICON=$ICON_ASSET}

APK="build/app/outputs/flutter-apk/app-release.apk"
# Leftover ABI folders from earlier builds carry no engine and only make the
# file bigger; drop them before aligning and signing.
python3 tools/prune_abis.py "$APK"
mkdir -p build dist
OUT="${OUT:-dist/$(echo "$PACKAGE" | tr '.' '-')-release.apk}"
"$BUILD_TOOLS/zipalign" -f -p 4 "$APK" build/aligned.apk
"$BUILD_TOOLS/apksigner" sign \
  --ks "$KEYSTORE" \
  --ks-pass "pass:$KEYSTORE_PASS" \
  --ks-key-alias "$KEY_ALIAS" \
  --key-pass "pass:$KEY_PASS" \
  --v1-signing-enabled true --v2-signing-enabled true --v3-signing-enabled true \
  --out "$OUT" build/aligned.apk
"$BUILD_TOOLS/apksigner" verify --min-sdk-version 21 "$OUT" >/dev/null

echo
echo "apk:    $OUT"
echo "size:   $(wc -c < "$OUT") bytes"
echo "sha256: $(sha256sum "$OUT" | cut -d' ' -f1)"
echo "package: $PACKAGE  ·  provider: $PROVIDER"
echo "symbols: $SYMBOLS"
