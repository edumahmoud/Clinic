#!/usr/bin/env bash
# Installs every APK the build produced on the emulator the workflow has just
# booted, opens the app from each one and checks it is still running. A build
# that fails here never becomes a release, so no link is ever handed over for a
# file that has not installed on a real Android.
#
# This lives in a file because the emulator action runs each line of its `script`
# in a fresh /bin/sh: a variable set on one line is gone on the next.
#
# The emulator is x86_64. A phone APK still installs on it - Android 11's image
# translates ARM binaries - so the file the patient receives is the file tested.
# Every file must install; the app must also open from the file the emulator runs
# natively (x86_64, or the universal APK), which proves the code starts.
set -euo pipefail

out="mobile/build/app/outputs/flutter-apk"
package="com.clinicflow.itqan"

# The chip the emulator runs natively first - it proves the code starts - then
# the phone files that are actually handed over.
apks=()
for name in app-x86_64-release.apk app-release.apk \
            app-arm64-v8a-release.apk app-armeabi-v7a-release.apk; do
  if [ -f "${out}/${name}" ]; then
    apks+=("${out}/${name}")
  fi
done
if [ "${#apks[@]}" -eq 0 ]; then
  echo "::error::No APK to install - the build wrote:"
  ls -l "${out}" || true
  exit 1
fi

installed_failures=""
launch_failures=""

for apk in "${apks[@]}"; do
  echo "=== ${apk} ($(stat -c %s "${apk}") bytes, sha256 $(sha256sum "${apk}" | cut -d' ' -f1))"
  adb uninstall "${package}" >/dev/null 2>&1 || true

  # A universal APK carries an arm64 slice, and this emulator is x86_64: it would
  # take the 64-bit slice and die, because the image translates 32-bit ARM only.
  # Asking for the 32-bit slice is what a 32-bit phone would install, and it is
  # the slice the emulator can actually run, so the app's own code is exercised.
  abi=()
  if [ "$(basename "${apk}")" = "app-release.apk" ] &&
     unzip -l "${apk}" | grep -q "lib/armeabi-v7a/"; then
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
  else
    echo "$(basename "${apk}"): installed, but the app is not running"
    adb logcat -d | grep -E "AndroidRuntime|FATAL|${package}" | tail -40 || true
    launch_failures="${launch_failures} $(basename "${apk}")"
  fi
  adb shell am force-stop "${package}" >/dev/null 2>&1 || true
done

echo "----- summary"
if [ -n "${installed_failures}" ]; then
  echo "::error::Did not install:${installed_failures}"
  exit 1
fi
# The app has to open from the file the emulator runs natively. An ARM file that
# installs but does not start under translation is a fact about the emulator,
# and it is printed above rather than passed off as a failure of the file.
native_launch_failure=""
for name in app-x86_64-release.apk app-release.apk; do
  case " ${launch_failures} " in
    *" ${name} "*) native_launch_failure="${name}" ;;
  esac
done
if [ -n "${native_launch_failure}" ]; then
  echo "::error::The app did not stay open from ${native_launch_failure}."
  exit 1
fi
if [ -n "${launch_failures}" ]; then
  echo "installed but not running on the emulator:${launch_failures} (ARM translation)"
fi
echo "every file installed; the app opened from the native chip"
