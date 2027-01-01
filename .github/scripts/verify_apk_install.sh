#!/usr/bin/env bash
# Installs every APK the build produced on the emulator the workflow has just
# booted, opens the app from each one and records whether it stayed running.
#
# What this emulator can prove, and what it cannot: it is x86_64, and Android's
# x86_64 images execute x86_64 natively and 32-bit ARM through translation. A
# 64-bit ARM slice installs and then dies the moment Android loads libflutter.so,
# with `is for EM_AARCH64 (183) instead of EM_X86_64 (62)` in logcat. So:
#   - every file must install (that is the step that fails on a phone),
#   - at least one file must run, which is how the app's own code is exercised.
# The 64-bit phone file's evidence is the install; the run is proven by the same
# build's x86_64 file, which carries the same manifest, resources and Dart code.
set -euo pipefail

out="mobile/build/app/outputs/flutter-apk"
gate="mobile/build/gate"
package_default="com.clinicflow.itqan"

apks=()
for candidate in \
  "${out}/app-release.apk" \
  "${gate}/app-x86_64-release.apk" \
  "${out}/app-x86_64-release.apk" \
  "${gate}/app-arm64-v8a-release.apk" \
  "${out}/app-arm64-v8a-release.apk" \
  "${out}/app-armeabi-v7a-release.apk"; do
  if [ -f "${candidate}" ]; then
    apks+=("${candidate}")
  fi
done
if [ "${#apks[@]}" -eq 0 ]; then
  echo "::error::No APK to install - the build wrote:"
  ls -l "${out}" "${gate}" 2>/dev/null || true
  exit 1
fi

has_armeabi() {
  python3 - "$1" <<'PY'
import sys, zipfile
names = zipfile.ZipFile(sys.argv[1]).namelist()
sys.exit(0 if any(n.startswith('lib/armeabi-v7a/') for n in names) else 1)
PY
}

installed_failures=""
ran=""

for apk in "${apks[@]}"; do
  echo "=== ${apk} ($(stat -c %s "${apk}") bytes, sha256 $(sha256sum "${apk}" | cut -d' ' -f1))"

  # The application id this file installs as, read from the file itself: a
  # diagnostic build carries its own id and the check has to follow it.
  package="$(aapt dump badging "${apk}" 2>/dev/null | sed -n "s/^package: name='\([^']*\)'.*/\1/p" | head -1)"
  if [ -z "${package}" ]; then
    package="${package_default}"
  fi
  echo "application id: ${package}"
  adb uninstall "${package}" >/dev/null 2>&1 || true

  # A universal file carries an arm64 slice, and this emulator would take that
  # slice and die on it. Asking for the 32-bit one installs what a 32-bit phone
  # would install, and it is the slice this image can actually execute.
  abi=()
  if has_armeabi "${apk}"; then
    abi=(--abi armeabi-v7a)
    echo "installing the armeabi-v7a slice of this file"
  fi

  if ! adb install -r -g "${abi[@]}" "${apk}"; then
    echo "::error::${apk} did not install."
    installed_failures="${installed_failures} $(basename "${apk}")"
    continue
  fi
  if ! adb shell pm list packages | grep -qx "package:${package}"; then
    echo "::error::${apk} installed but the package is not on the device."
    installed_failures="${installed_failures} $(basename "${apk}")"
    continue
  fi
  echo "$(basename "${apk}"): installed"

  adb shell monkey -p "${package}" -c android.intent.category.LAUNCHER 1 >/dev/null 2>&1 || true
  pid=""
  for _ in 1 2 3 4 5 6; do
    sleep 10
    pid="$(adb shell pidof "${package}" 2>/dev/null | tr -d '\r' || true)"
    if [ -n "${pid}" ]; then
      break
    fi
  done

  if [ -n "${pid}" ]; then
    echo "$(basename "${apk}"): running, pid ${pid}"
    ran="${ran} $(basename "${apk}")"
  else
    echo "$(basename "${apk}"): installed, but the app is not running"
    adb logcat -d | grep -E "AndroidRuntime|UnsatisfiedLinkError|FATAL" | tail -12 || true
  fi
  adb shell am force-stop "${package}" >/dev/null 2>&1 || true
done

echo "----- summary"
if [ -n "${installed_failures}" ]; then
  echo "::error::Did not install:${installed_failures}"
  exit 1
fi
if [ -z "${ran}" ]; then
  echo "::error::Every file installed, but the app did not run from any of them."
  exit 1
fi
echo "every file installed; the app ran from:${ran}"
