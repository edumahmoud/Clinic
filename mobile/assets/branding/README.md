# The artwork the launcher icon and the splash are made from

Nothing in this folder is bundled into the app: `assets/branding/` is a build-time
source, and `pubspec.yaml` does not list it under `assets:`.

| File | Purpose |
| --- | --- |
| `center_icon.png` | The mark the launcher icon and the splash are generated from. A centre's build overwrites it with that centre's logo (`tools/build_center.sh`); the file that ships in the repository is this centre's own mark - Itqan's, taken from the logo the centre uploaded to the platform - so a build with no icon input still ships the centre's face and not a stand-in. |
| `launcher_512.png` | The 512px store icon, written by `tools/make_launcher_icon.py` from the same mark. |

The Android resources under `mobile/android/app/src/main/res/` are generated from
this artwork by `python3 tools/make_launcher_icon.py <mark> [background]`: the
adaptive layers, the legacy square icon, the splash images and
`values/colors.xml`. Run it after replacing the artwork, and commit what it writes.

No picture of a brand other than the centre's ships in this repository.
