#!/usr/bin/env bash
# Installs the build on the emulator the workflow has just booted, opens the app and
# checks it is still running. A build that fails here never becomes a release, so no
# link is ever handed over for a file that has not installed on a real Android.
#
# This lives in a file because the emulator action runs each line of its `script` in a
# fresh /bin/sh: a variable set on one line is gone on the next, and `${apk}` reached
# `adb install` empty. One file, one shell.
set -euo pipefail

out="mobile/build/app/outputs/flutter-apk"
apk="${out}/app-x86_64-release.apk"
[ -f "${apk}" ] || apk="${out}/app-release.apk"
if [ ! -f "${apk}" ]; then
  echo "::error::No APK to install - the build wrote:"
  ls -l "${out}" || true
  exit 1
fi

echo "installing ${apk} ($(stat -c %s "${apk}") bytes, sha256 $(sha256sum "${apk}" | cut -d' ' -f1))"
adb install -r -g "${apk}"
adb shell pm list packages | grep -qx "package:com.clinicflow.itqan"
echo "the package is on the device"

adb shell monkey -p com.clinicflow.itqan -c android.intent.category.LAUNCHER 1 >/dev/null 2>&1 || true
sleep 15
pid="$(adb shell pidof com.clinicflow.itqan | tr -d '\r')"
if [ -z "${pid}" ]; then
  sleep 10
  pid="$(adb shell pidof com.clinicflow.itqan | tr -d '\r')"
fi
echo "pid: ${pid:-none}"
if [ -z "${pid}" ]; then
  adb logcat -d | tail -120
  echo "::error::The APK installed but the app did not stay open."
  exit 1
fi
echo "installed and running"
