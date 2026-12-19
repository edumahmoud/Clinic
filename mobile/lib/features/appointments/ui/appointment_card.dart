import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/initials_avatar.dart';
import '../../marketplace/data/service_category.dart';
import '../data/appointment_view.dart';

/// The one appointment card: who, where, when, and what state it is in.
class AppointmentCard extends StatelessWidget {
  const AppointmentCard({
    required this.view,
    this.onTap,
    this.trailing,
    super.key,
  });

  final AppointmentView view;
  final VoidCallback? onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final appointment = view.appointment;
    final title =
        view.doctorName ?? view.serviceName ?? l10n.t('appointments.details');

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            color: AppColors.background,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Row(
                children: <Widget>[
                  InitialsAvatar(initials: _initials(title), size: 40),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          title,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w600,
                            color: AppColors.text,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          _subtitle(l10n),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  trailing ?? StatusPill(status: appointment.status),
                ],
              ),
              const SizedBox(height: AppSpacing.md),
              Row(
                children: <Widget>[
                  const Icon(
                    Icons.schedule_rounded,
                    size: 16,
                    color: AppColors.muted,
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: Text(
                      formatDayTime(appointment.startsAt, locale),
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w500,
                        color: AppColors.text,
                      ),
                    ),
                  ),
                  Text(
                    formatMoney(
                      appointment.priceMinor,
                      appointment.currency,
                      locale,
                    ),
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: AppColors.text,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  String _subtitle(L10n l10n) {
    final parts = <String>[
      if (view.serviceName != null && view.doctorName != null)
        '${view.serviceName!} · ${l10n.t('cat.${categoryOfName(view.serviceName!)}')}',
      if (view.providerName != null) view.providerName!,
      if (view.branchName != null) view.branchName!,
    ];
    if (parts.isEmpty) {
      return l10n.t('appointments.details');
    }
    return parts.join(' · ');
  }

  String _initials(String value) {
    final parts = value
        .replaceAll('Dr. ', '')
        .replaceAll('د. ', '')
        .trim()
        .split(RegExp(r'\s+'))
        .where((part) => part.isNotEmpty)
        .toList(growable: false);
    if (parts.isEmpty) {
      return '?';
    }
    return parts
        .take(2)
        .map((part) => part.substring(0, 1))
        .join()
        .toUpperCase();
  }
}

/// The status chip: green while the visit is ahead, grey once it is history,
/// red when it is off.
class StatusPill extends StatelessWidget {
  const StatusPill({required this.status, super.key});

  final String status;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final (Color background, Color foreground) = _colors();
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.xs + 1,
      ),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Text(
        l10n.status(status),
        style: TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w600,
          color: foreground,
        ),
      ),
    );
  }

  (Color, Color) _colors() {
    if (status.startsWith('cancelled') || status == 'no_show') {
      return (AppColors.dangerSoft, AppColors.danger);
    }
    if (status == 'completed') {
      return (AppColors.surfaceAlt, AppColors.muted);
    }
    if (status == 'awaiting_payment' || status == 'pending_approval') {
      return (const Color(0xFFFFF7E6), const Color(0xFF8A5A00));
    }
    return (AppColors.primarySoft, AppColors.primary);
  }
}
