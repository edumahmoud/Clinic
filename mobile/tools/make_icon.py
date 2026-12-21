#!/usr/bin/env python3
"""Turn one centre's logo into the files an Android build needs.

    python3 tools/make_icon.py path/to/logo.png assets/branding/center_icon.png

Two things happen:
  * the in-app mark (the sign-in screen) is written to the asset path, square
    and at 512px so it stays sharp on every screen;
  * the launcher icons are written into android/app/src/main/res/mipmap-*.

Any square image works; a non-square one is centre-cropped rather than squashed.
"""
import sys
from pathlib import Path

from PIL import Image

# Android's own launcher icon sizes, one per density bucket.
LAUNCHER_SIZES = {
    "mipmap-mdpi": 48,
    "mipmap-hdpi": 72,
    "mipmap-xhdpi": 96,
    "mipmap-xxhdpi": 144,
    "mipmap-xxxhdpi": 192,
}


def square(image: Image.Image, size: int) -> Image.Image:
    image = image.convert("RGBA")
    side = min(image.size)
    left = (image.width - side) // 2
    top = (image.height - side) // 2
    cropped = image.crop((left, top, left + side, top + side))
    return cropped.resize((size, size), Image.LANCZOS)


def main() -> int:
    if len(sys.argv) != 3:
        print(__doc__.strip())
        return 2

    source = Path(sys.argv[1])
    asset = Path(sys.argv[2])
    if not source.is_file():
        print(f"icon not found: {source}")
        return 2

    logo = Image.open(source)
    asset.parent.mkdir(parents=True, exist_ok=True)
    square(logo, 512).save(asset, "PNG")

    res = asset.parent.parent.parent / "android" / "app" / "src" / "main" / "res"
    if res.is_dir():
        for folder, size in LAUNCHER_SIZES.items():
            target = res / folder / "ic_launcher.png"
            if target.parent.is_dir():
                square(logo, size).save(target, "PNG")

    print(f"icon written: {asset}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
