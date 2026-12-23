/// Where the app points and how long it waits.
///
/// The base URL is a build-time value so one binary can talk to a local API, a
/// staging host or production without a code change:
/// `flutter build apk --dart-define=API_BASE_URL=https://api.example.com/api/v1`
/// or, for a file of values, `--dart-define-from-file=env/dev.json`.
///
/// With no value given, a debug or profile build points at the Android
/// emulator's alias for the host machine, which is where `php artisan serve`
/// runs during development. `localhost` is the phone itself, never this laptop,
/// so it is not used here. A release build with no value points at production,
/// which is what the release CI builds.
class AppConfig {
  const AppConfig._();

  static const String _apiBaseOverride = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: '',
  );

  /// The host machine as seen from the Android emulator. 10.0.2.2 is the one
  /// address the emulator routes to the laptop; localhost is the phone itself.
  static const String _emulatorBase = 'http://10.0.2.2:8000/api/v1';

  /// What a release build answers when no value is passed.
  static const String _productionBase =
      'https://clinic-azure-eta.vercel.app/api/v1';

  /// True in an AOT release build; false for `flutter run` and `flutter test`.
  static const bool _isRelease = bool.fromEnvironment('dart.vm.product');

  static const String apiBaseUrl = _apiBaseOverride != ''
      ? _apiBaseOverride
      : (_isRelease ? _productionBase : _emulatorBase);

  /// Where the web client lives. A staff account is sent there from the phone;
  /// the value is a build-time setting like the API base.
  static const String webAppUrl = String.fromEnvironment(
    'WEB_APP_URL',
    defaultValue: '',
  );

  // ---- one centre per build -------------------------------------------
  //
  // Every centre gets its own APK from this same code. The build script
  // (tools/build_center.sh) passes these as --dart-define values:
  //
  //   CENTER_PROVIDER_ID  the centre's provider id; empty means the marketplace app
  //   CENTER_ICON         an asset path the script copies the centre's logo into
  //   APP_PACKAGE_ID      the Android application id, so two centres coexist
  //
  // The icon comes from the build because a provider can only be read by a
  // signed-in patient: there is no public provider endpoint. The centre's name
  // never does: it is the platform's own record, read at runtime, so renaming a
  // centre in the platform renames it in every phone that talks to it.

  static String get centerProviderId =>
      _centerIdOverride ?? const String.fromEnvironment('CENTER_PROVIDER_ID');

  static String get centerIcon =>
      _centerIconOverride ?? const String.fromEnvironment('CENTER_ICON');

  static String get packageId => const String.fromEnvironment(
    'APP_PACKAGE_ID',
    defaultValue: 'com.clinicflow.clinicflow',
  );

  static bool get isSingleProvider => centerProviderId.trim().isNotEmpty;

  /// The app's own name. A centre's name is data from the API; it is never
  /// taken from the build, so a build can never print a name nobody typed.
  // The name the app calls itself before a centre answers. A centre's own name is data
  // from the API and is used wherever it has arrived; this is only the fallback, and it
  // must not name any one centre, or every build prints the same clinic's name.
  static String get brandName => _brandName.isEmpty ? 'ClinicFlow' : _brandName;

  static String _brandName = '';

  /// Called once the API has said which centre this build belongs to.
  static void useBrandName(String name) {
    final clean = name.trim();

    if (clean.isNotEmpty) _brandName = clean;
  }

  static String? _centerIdOverride;
  static String? _centerIconOverride;

  /// Tests build both apps from one binary; this is how they pick which.
  static void overrideCenter({String? id, String? icon}) {
    _centerIdOverride = id;
    _centerIconOverride = icon;
  }

  static const Duration requestTimeout = Duration(seconds: 20);

  /// Signing up and asking for a code make the API send a WhatsApp message
  /// before it answers, so they get a longer line than a list request does.
  // Sending a code makes the API hand a message to the provider before it
  // answers; delivery takes a minute, so the request waits longer than it.
  // The API function is capped at 60 s on the host; waiting twice that only turns a
  // server timeout into a phone that looks frozen.
  static const Duration authTimeout = Duration(seconds: 45);

  /// The window the availability screen asks for in one call. The API refuses
  /// more than 62 days, so 14 is comfortably inside it.
  static const int availabilityWindowDays = 14;
}
