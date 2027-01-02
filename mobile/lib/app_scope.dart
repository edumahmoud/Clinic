import 'package:flutter/widgets.dart';

import 'core/i18n/l10n.dart';
import 'features/appointments/data/appointments_repository.dart';
import 'features/appointments/data/notifications_repository.dart';
import 'features/auth/data/auth_repository.dart';
import 'features/auth/data/session_controller.dart';
import 'features/roles/data/membership_repository.dart';
import 'features/marketplace/data/marketplace_repository.dart';

/// The dependencies every screen may reach for.
///
/// One scope instead of a service locator: a test builds it with fake
/// repositories and the screen cannot tell the difference.
class AppScope extends InheritedWidget {
  const AppScope({
    required this.session,
    required this.locale,
    required this.auth,
    required this.marketplace,
    required this.appointments,
    required this.notifications,
    required this.memberships,
    required super.child,
    super.key,
  });

  final SessionController session;
  final LocaleController locale;
  final AuthRepository auth;
  final MarketplaceRepository marketplace;
  final AppointmentsRepository appointments;
  final NotificationsRepository notifications;
  final MembershipRepository memberships;

  static AppScope of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'No AppScope above this widget.');
    return scope!;
  }

  /// The scope when there is one. A picture widget is drawn in tests and on screens
  /// that have no session, and asking for the token must not be what breaks them.
  static AppScope? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AppScope>();

  @override
  bool updateShouldNotify(AppScope oldWidget) => false;
}
