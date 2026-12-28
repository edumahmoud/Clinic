import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'app_scope.dart';
import 'core/branding.dart';
import 'core/i18n/l10n.dart';
import 'core/theme/app_theme.dart';
import 'features/appointments/data/appointments_repository.dart';
import 'features/appointments/data/notifications_repository.dart';
import 'features/auth/data/auth_repository.dart';
import 'features/auth/data/session_controller.dart';
import 'features/auth/ui/brand_mark.dart';
import 'features/auth/ui/password_sign_in_page.dart';
import 'features/marketplace/data/marketplace_repository.dart';
import 'features/roles/data/membership_repository.dart';
import 'features/roles/ui/role_gate.dart';

/// Watches the page stack. A screen that animates its list in uses it to play
/// the same entrance again when the page above it is closed.
final RouteObserver<ModalRoute<void>> appRouteObserver =
    RouteObserver<ModalRoute<void>>();

class ClinicFlowApp extends StatefulWidget {
  const ClinicFlowApp({
    required this.session,
    required this.locale,
    required this.auth,
    required this.marketplace,
    required this.appointments,
    required this.notifications,
    required this.memberships,
    this.navigatorKey,
    this.onResumed,
    super.key,
  });

  final SessionController session;
  final LocaleController locale;
  final AuthRepository auth;
  final MarketplaceRepository marketplace;
  final AppointmentsRepository appointments;
  final NotificationsRepository notifications;
  final MembershipRepository memberships;

  /// The app's one navigator, so a notification that arrives before any screen
  /// is on top can still open the visit it is about.
  final GlobalKey<NavigatorState>? navigatorKey;

  /// Called when the app comes back to the foreground. The centre's name, colour
  /// and logo can change while the app was away, so this is where they are read
  /// again rather than only at launch.
  final Future<void> Function()? onResumed;

  @override
  State<ClinicFlowApp> createState() => _ClinicFlowAppState();
}

class _ClinicFlowAppState extends State<ClinicFlowApp>
    with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) {
      return;
    }

    final Future<void> Function()? onResumed = widget.onResumed;

    if (onResumed != null) {
      unawaited(onResumed());
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      // The language, and who the app is for: a fresh branding answer repaints
      // the palette and the titles without restarting the app.
      listenable: Listenable.merge(<Listenable>[
        widget.locale,
        Branding.revision,
      ]),
      builder: (BuildContext context, Widget? _) {
        return AppScope(
          session: widget.session,
          locale: widget.locale,
          auth: widget.auth,
          marketplace: widget.marketplace,
          appointments: widget.appointments,
          notifications: widget.notifications,
          memberships: widget.memberships,
          child: MaterialApp(
            navigatorKey: widget.navigatorKey,
            // The centre's own name, from the platform. A build that has not
            // been told which centre it belongs to has no name to print, and
            // prints none: the platform's own name is not the app's name.
            title: Branding.current.name.trim(),
            debugShowCheckedModeBanner: false,
            theme: buildAppTheme(),
            locale: widget.locale.locale,
            supportedLocales: L10n.supportedLocales,
            // The chosen language is exactly what the patient picked, and the
            // app never rounds it to the phone's own: Arabic is فصحى.
            localeResolutionCallback: (
              Locale? device,
              Iterable<Locale> supported,
            ) => widget.locale.locale,
            localizationsDelegates: const <LocalizationsDelegate<Object>>[
              L10n.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            builder: (BuildContext context, Widget? child) => L10nScope(
              tag: widget.locale.tag,
              child: Directionality(
                textDirection: widget.locale.isArabic
                    ? TextDirection.rtl
                    : TextDirection.ltr,
                child: child ?? const SizedBox.shrink(),
              ),
            ),
            navigatorObservers: <NavigatorObserver>[appRouteObserver],
            home: const _RootGate(),
          ),
        );
      },
    );
  }
}

/// Decides what the app opens on: the splash while the saved token is checked,
/// the sign-in page when there is nobody, the shell when there is somebody.
class _RootGate extends StatelessWidget {
  const _RootGate();

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;
    return ListenableBuilder(
      listenable: session,
      builder: (BuildContext context, Widget? _) {
        switch (session.status) {
          case SessionStatus.starting:
            return const _Splash();
          case SessionStatus.signedOut:
            return const PasswordSignInPage();
          case SessionStatus.signedIn:
            return const RoleGate();
        }
      },
    );
  }
}

class _Splash extends StatelessWidget {
  const _Splash();

  @override
  Widget build(BuildContext context) {
    // The mark is the first thing on the screen and the only thing on it: it
    // takes a real share of the phone, and grows on a bigger one.
    final double mark = BrandMark.splashSize(MediaQuery.sizeOf(context));
    return Scaffold(
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            BrandMark(size: mark),
            const SizedBox(height: AppSpacing.md),
            // The centre's own name, and nothing when the platform has not
            // said who this app is for: a name the build invented would be a
            // name nobody typed.
            if (Branding.current.name.trim().isNotEmpty)
              Text(
                Branding.current.name,
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                  color: AppColors.text,
                ),
              ),
            const SizedBox(height: AppSpacing.xl),
            const SizedBox(
              width: 24,
              height: 24,
              child: CircularProgressIndicator(strokeWidth: 2.2),
            ),
          ],
        ),
      ),
    );
  }
}
