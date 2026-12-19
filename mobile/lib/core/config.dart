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

  /// One clinic, one app. When a provider id is given, the app opens on that
  /// provider's own services and doctors and never shows the marketplace list:
  /// `--dart-define=CLINICFLOW_PROVIDER_ID=<provider uuid>`
  ///
  /// Empty means the marketplace app, which is what every build was before.
  static String get providerId =>
      _providerIdOverride ?? const String.fromEnvironment('CLINICFLOW_PROVIDER_ID');

  /// The name to put on the sign-in screen before any provider data can be
  /// fetched — a signed-in call is the only way to read a provider, so the
  /// branding has to be given to the build as well:
  /// `--dart-define=CLINICFLOW_PROVIDER_NAME="عيادة النور"`
  static String get providerName =>
      _providerNameOverride ?? const String.fromEnvironment('CLINICFLOW_PROVIDER_NAME');

  static bool get isSingleProvider => providerId.trim().isNotEmpty;

  /// What the app calls itself before the provider's own name is known.
  static String get brandName {
    final name = providerName.trim();
    return name.isEmpty ? 'ClinicFlow' : name;
  }

  static String? _providerIdOverride;
  static String? _providerNameOverride;

  /// Tests build both apps from one binary; this is how they pick which.
  static void overrideProvider({String? id, String? name}) {
    _providerIdOverride = id;
    _providerNameOverride = name;
  }

  static const Duration requestTimeout = Duration(seconds: 20);

  /// The window the availability screen asks for in one call. The API refuses
  /// more than 62 days, so 14 is comfortably inside it.
  static const int availabilityWindowDays = 14;
}
