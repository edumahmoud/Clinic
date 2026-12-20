import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../marketplace/models/marketplace.dart';

/// The receipt screen from the design: a tick, what was booked, and two ways on.
class BookingConfirmedPage extends StatelessWidget {
  const BookingConfirmedPage({
    required this.outcome,
    required this.offering,
    required this.slot,
    required this.providerName,
    required this.serviceName,
    super.key,
  });

  final BookingOutcome outcome;
  final Offering offering;
  final Slot slot;
  final String providerName;
  final String serviceName;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: Column(
            children: <Widget>[
              const SizedBox(height: AppSpacing.xxxl),
              // The visit is booked, not paid for: the mark is the app's teal,
              // the same family as the confirmed phone, never the coral that
              // belongs to what you press.
              Container(
                width: 72,
                height: 72,
                decoration: const BoxDecoration(
                  color: AppColors.primarySoft,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.check_rounded,
                  color: AppColors.tealDark,
                  size: 36,
                ),
              ),
              const SizedBox(height: AppSpacing.xl),
              Text(
                l10n.t('booking.confirmedTitle'),
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: AppSpacing.xs),
              Text(
                l10n.t('booking.confirmedBody'),
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 13,
                  color: AppColors.muted,
                  height: 1.5,
                ),
              ),
              const SizedBox(height: AppSpacing.xl),
              Container(
                padding: const EdgeInsets.all(AppSpacing.lg),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadius.card),
                  border: Border.all(color: AppColors.border),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      offering.doctorName ?? providerName,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '$serviceName · $providerName',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Row(
                      children: <Widget>[
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              Text(
                                formatDayTime(slot.startsAt, locale),
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                l10n.t('clinics.minutes', <String, Object?>{
                                  'count': offering.durationMinutes,
                                }),
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: AppColors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: <Widget>[
                            Text(
                              formatMoney(
                                offering.priceMinor,
                                offering.currency,
                                locale,
                              ),
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: AppColors.primary,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              l10n.t('booking.payAtClinicCash'),
                              style: const TextStyle(
                                fontSize: 11,
                                color: AppColors.muted,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                    if (outcome.reference != null) ...<Widget>[
                      const SizedBox(height: AppSpacing.md),
                      Text(
                        '${l10n.t('booking.reference')}: ${outcome.reference}',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppColors.muted,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Spacer(),
              FilledButton(
                onPressed: outcome.appointmentId == null
                    ? null
                    : () => Navigator.of(context).pushReplacement(
                        MaterialPageRoute<void>(
                          builder: (_) => BookingDetailsPage(
                            appointmentId: outcome.appointmentId!,
                          ),
                        ),
                      ),
                child: Text(l10n.t('booking.viewBooking')),
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                onPressed: () =>
                    Navigator.of(context).popUntil((route) => route.isFirst),
                child: Text(l10n.t('booking.backHome')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
