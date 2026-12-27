#!/usr/bin/env bash
#
# One centre, one app: build an APK for a centre from this same code.
#
# The code is the same for every centre. What a build carries is the centre's
# id, its icon and its package id, all as `--dart-define` values, and nothing
# else: the name, the colour and the logo on screen come from `GET /branding`
# at launch, so renaming a centre in the console renames it on every phone
# without a new build.
#
#   tools/build_center.sh \
#     --provider-id 80a70d10-a4cc-48e4-86ed-af66f7194e19 \
#     --icon /path/to/logo.png \
#     --package-id com.itqan.tamiya \
#     --out /tmp/apk
#
# Every argument is optional except the provider id: a run with no icon keeps
# the bundled one, and a run with no package id keeps the app's own.
set -euo pipefail

usage() {
  sed -n '2,20p' "$0" | sed 's/^# \{0,1\}//'
  cat <<'TXT'

Options:
  --provider-id ID    the centre's provider id, as the console shows it (required)
  --icon PATH         the centre's logo; copied into the app and used by the launcher
  --package-id ID     the Android application id, so two centres coexist on a phone
  --api-base URL      the API this build talks to (default: production)
  --out DIR           where the APK is copied (default: ./build/centre-apk)
  --skip-launcher-icons   do not re-render the Android launcher icons
  --dry-run           print what would run, build nothing
TXT
}

PROVIDER_ID=""
ICON=""
PACKAGE_ID=""
API_BASE="https://clinic-azure-eta.vercel.app/api/v1"
OUT_DIR="./build/centre-apk"
LAUNCHER_ICONS=1
DRY_RUN=0

while [ $# -gt 0 ]; do
  case "$1" in
    --provider-id) PROVIDER_ID="${2:-}"; shift 2 ;;
    --icon) ICON="${2:-}"; shift 2 ;;
    --package-id) PACKAGE_ID="${2:-}"; shift 2 ;;
    --api-base) API_BASE="${2:-}"; shift 2 ;;
    --out) OUT_DIR="${2:-}"; shift 2 ;;
    --skip-launcher-icons) LAUNCHER_ICONS=0; shift ;;
    --dry-run) DRY_RUN=1; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "unknown argument: $1" >&2; usage >&2; exit 2 ;;
  esac
done

if [ -z "$PROVIDER_ID" ]; then
  echo "--provider-id is required: a build that names no centre is the marketplace app, not a centre's." >&2
  exit 2
fi

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MOBILE="$REPO_ROOT/mobile"
ICON_ASSET="assets/branding/center_icon.png"

run() {
  if [ "$DRY_RUN" = "1" ]; then
    echo "+ $*"
  else
    "$@"
  fi
}

if [ -n "$ICON" ]; then
  if [ ! -f "$ICON" ]; then
    echo "icon not found: $ICON" >&2
    exit 2
  fi
  run cp "$ICON" "$MOBILE/$ICON_ASSET"
fi

DART_DEFINES=(
  "--dart-define=CENTER_PROVIDER_ID=$PROVIDER_ID"
  "--dart-define=CENTER_ICON=$ICON_ASSET"
  "--dart-define=API_BASE_URL=$API_BASE"
)

if [ -n "$PACKAGE_ID" ]; then
  DART_DEFINES+=("--dart-define=APP_PACKAGE_ID=$PACKAGE_ID")
fi

cd "$MOBILE"
run flutter pub get

if [ "$LAUNCHER_ICONS" = "1" ] && [ -n "$ICON" ]; then
  # The launcher icon is a rendered asset, not a runtime one, so it is the one
  # thing about a centre that has to be baked: it is generated here from the
  # same logo the app draws on its splash.
  cat > "$MOBILE/flutter_launcher_icons-centre.yaml" <<YAML
flutter_launcher_icons:
  image_path: "$ICON_ASSET"
  android: true
  ios: false
  adaptive_icon_background: "#FFFFFF"
  adaptive_icon_foreground: "$ICON_ASSET"
YAML
  run dart run flutter_launcher_icons -f flutter_launcher_icons-centre.yaml
fi

run flutter build apk --release "${DART_DEFINES[@]}"

mkdir -p "$OUT_DIR"
if [ "$DRY_RUN" = "0" ]; then
  SLUG="$(printf '%s' "$PROVIDER_ID" | cut -c1-8)"
  cp "$MOBILE/build/app/outputs/flutter-apk/app-release.apk" "$OUT_DIR/clinicflow-$SLUG.apk"
  echo "APK: $OUT_DIR/clinicflow-$SLUG.apk"
fi
