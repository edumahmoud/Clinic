import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/config.dart';
import 'core/i18n/l10n.dart';
import 'core/net/api_client.dart';
import 'core/net/token_holder.dart';
import 'core/storage/cache_store.dart';
import 'core/storage/token_store.dart';
import 'features/appointments/data/appointments_repository.dart';
import 'features/appointments/data/notifications_repository.dart';
import 'features/auth/data/auth_repository.dart';
import 'features/auth/data/session_controller.dart';
import 'features/doctor/data/doctor_repository.dart';
import 'features/roles/data/membership_repository.dart';
import 'features/marketplace/data/marketplace_repository.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting();

  final holder = TokenHolder();
  final cache = PrefsCacheStore();

  late final SessionController session;

  final api = ApiClient(
    baseUrl: AppConfig.apiBaseUrl,
    tokenProvider: holder.read,
    onUnauthorized: () => session.expire(),
  );

  session = SessionController(
    auth: AuthRepository(api),
    tokens: SecureTokenStore(),
    cache: cache,
    holder: holder,
    memberships: MembershipRepository(api),
  );

  final locale = LocaleController();
  await locale.load();
  await session.bootstrap();

  runApp(
    ClinicFlowApp(
      session: session,
      locale: locale,
      auth: AuthRepository(api),
      marketplace: MarketplaceRepository(api, cache),
      appointments: AppointmentsRepository(api, cache),
      notifications: NotificationsRepository(api),
      memberships: MembershipRepository(api),
      doctor: DoctorRepository(api),
    ),
  );
}
