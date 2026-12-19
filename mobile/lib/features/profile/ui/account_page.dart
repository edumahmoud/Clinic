import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/initials_avatar.dart';
import '../../auth/models/user.dart';
import '../../appointments/ui/medical_record_tab.dart';
import 'notifications_page.dart';
import 'profile_edit_page.dart';

/// The patient's own details, the language switch, and the way out.
class AccountPage extends StatelessWidget {
  const AccountPage({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final scope = AppScope.of(context);
    final user = scope.session.user;
    final patient = scope.session.profile?.patient;

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            Text(
              l10n.t('account.title'),
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            const SizedBox(height: AppSpacing.xl),
            Row(
              children: <Widget>[
                InitialsAvatar(
                  initials: user == null ? '?' : initialsOf(user.name),
                  size: 56,
                ),
                const SizedBox(width: AppSpacing.lg),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        user?.name ?? '',
                        style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        user?.email ?? '',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppColors.muted,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xl),
            _InfoRow(
              icon: Icons.mail_outline_rounded,
              label: l10n.t('account.email'),
              value: patient?.email ?? user?.email ?? '—',
            ),
            _InfoRow(
              icon: Icons.phone_outlined,
              label: l10n.t('account.phone'),
              value: patient?.phone ?? user?.phone ?? '—',
            ),
            if (patient?.dateOfBirth != null)
              _InfoRow(
                icon: Icons.cake_outlined,
                label: l10n.t('profile.dateOfBirth'),
                last: true,
                value:
                    '${patient!.dateOfBirth!.year}-${patient.dateOfBirth!.month.toString().padLeft(2, '0')}-${patient.dateOfBirth!.day.toString().padLeft(2, '0')}',
              )
            else
              const SizedBox.shrink(),
            const SizedBox(height: AppSpacing.sm),
            _ActionRow(
              icon: Icons.edit_outlined,
              label: l10n.t('profile.editTitle'),
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const ProfileEditPage(),
                ),
              ),
            ),
            const SizedBox(height: AppSpacing.sm),
            if (AppConfig.isSingleProvider) ...<Widget>[
              _ActionRow(
                icon: Icons.description_outlined,
                label: l10n.t('account.medicalRecord'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => Scaffold(
                      appBar: AppBar(
                        title: Text(l10n.t('account.medicalRecord')),
                      ),
                      body: const MedicalRecordTab(),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: AppSpacing.sm),
            ],
            const SizedBox(height: AppSpacing.md),
            const SizedBox(height: AppSpacing.xl),
            Text(
              l10n.t('account.language'),
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppColors.muted,
              ),
            ),
            const SizedBox(height: AppSpacing.sm),
            Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: AppColors.surfaceAlt,
                borderRadius: BorderRadius.circular(AppRadius.field),
                border: Border.all(color: AppColors.border),
              ),
              child: Column(
                children: <Widget>[
                  _languageTile(context, 'ar', l10n.t('account.arabicFusha')),
                  _languageTile(context, 'ar-EG', l10n.t('account.arabicAmeya')),
                  _languageTile(context, 'en', l10n.t('account.english')),
                ],
              ),
            ),
            const SizedBox(height: AppSpacing.xl),
            _ActionRow(
              icon: Icons.notifications_none_rounded,
              label: l10n.t('notifications.title'),
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const NotificationsPage(),
                ),
              ),
            ),
            const SizedBox(height: AppSpacing.xxl),
            OutlinedButton(
              onPressed: () => _confirmSignOut(context, l10n),
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.danger,
                side: const BorderSide(color: AppColors.border),
              ),
              child: Text(l10n.t('auth.signOut')),
            ),
          ],
        ),
      ),
    );
  }

  Widget _languageTile(BuildContext context, String tag, String label) {
    final controller = AppScope.of(context).locale;
    final active = controller.tag == tag;
    return InkWell(
      onTap: () => controller.setTag(tag),
      borderRadius: BorderRadius.circular(AppRadius.field - 2),
      child: Container(
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.md,
          vertical: AppSpacing.md,
        ),
        decoration: BoxDecoration(
          color: active ? AppColors.background : Colors.transparent,
          borderRadius: BorderRadius.circular(AppRadius.field - 2),
          border: Border.all(
            color: active ? AppColors.border : Colors.transparent,
          ),
        ),
        child: Row(
          children: <Widget>[
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: active ? AppColors.text : AppColors.muted,
                ),
              ),
            ),
            if (active)
              const Icon(
                Icons.check_circle_rounded,
                size: 18,
                color: AppColors.primary,
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _confirmSignOut(BuildContext context, L10n l10n) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (BuildContext dialogContext) => AlertDialog(
        title: Text(l10n.t('auth.signOutConfirm')),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(l10n.t('common.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            style: TextButton.styleFrom(foregroundColor: AppColors.danger),
            child: Text(l10n.t('auth.signOut')),
          ),
        ],
      ),
    );
    if (confirmed == true && context.mounted) {
      await AppScope.of(context).session.signOut();
    }
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
    this.last = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final bool last;

  /// The three columns are fixed, so the phone row and the email row line up
  /// with each other instead of each finding its own width.
  static const double _iconColumn = 26;
  static const double _labelColumn = 96;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 48,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        border: last
            ? null
            : const Border(
                bottom: BorderSide(color: AppColors.surfaceAlt, width: 1),
              ),
      ),
      child: Row(
        children: <Widget>[
          SizedBox(
            width: _iconColumn,
            child: Icon(icon, size: 18, color: AppColors.muted),
          ),
          const SizedBox(width: AppSpacing.sm),
          SizedBox(
            width: _labelColumn,
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              // A number and an address are Latin runs: left to right even on
              // an Arabic row, or the plus sign jumps to the end.
              child: Directionality(
                textDirection: TextDirection.ltr,
                child: Text(
                  value,
                  textAlign: TextAlign.end,
                  // A long address wraps rather than ending in an ellipsis.
                  maxLines: 2,
                  softWrap: true,
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ActionRow extends StatelessWidget {
  const _ActionRow({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
            children: <Widget>[
              Icon(icon, size: 18, color: AppColors.text),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Text(
                  label,
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              const Icon(Icons.chevron_right_rounded, color: AppColors.subtle),
            ],
          ),
        ),
      ),
    );
  }
}
