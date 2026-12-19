import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../marketplace/models/marketplace.dart';
import 'slot_picker_page.dart';

/// The doctors who give one service, with what it costs and how long it takes.
///
/// This is the step between choosing a service and choosing a time: the patient
/// picks who they want to see, and the next screen is that doctor's days.
class ServiceDoctorsPage extends StatelessWidget {
  const ServiceDoctorsPage({
    required this.serviceName,
    required this.providerName,
    required this.offerings,
    super.key,
  });

  final String serviceName;
  final String providerName;
  final List<Offering> offerings;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final sorted = <Offering>[...offerings]
      ..sort((Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor));

    return Scaffold(
      appBar: AppBar(title: Text(serviceName)),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            Text(
              l10n.t('booking.chooseDoctor'),
              style: const TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w600,
                color: AppColors.text,
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            for (final Offering offering in sorted)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.md),
                child: _DoctorRow(
                  offering: offering,
                  providerName: providerName,
                  serviceName: serviceName,
                  locale: locale,
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => SlotPickerPage(
                        offering: offering,
                        providerName: providerName,
                        serviceName: serviceName,
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _DoctorRow extends StatelessWidget {
  const _DoctorRow({
    required this.offering,
    required this.providerName,
    required this.serviceName,
    required this.locale,
    required this.onTap,
  });

  final Offering offering;
  final String providerName;
  final String serviceName;
  final String locale;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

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
              DoctorAvatar(
                name: offering.doctorName ?? '',
                id: offering.doctorProfileId,
                gender: offering.doctorGender,
                photoUrl: offering.doctorPhotoUrl,
                size: 46,
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      offering.doctorName ?? l10n.t('clinics.offering'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w600,
                        color: AppColors.text,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      <String>[
                        if ((offering.branchName ?? '').isNotEmpty)
                          offering.branchName!,
                        l10n.t('clinics.minutes', <String, Object?>{
                          'count': offering.durationMinutes,
                        }),
                      ].join(' · '),
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Text(
                offering.priceMinor == 0
                    ? l10n.t('booking.free')
                    : formatMoney(
                        offering.priceMinor,
                        offering.currency,
                        locale,
                      ),
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: AppColors.primary,
                ),
              ),
              const Icon(Icons.chevron_right, color: AppColors.subtle),
            ],
          ),
        ),
      ),
    );
  }
}
