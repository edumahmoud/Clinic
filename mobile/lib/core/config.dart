/// Where the app points and how long it waits.
///
/// The base URL is a build-time value so one binary can talk to a local API, a
/// staging host or production without a code change:
/// `flutter build apk --dart-define=API_BASE_URL=https://api.example.com/api/v1`
///
/// The default is the Android emulator's alias for the host machine, which is
/// where `php artisan serve` runs during development.
class AppConfig {
  const AppConfig._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://clinic-azure-eta.vercel.app/api/v1',
  );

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
  //   CENTER_NAME         the name on the sign-in screen, before any API call
  //   CENTER_ICON         an asset path the script copies the centre's logo into
  //   APP_PACKAGE_ID      the Android application id, so two centres coexist
  //
  // The name and the icon come from the build because a provider can only be
  // read by a signed-in patient: there is no public provider endpoint.

  static String get centerProviderId =>
      _centerIdOverride ?? const String.fromEnvironment('CENTER_PROVIDER_ID');

  static String get centerName =>
      _centerNameOverride ?? const String.fromEnvironment('CENTER_NAME');

  static String get centerIcon =>
      _centerIconOverride ?? const String.fromEnvironment('CENTER_ICON');

  static String get packageId => const String.fromEnvironment(
        'APP_PACKAGE_ID',
        defaultValue: 'com.clinicflow.clinicflow',
      );

  static bool get isSingleProvider => centerProviderId.trim().isNotEmpty;

  /// The app's own name. A centre's name is data from the API; it is never
  /// taken from the build, so a build can never print a name nobody typed.
  static String get brandName => 'إتقان';

  static String? _centerIdOverride;
  static String? _centerNameOverride;
  static String? _centerIconOverride;

  /// Tests build both apps from one binary; this is how they pick which.
  static void overrideCenter({String? id, String? name, String? icon}) {
    _centerIdOverride = id;
    _centerNameOverride = name;
    _centerIconOverride = icon;
  }

  static const Duration requestTimeout = Duration(seconds: 20);

  /// Signing up and asking for a code make the API send a WhatsApp message
  /// before it answers, so they get a longer line than a list request does.
  // Sending a code makes the API hand a message to the provider before it
  // answers; delivery takes a minute, so the request waits longer than it.
  static const Duration authTimeout = Duration(seconds: 120);

  /// The window the availability screen asks for in one call. The API refuses
  /// more than 62 days, so 14 is comfortably inside it.
  static const int availabilityWindowDays = 14;
}
