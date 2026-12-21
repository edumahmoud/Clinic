# App icon

The launcher icon is generated from a single source artwork, not by
`flutter_launcher_icons` (it is not in `pubspec.yaml`). The checked-in files are
the output:

| File | Purpose |
| --- | --- |
| `app_icon_512.png` | store listing / documentation |
| `app_icon_1024.png` | documentation, source for further sizes |

Android resources under `mobile/android/app/src/main/res/`:

| Path | Purpose |
| --- | --- |
| `mipmap-{m,h,xh,xxh,xxxh}dpi/ic_launcher.png` | legacy square icon (48/72/96/144/192 px) |
| `mipmap-{m,h,xh,xxh,xxxh}dpi/ic_launcher_round.png` | legacy round icon |
| `mipmap-{m,h,xh,xxh,xxxh}dpi/ic_launcher_foreground.png` | adaptive foreground, 108 dp canvas (108/162/216/324/432 px), artwork at 70 % so it stays inside the 66 dp safe zone |
| `mipmap-anydpi-v26/ic_launcher.xml`, `ic_launcher_round.xml` | adaptive icon definitions (API 26+) |
| `drawable/ic_launcher_background.xml` | adaptive background gradient, colours sampled from the artwork |

Regenerate after replacing the artwork: compose the background gradient, scale
the cut-out artwork to 70 % for the adaptive layers and 90 % for the legacy
square, centre it, and export at the densities above. Keep the artwork inside
the central 66 % of the 108 dp adaptive canvas; the launcher masks that area to
a circle, squircle or rounded square.
