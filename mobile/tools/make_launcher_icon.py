#!/usr/bin/env python3
"""Build the launcher icon from the centre's mark.

    python3 tools/make_launcher_icon.py [assets/branding/center_icon.png] [bg]

The mark is used exactly as shipped: its own colours, its own words, no plate,
no recolouring, no substitute mark. Only its size is ours. It sits on the
background given as the second argument - the centre's own colour for a centre
build, white for the neutral mark the repository ships - and the app carries no
picture of its own: nothing here names or depicts a brand other than the
centre's.

The adaptive icon is a 108dp canvas with a 72dp safe zone; the lockup is scaled
so that its furthest ink from the centre lands just inside the safe circle, so
a circle launcher, a squircle and a rounded square all show the whole mark.
Pre-26 devices get a flat square icon with the same artwork, and a 512px store
icon is written alongside.
"""
import sys
from pathlib import Path

from PIL import Image

CORAL = (0xE2, 0x58, 0x45, 255)  # AppTheme.coral

# 108dp canvas per density bucket.
FOREGROUND_SIZES = {
    "mipmap-mdpi": 108,
    "mipmap-hdpi": 162,
    "mipmap-xhdpi": 216,
    "mipmap-xxhdpi": 324,
    "mipmap-xxxhdpi": 432,
}
# Flat icon for devices before API 26.
LEGACY_SIZES = {
    "mipmap-mdpi": 48,
    "mipmap-hdpi": 72,
    "mipmap-xhdpi": 96,
    "mipmap-xxhdpi": 144,
    "mipmap-xxxhdpi": 192,
}
SAFE_RADIUS_DP = 33.0  # the 66dp safe zone, 3dp inside the 72dp mask circle
STORE_SIZE = 512


def ink_box(image: Image.Image) -> Image.Image:
    """Crop the transparent margin so the artwork fills the box it is given."""
    alpha = image.getchannel("A")
    box = alpha.getbbox()
    return image.crop(box) if box else image


def fitted(art: Image.Image, width: int) -> Image.Image:
    height = round(art.height * width / art.width)
    return art.resize((width, height), Image.LANCZOS)


def ink_radius_fraction(art: Image.Image) -> float:
    """Furthest ink from the artwork's centre, as a fraction of its width."""
    import numpy as np

    alpha = np.array(art.getchannel("A"))
    ys, xs = np.where(alpha > 16)
    cx, cy = (xs.min() + xs.max()) / 2, (ys.min() + ys.max()) / 2
    radius = float(np.sqrt((xs - cx) ** 2 + (ys - cy) ** 2).max())
    return radius / art.width


def centred(canvas: Image.Image, art: Image.Image) -> Image.Image:
    canvas.alpha_composite(
        art, ((canvas.width - art.width) // 2, (canvas.height - art.height) // 2)
    )
    return canvas


def main() -> int:
    source = Path(sys.argv[1] if len(sys.argv) > 1 else "assets/branding/center_icon.png")
    if not source.is_file():
        print(f"lockup not found: {source}")
        return 2
    root = Path(__file__).resolve().parent.parent
    art = ink_box(Image.open(source).convert("RGBA"))
    background = sys.argv[2] if len(sys.argv) > 2 else "#FFFFFF"
    plate = tuple(int(background.lstrip("#")[i : i + 2], 16) for i in (0, 2, 4)) + (255,)

    # Scale that keeps every ink pixel inside the safe circle.
    fraction = ink_radius_fraction(art)
    safe_width_dp = SAFE_RADIUS_DP / fraction

    res = root / "android" / "app" / "src" / "main" / "res"
    for folder, canvas_px in FOREGROUND_SIZES.items():
        canvas = Image.new("RGBA", (canvas_px, canvas_px), (0, 0, 0, 0))
        width = round(canvas_px * safe_width_dp / 108)
        target = res / folder / "ic_launcher_foreground.png"
        if target.parent.is_dir():
            centred(canvas, fitted(art, width)).save(target, "PNG")

    for folder, size in LEGACY_SIZES.items():
        canvas = Image.new("RGBA", (size, size), plate)
        target = res / folder / "ic_launcher.png"
        if target.parent.is_dir():
            centred(canvas, fitted(art, round(size * 0.86))).save(target, "PNG")

    store = root / "assets" / "branding" / "launcher_512.png"
    store.parent.mkdir(parents=True, exist_ok=True)
    centred(
        Image.new("RGBA", (STORE_SIZE, STORE_SIZE), plate),
        fitted(art, round(STORE_SIZE * 0.80)),
    ).save(store, "PNG")

    # Anything left over from an older mark goes: the round icon (the manifest
    # names no roundIcon, so its xml and pngs are dead weight), the drawable
    # copies of the foreground/background the round icon alone pointed at, and
    # the night splash, whose android12splash.png was the old art still painted
    # by a phone in dark mode. With no night copy, dark mode falls back to the
    # splash written above.
    for stale in list(res.glob("mipmap-*/ic_launcher_round.png")) + list(
        res.glob("drawable*/ic_launcher_foreground.png")
    ) + list(res.glob("drawable*/ic_launcher_background.png")) + list(
        res.glob("drawable-night-*/android12splash.png")
    ):
        stale.unlink()
    round_xml = res / "mipmap-anydpi-v26" / "ic_launcher_round.xml"
    if round_xml.is_file():
        round_xml.unlink()
    for empty in res.glob("drawable-night-*"):
        if empty.is_dir() and not any(empty.iterdir()):
            empty.rmdir()

    colours = res / "values" / "colors.xml"
    colours.parent.mkdir(parents=True, exist_ok=True)
    colours.write_text(
        '<?xml version="1.0" encoding="utf-8"?>\n'
        "<resources>\n"
        f'    <color name="ic_launcher_background">{background}</color>\n'
        "</resources>\n",
        encoding="utf-8",
    )

    adaptive = res / "mipmap-anydpi-v26" / "ic_launcher.xml"
    adaptive.parent.mkdir(parents=True, exist_ok=True)
    adaptive.write_text(
        '<?xml version="1.0" encoding="utf-8"?>\n'
        '<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">\n'
        '    <background android:drawable="@color/ic_launcher_background" />\n'
        '    <foreground android:drawable="@mipmap/ic_launcher_foreground" />\n'
        "</adaptive-icon>\n",
        encoding="utf-8",
    )

    print(
        f"launcher icon written from {source} "
        f"(lockup {safe_width_dp:.1f}dp wide on a 108dp canvas)"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
