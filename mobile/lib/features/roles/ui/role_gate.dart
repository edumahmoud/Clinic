import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../doctor/ui/doctor_agenda_page.dart';
import '../../shell/ui/app_shell.dart';
import '../data/membership_repository.dart';
import 'role_chooser_page.dart';
import 'web_only_screen.dart';

/// The one place the app decides which product a signed-in account sees.
///
/// Patient → the app. Doctor → the agenda, and nothing else. Desk work → the web.
class RoleGate extends StatelessWidget {
  const RoleGate({super.key});

  @override
  Widget build(BuildContext context) {
    final session = AppScope.of(context).session;

    return ListenableBuilder(
      listenable: session,
      builder: (BuildContext context, Widget? _) {
        switch (session.activeRole) {
          case null:
            return const RoleChooserPage();
          case AppRole.patient:
            return const AppShell();
          case AppRole.doctor:
          case AppRole.doctorAndPatient:
            return const DoctorAgendaPage();
          case AppRole.webOnly:
            return const WebOnlyScreen();
        }
      },
    );
  }
}
