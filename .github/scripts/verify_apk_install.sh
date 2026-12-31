#!/usr/bin/env bash
# Installs every APK the build produced on the emulator the workflow has just
# booted, opens the app from each one and checks it is still running. A build
# that fails here never becomes a release, so no link is ever handed over for a
# file that has not installed on a real Android.
#
# This lives in a file because the emulator action runs each line of its `script`
# in a fresh /bin/sh: a variable set on one line is gone on the next.
set -euo pipefail

out="mobile/build/app/outputs/flutter-apk"
package="com.clinicflow.itqan"

# The phone files first - they are the ones that get handed over - then the
# x86_64 one the emulator runs natively.
apks=()
for name in app-arm64-v8a-release.apk app-armeabi-v7a-release.apk \
            app-x86_64-release.apk app-release.apk; do
  [ -f "${out}/${name}" ] && apks+=("${out}/${name}")
done
if [ "${#apks[@]}" -eq 0 ]; then
  echo "::error::No APK to install - the build wrote:"
  ls -l "${out}" || true
  exit 1
fi

failed=""
for apk in "${apks[@]}"; do
  echo "=== ${apk} ($(stat -c %s "${apk}") bytes, sha256 $(sha256sum "${apk}" | cut -d' ' -f1))"
  adb uninstall "${package}" >/dev/null 2>&1 || true
  if ! adb install -r -g "${apk}"; then
    echo "::error::${apk} did not install."
    failed="${failed} ${apk}(install)"
    continue
  fi
  if ! adb shell pm list packages | grep -qx "package:${package}"; then
    echo "::error::${apk} installed but the package is not on the device."
    failed="${failed} ${apk}(missing)"
    continue
  fi
  adb shell monkey -p "${package}" -c android.intent.category.LAUNCHER 1 >/dev/null 2>&1 || true
  sleep 20
  pid="$(adb shell pidof "${package}" | tr -d '\r')"
  if [ -z "${pid}" ]; then
    sleep 15
    pid="$(adb shell pidof "${package}" | tr -d '\r')"
  fi
  echo "pid: ${pid:-none}"
  if [ -z "${pid}" ]; then
    adb logcat -d | tail -80
    echo "::error::${apk} installed but the app did not stay open."
    failed="${failed} ${apk}(launch)"
    continue
  fi
  echo "${apk}: installed and running"
done

if [ -n "${failed}" ]; then
  echo "::error::These files failed the gate:${failed}"
  exit 1
fi
echo "every file installed and opened"
