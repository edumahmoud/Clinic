import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/branding.dart';
import 'core/centre.dart';
import 'core/config.dart';
import 'core/i18n/l10n.dart';
import 'core/net/api_client.dart';
import 'core/push/push_service.dart';
import 'core/net/token_holder.dart';
import 'core/storage/cache_store.dart';
import 'core/storage/token_store.dart';
import 'features/appointments/data/appointments_repository.dart';
import 'features/appointments/data/notifications_repository.dart';
import 'features/appointments/ui/booking_details_page.dart';
import 'features/auth/data/auth_repository.dart';
import 'features/auth/data/session_controller.dart';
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

  // The centre this build belongs to, confirmed against the platform: a
  // re-seeded database keeps the centre and gives it a new id, and a build
  // pinned to the old one would answer «حدث خطأ» on every centre screen.
  // Who the app is for, and how it looks: the name, the colour and the logo
  // come from the platform, never from the build. Loaded before the first
  // frame so the splash is already the centre's own.
  //
  // The copy this phone kept is applied first, so the first frame carries the
  // centre's mark instead of an empty band that fills in a second later; the
  // network still answers below, and a changed answer replaces it.
  final Branding? kept = await Branding.readCache(cache);
  final Branding? branding = await Branding.load(api, cache: cache);
  // The freshest answer, else the one this phone kept. The unbranded palette is
  // for a phone that has never heard who its centre is: a read that failed
  // while the phone already knows its centre is not a reason to repaint the app
  // in a colour the centre never chose.
  Branding.applyLaunch(kept: kept, fresh: branding);
  if (branding != null) {
    if (AppConfig.isSingleProvider &&
        branding.providerId.isNotEmpty &&
        branding.providerId != AppConfig.centerProviderId) {
      AppConfig.overrideCenter(
        id: branding.providerId,
        icon: AppConfig.centerIcon.isEmpty ? null : AppConfig.centerIcon,
      );
    }
  } else {
    // The platform did not name a centre this launch. It then tries again by
    // itself, below.
    if (AppConfig.isSingleProvider) {
      final String centre = await resolveCentreId(api);
      if (centre != AppConfig.centerProviderId) {
        AppConfig.overrideCenter(
          id: centre,
          icon: AppConfig.centerIcon.isEmpty ? null : AppConfig.centerIcon,
        );
      }
    }
  }
  await session.bootstrap();

  final notifications = NotificationsRepository(api);
  final navigatorKey = GlobalKey<NavigatorState>();

  runApp(
    ClinicFlowApp(
      session: session,
      locale: locale,
      auth: AuthRepository(api),
      marketplace: MarketplaceRepository(api, cache),
      appointments: AppointmentsRepository(api, cache),
      notifications: notifications,
      memberships: MembershipRepository(api),
      navigatorKey: navigatorKey,
      // The centre can rename itself, pick another colour or upload another logo
      // while the phone is in a pocket: the app reads it again when it comes back
      // to the foreground, at most once a minute.
      onResumed: () => Branding.refresh(api, cache: cache),
    ),
  );

  // A launch that could not read the centre tries again on its own: the app is
  // already on screen, and the first answer to arrive repaints it.
  unawaited(_retryBranding(api, cache));

  // The phone's own notifications. Started after the first frame so a tap that
  // launched the app has a navigator to open the visit on; a phone without
  // Play services, or a person who said no, simply carries on without it.
  final push = PushService(
    notifications: notifications,
    session: session,
    onOpen: (String appointmentId) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final context = navigatorKey.currentContext;
        if (context == null) {
          return;
        }
        Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => BookingDetailsPage(appointmentId: appointmentId),
          ),
        );
      });
    },
  );
  unawaited(push.start());
}

/// Two more tries for a launch that could not read who the app is for, spaced a
/// few seconds apart. Stops as soon as an answer lands: [Branding.refresh] applies
/// it and the app repaints itself.
Future<void> _retryBranding(ApiClient api, CacheStore cache) async {
  for (int attempt = 0; attempt < 2 && !Branding.isKnown; attempt++) {
    await Future<void>.delayed(Duration(seconds: 3 + attempt * 4));
    await Branding.refresh(api, force: true, cache: cache);
  }
}
