import 'package:flutter/material.dart';

import '../../../core/clock.dart';
import '../../../core/countdown.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../data/appointment_view.dart';
import '../data/visit_state.dart';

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
    // How long until the visit, when there is a visit still to come: a
    // booking that was called off or has already happened says nothing.
    final countdown = appointment.isLive
        ? countdownLabel(appointment.startsAt, appNow(), l10n)
        : null;
    // A visit that was moved, whichever direction and whoever moved it: the card says so
    // once, and shows the time it came from. «مؤجل» was wrong for a visit moved earlier,
    // and two words for the two directions would make the patient read a distinction the
    // centre does not make either.
    final movedFrom = appointment.isLive ? appointment.previousStartsAt : null;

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
                        if (_subtitle(l10n).isNotEmpty) ...<Widget>[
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
                      ],
                    ),
                  ),
                  trailing ??
                      StatusPill(
                        status: movedFrom == null
                            ? visitStateCode(appointment)
                            : 'moved',
                      ),
                ],
              ),
              const SizedBox(height: AppSpacing.md),
              if (movedFrom != null)
                _MovedTimes(
                  startsAt: appointment.startsAt,
                  previousStartsAt: movedFrom,
                  locale: locale,
                  reference: appointment.bookingReference,
                  referenceLabel: l10n.t('booking.reference'),
                  price: appointment.nothingDue
                      ? null
                      : formatMoney(
                          appointment.priceMinor,
                          appointment.currency,
                          locale,
                        ),
                )
              else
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
                  if (countdown != null) ...<Widget>[
                    const SizedBox(width: AppSpacing.sm),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 3,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.primary.withValues(alpha: 0.10),
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        countdown,
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: AppColors.primary,
                        ),
                      ),
                    ),
                  ],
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
              // The reference on every card, not only a moved one: it is what the
              // patient reads out on the phone, and the booking is the card they are
              // looking at when they call.
              if ((appointment.bookingReference ?? '').trim().isNotEmpty) ...<Widget>[
                const SizedBox(height: AppSpacing.sm),
                Text(
                  '${l10n.t('booking.reference')}: ${appointment.bookingReference!.trim()}',
                  style: const TextStyle(fontSize: 12, color: AppColors.muted),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  String _subtitle(L10n l10n) {
    // The doctor apologised: the card says so before anything else, because
    // the visit is no longer happening and that is the first thing to know.
    if (view.appointment.isDoctorApology) {
      return l10n.t('appointments.apologyTitle');
    }
    // The doctor's own specialty, and nothing when the API has not sent one:
    // the centre's name is the page's, not a line under a person's name.
    return (view.doctorSpecialty ?? '').trim();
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
    // The three live states read in order, so the best of them does not look like the
    // worst: a booking nobody has called about is quiet, a confirmed one is the mint
    // pair the theme uses for good news, and a visit that moved is a notice - it needs
    // reading, it is not a problem.
    if (status == 'booked') {
      return (AppColors.surfaceAlt, AppColors.muted);
    }
    if (status == 'confirmed') {
      return (AppColors.primarySoft, AppColors.tealDark);
    }
    if (status == 'moved') {
      return (AppColors.cautionSoft, AppColors.caution);
    }
    if (status == 'completed' ||
        status == 'checked_in' ||
        status == 'in_progress') {
      return (AppColors.surfaceAlt, AppColors.muted);
    }
    // A call that reached nobody is a state to notice, not a warning: the visit
    // is still the patient's.
    if (status == 'not_confirmed' ||
        status == 'awaiting_payment' ||
        status == 'pending_approval') {
      return (const Color(0xFFFFF7E6), const Color(0xFF8A5A00));
    }
    return (AppColors.primarySoft, AppColors.primary);
  }
}

/// The times on a card whose visit was moved.
///
/// The new day and time are the thing to read: they carry the weight of the card. The
/// time the visit came from sits under them, struck through and quiet, because it is
/// what the patient has to stop believing. The reference follows, since it is what the
/// desk asks for at the door.
class _MovedTimes extends StatelessWidget {
  const _MovedTimes({
    required this.startsAt,
    required this.previousStartsAt,
    required this.locale,
    required this.reference,
    required this.referenceLabel,
    required this.price,
  });

  final DateTime startsAt;
  final DateTime previousStartsAt;
  final String locale;
  final String? reference;
  final String referenceLabel;

  /// What the visit costs, when anything is owed: a card that moved is still a booking
  /// with a price on it, and losing the amount because the time changed would be a
  /// worse card than the one it replaced.
  final String? price;

  @override
  Widget build(BuildContext context) {
    final String? bookingReference = (reference ?? '').trim().isEmpty
        ? null
        : reference!.trim();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Row(
          children: <Widget>[
            const Icon(
              Icons.schedule_rounded,
              size: 18,
              color: AppColors.text,
            ),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(
                formatDayTime(startsAt, locale),
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w600,
                  color: AppColors.text,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 2),
        Padding(
          padding: const EdgeInsetsDirectional.only(start: 26),
          child: Text(
            formatDayTime(previousStartsAt, locale),
            style: const TextStyle(
              fontSize: 12,
              color: AppColors.muted,
              decoration: TextDecoration.lineThrough,
            ),
          ),
        ),
        if (bookingReference != null || price != null) ...<Widget>[
          const SizedBox(height: AppSpacing.sm),
          Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  bookingReference == null
                      ? ''
                      : '$referenceLabel: $bookingReference',
                  style: const TextStyle(
                    fontSize: 12,
                    color: AppColors.muted,
                  ),
                ),
              ),
              if (price != null)
                Text(
                  price!,
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: AppColors.text,
                  ),
                ),
            ],
          ),
        ],
      ],
    );
  }
}
