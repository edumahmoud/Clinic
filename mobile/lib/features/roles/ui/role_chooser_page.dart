import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../data/membership_repository.dart';

/// A doctor who is also a patient picks which side of the app to open. Nothing is
/// hidden: both doors stay one tap away from the account screen.
class RoleChooserPage extends StatelessWidget {
  const RoleChooserPage({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final session = AppScope.of(context).session;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.xxl),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Text(
                  l10n.t('role.chooseTitle'),
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  l10n.t('role.chooseBody'),
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 13, color: AppColors.muted),
                ),
                const SizedBox(height: AppSpacing.xxl),
                FilledButton(
                  onPressed: () => session.chooseRole(AppRole.doctor),
                  child: Text(l10n.t('role.myAgenda')),
                ),
                const SizedBox(height: AppSpacing.md),
                OutlinedButton(
                  onPressed: () => session.chooseRole(AppRole.patient),
                  child: Text(l10n.t('role.myBookings')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
