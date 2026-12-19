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

  static const Duration requestTimeout = Duration(seconds: 20);

  /// The window the availability screen asks for in one call. The API refuses
  /// more than 62 days, so 14 is comfortably inside it.
  static const int availabilityWindowDays = 14;
}
