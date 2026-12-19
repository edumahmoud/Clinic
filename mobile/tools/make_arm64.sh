#!/usr/bin/env bash
# Strip the 32-bit libraries from a built APK, align it and sign it.
#
#   tools/make_arm64.sh dist/com-clinicflow-nour-release.apk /path/out-arm64.apk
#
# The entries are removed in place with `zip -d` instead of unzipping the APK
# and zipping it again. A re-zip deflates resources.arsc, and Android 11+
# refuses to install an app whose resource table is compressed - the installer
# only says "App not installed". Keeping the archive as built, minus the 32-bit
# libraries, keeps every entry's compression method exactly as Gradle left it.
#
# It then aligns to 4 bytes with page-aligned native libraries and signs with
# the same keystore the release builds use, so the result installs over them.
set -euo pipefail

IN="${1:?input apk}"
OUT="${2:?output apk}"
[[ -f "$IN" ]] || { echo "no such apk: $IN" >&2; exit 2; }

SDK="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-$HOME/android-sdk}}"
BUILD_TOOLS="$SDK/build-tools/$(ls "$SDK/build-tools" | sort -V | tail -1)"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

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

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

cp "$IN" "$WORK/stripped.apk"
zip -q -d "$WORK/stripped.apk" 'lib/armeabi-v7a/*' \
  'META-INF/*.RSA' 'META-INF/*.SF' 'META-INF/*.MF'

"$BUILD_TOOLS/zipalign" -f -p 4 "$WORK/stripped.apk" "$WORK/aligned.apk"
"$BUILD_TOOLS/apksigner" sign \
  --ks "$KEYSTORE" \
  --ks-pass "pass:$KEYSTORE_PASS" \
  --ks-key-alias "$KEY_ALIAS" \
  --key-pass "pass:$KEY_PASS" \
  --v1-signing-enabled true --v2-signing-enabled true --v3-signing-enabled true \
  --out "$OUT" "$WORK/aligned.apk" 2>&1 | grep -v "not protected by signature" || true

# The two checks that decide whether the phone will take it.
python3 - "$OUT" <<'PY'
import sys, zipfile
info = zipfile.ZipFile(sys.argv[1]).getinfo("resources.arsc")
if info.compress_type != zipfile.ZIP_STORED:
    raise SystemExit("resources.arsc is compressed - Android will refuse the install")
print("resources.arsc: stored")
PY
"$BUILD_TOOLS/zipalign" -c -p 4 "$OUT"
"$BUILD_TOOLS/apksigner" verify --min-sdk-version 24 "$OUT"
echo "apk:    $OUT"
echo "size:   $(wc -c < "$OUT") bytes"
echo "sha256: $(sha256sum "$OUT" | cut -d' ' -f1)"
