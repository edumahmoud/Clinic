import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../shell/ui/app_shell.dart';
import '../data/membership_repository.dart';
import 'web_only_screen.dart';

/// The one place the app decides which product a signed-in account sees.
///
/// A patient gets the app. Anyone who works in a clinic or on the platform is
/// sent to the web, and the phone loads nothing for them.
class RoleGate extends StatelessWidget {
  const RoleGate({super.key});

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return ListenableBuilder(
      listenable: session,
      builder: (BuildContext context, Widget? _) {
        switch (session.role) {
          case AppRole.patient:
            return const AppShell();
          case AppRole.webOnly:
            return WebOnlyScreen(roleLabel: session.roleLabel);
        }
      },
    );
  }
}
