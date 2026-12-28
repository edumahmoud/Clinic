import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/ui/brand_mark.dart';

/// Where a staff account lands on a phone.
///
/// It is a wall, not a dashboard: the app loads no clinic data for this account,
/// and says what it is and where the work lives.
/// The role code from the API, in words a person recognises.
String _roleText(L10n l10n, String code) {
  switch (code) {
    case 'doctor':
      return l10n.t('role.doctor');
    case 'provider_supervisor':
      return l10n.t('role.supervisor');
    case 'platform_admin':
      return l10n.t('role.platformAdmin');
    case 'finance':
      return l10n.t('role.finance');
    case 'operations':
    case 'staff':
      return l10n.t('role.desk');
    default:
      return code;
  }
}

class WebOnlyScreen extends StatelessWidget {
  const WebOnlyScreen({this.roleLabel, super.key});

  final String? roleLabel;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final session = AppScope.of(context).session;
    final address = AppConfig.webAppUrl;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.xxl),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  Center(
                    child: BrandMark(
                      size: BrandMark.pageSize(MediaQuery.sizeOf(context)),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xl),
                  Text(
                    l10n.t('webOnly.title'),
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    l10n.t('webOnly.body'),
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      fontSize: 13,
                      color: AppColors.muted,
                      height: 1.6,
                    ),
                  ),
                  if (roleLabel != null) ...<Widget>[
                    const SizedBox(height: AppSpacing.lg),
                    Container(
                      padding: const EdgeInsets.all(AppSpacing.md),
                      decoration: BoxDecoration(
                        color: AppColors.surfaceAlt,
                        borderRadius: BorderRadius.circular(AppRadius.field),
                        border: Border.all(color: AppColors.border),
                      ),
                      child: Row(
                        children: <Widget>[
                          Text(
                            l10n.t('webOnly.role'),
                            style: const TextStyle(
                              fontSize: 12,
                              color: AppColors.muted,
                            ),
                          ),
                          const Spacer(),
                          Text(
                            _roleText(l10n, roleLabel!),
                            style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: AppSpacing.xl),
                  if (address.isEmpty)
                    Text(
                      l10n.t('webOnly.noLink'),
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    )
                  else ...<Widget>[
                    FilledButton(
                      onPressed: () async {
                        await Clipboard.setData(ClipboardData(text: address));
                        if (!context.mounted) {
                          return;
                        }
                        ScaffoldMessenger.of(context).showSnackBar(
                          SnackBar(content: Text(l10n.t('webOnly.copied'))),
                        );
                      },
                      child: Text(l10n.t('webOnly.open')),
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    SelectableText(
                      address,
                      textAlign: TextAlign.center,
                      textDirection: TextDirection.ltr,
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                  const SizedBox(height: AppSpacing.xxl),
                  TextButton(
                    onPressed: session.signOut,
                    style: TextButton.styleFrom(
                      foregroundColor: AppColors.danger,
                    ),
                    child: Text(l10n.t('auth.signOut')),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
