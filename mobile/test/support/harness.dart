import 'package:clinicflow/app.dart';
import 'package:clinicflow/app_scope.dart';
import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/core/net/api_client.dart';
import 'package:clinicflow/core/net/token_holder.dart';
import 'package:clinicflow/core/storage/cache_store.dart';
import 'package:clinicflow/core/storage/token_store.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/appointments/data/appointments_repository.dart';
import 'package:clinicflow/features/appointments/data/notifications_repository.dart';
import 'package:clinicflow/features/auth/data/auth_repository.dart';
import 'package:clinicflow/features/auth/data/session_controller.dart';
import 'package:clinicflow/features/roles/data/membership_repository.dart';
import 'package:clinicflow/features/marketplace/data/marketplace_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_backend.dart';

/// The real app, wired to a fake socket.
class Harness {
  Harness({required this.backend, this.token = 'test-token'}) {
    SharedPreferences.setMockInitialValues(<String, Object>{});
    final holder = TokenHolder();
    api = ApiClient(
      baseUrl: FakeBackend.baseUrl,
      client: backend.client,
      tokenProvider: holder.read,
      onUnauthorized: () => session.expire(),
    );
    cache = MemoryCacheStore();
    memberships = MembershipRepository(api);
    session = SessionController(
      auth: AuthRepository(api),
      tokens: MemoryTokenStore(),
      cache: cache,
      holder: holder,
      memberships: memberships,
    );
    locale = LocaleController(initial: const Locale('ar'));
    marketplace = MarketplaceRepository(api, cache);
    appointments = AppointmentsRepository(api, cache);
    notifications = NotificationsRepository(api);
  }

  final FakeBackend backend;
  final String? token;

  late final ApiClient api;
  late final MemoryCacheStore cache;
  late final SessionController session;
  late final LocaleController locale;
  late final MarketplaceRepository marketplace;
  late final AppointmentsRepository appointments;
  late final NotificationsRepository notifications;
  late final MembershipRepository memberships;

  /// The state the app would be in at launch with no saved token.
  Future<void> signedOut() => session.bootstrap();

  /// Sign-in without going through a screen: the state the app is in after it.
  Future<void> signedIn() async {
    await session.bootstrap();
    if (session.status != SessionStatus.signedIn) {
      await session.signInWithPassword(
        phone: '+201555614624',
        password: 'password1234',
      );
    }
  }

  Future<void> signIn() async {
    await session.signInWithPassword(
      phone: '+201555614624',
      password: 'password1234',
    );
  }

  /// Bootstraps the session the way the app does at launch, then returns it.
  Future<Widget> readyApp() async {
    await session.bootstrap();
    return app();
  }

  Widget app() => ClinicFlowApp(
        session: session,
        locale: locale,
        auth: AuthRepository(api),
        marketplace: marketplace,
        appointments: appointments,
        notifications: notifications,
        memberships: memberships,
      );

  /// Wraps a single screen in the same theme, scope and localisations the app
  /// gives it, for the golden renders.
  Widget screen(
    Widget child, {
    Locale? localeOverride,
    List<NavigatorObserver> observers = const <NavigatorObserver>[],
  }) {
    final activeLocale = localeOverride ?? locale.locale;
    return AppScope(
      session: session,
      locale: locale,
      auth: AuthRepository(api),
      marketplace: marketplace,
      appointments: appointments,
      notifications: notifications,
      memberships: memberships,
      child: MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: buildAppTheme(),
        locale: activeLocale,
        supportedLocales: L10n.supportedLocales,
        localeResolutionCallback: (Locale? device, Iterable<Locale> supported) =>
            activeLocale,
        localizationsDelegates: const <LocalizationsDelegate<Object>>[
          L10n.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        navigatorObservers: observers,
        builder: (BuildContext context, Widget? inner) => L10nScope(
          tag: L10n.tagOf(activeLocale),
          child: Directionality(
            textDirection: activeLocale.languageCode == 'ar'
                ? TextDirection.rtl
                : TextDirection.ltr,
            child: inner ?? const SizedBox.shrink(),
          ),
        ),
        home: child,
      ),
    );
  }
}
