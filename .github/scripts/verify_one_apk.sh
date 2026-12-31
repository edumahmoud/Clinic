#!/usr/bin/env bash
# Installs one APK on the emulator this job has just booted, opens the app and
# checks it is still running. Used by the arm64 check, where the machine and the
# image are both arm64, so the file under test is the file a 64-bit phone gets.
set -euo pipefail

apk="${1:?an apk path is required}"
package="com.clinicflow.itqan"

echo "=== ${apk} ($(stat -f%z "${apk}" 2>/dev/null || stat -c %s "${apk}") bytes)"
adb uninstall "${package}" >/dev/null 2>&1 || true
adb install -r -g "${apk}"
adb shell pm list packages | grep -qx "package:${package}" || {
  echo "::error::The package is not on the device after install."
  exit 1
}
echo "installed"

adb shell monkey -p "${package}" -c android.intent.category.LAUNCHER 1 >/dev/null 2>&1 || true
pid=""
for _ in 1 2 3 4 5 6; do
  sleep 10
  pid="$(adb shell pidof "${package}" 2>/dev/null | tr -d '\r' || true)"
  if [ -n "${pid}" ]; then
    break
  fi
done

if [ -z "${pid}" ]; then
  adb logcat -d | tail -120
  echo "::error::The APK installed but the app did not stay open."
  exit 1
fi
echo "installed and running, pid ${pid}"
