import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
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
                  // The doctor's own photo, from the booking's payload; the
                  // initials are what shows until it arrives or when there is
                  // no photo at all.
                  DoctorAvatar(
                    name: title,
                    id: view.doctorId ?? appointment.doctorProfileId,
                    gender: view.doctorGender,
                    photoUrl: view.doctorPhotoUrl,
                    size: 40,
                  ),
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
                  // A booking the centre voided has no amount on it at all:
                  // a price the patient does not owe is worse than no price.
                  if (!appointment.nothingDue)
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
    // The clinic, and nothing else: the work is the same work on every card
    // here, and the date and time have their own line.
    final parts = <String>[
      if (view.providerName != null) view.providerName!,
      if (view.providerName == null && view.branchName != null)
        view.branchName!,
    ];
    // The doctor apologised: the card says so before anything else, because
    // the visit is no longer happening and that is the first thing to know.
    if (view.appointment.isDoctorApology) {
      return l10n.t('appointments.apologyTitle');
    }
    if (parts.isEmpty) {
      return l10n.t('appointments.details');
    }
    return parts.join(' · ');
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
