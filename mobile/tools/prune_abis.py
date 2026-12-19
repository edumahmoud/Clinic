#!/usr/bin/env python3
"""Drop ABI folders that carry no engine from a built APK.

    python3 tools/prune_abis.py build/app/outputs/flutter-apk/app-release.apk

Gradle merges native libraries from every ABI it has ever built into
`merged_native_libs`, so an APK built for arm and arm64 can still carry a couple
of leftover `lib/x86_64/*.so` files from an earlier run. They are dead weight:
without `libflutter.so` in that folder the APK could never run there anyway.
Removing them keeps the file small enough to hand over and makes the ABI list
the truth. The APK is rewritten in place, before it is aligned and signed.
"""
import os
import shutil
import sys
import tempfile
import zipfile


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__.strip())
        return 2

    apk = sys.argv[1]
    with zipfile.ZipFile(apk) as archive:
        names = archive.namelist()
        folders = {n.split("/")[1] for n in names if n.startswith("lib/")}
        complete = {n.split("/")[1] for n in names if n.endswith("/libflutter.so")}
        dead = sorted(folders - complete)

        if not dead:
            print(f"abis: {', '.join(sorted(folders))} (nothing to prune)")
            return 0

        handle, temp_path = tempfile.mkstemp(suffix=".apk")
        os.close(handle)
        with zipfile.ZipFile(temp_path, "w", zipfile.ZIP_DEFLATED) as out:
            for item in archive.infolist():
                if any(item.filename.startswith(f"lib/{abi}/") for abi in dead):
                    continue
                out.writestr(item, archive.read(item.filename))

    shutil.move(temp_path, apk)
    print(f"abis: {', '.join(sorted(complete))} (dropped {', '.join(dead)})")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
