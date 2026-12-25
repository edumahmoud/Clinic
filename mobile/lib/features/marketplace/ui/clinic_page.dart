import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/widgets/service_thumb.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../booking/ui/slot_picker_page.dart';
import '../data/marketplace_repository.dart';
import '../models/marketplace.dart';

/// One clinic: the services it sells, the doctor who gives them, the price.
class ClinicPage extends StatefulWidget {
  const ClinicPage({
    required this.providerId,
    required this.providerName,
    super.key,
  });

  final String providerId;
  final String providerName;

  @override
  State<ClinicPage> createState() => _ClinicPageState();
}

class _ClinicPageState extends State<ClinicPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final catalogue = await AppScope.of(context).marketplace
          .catalogue(widget.providerId);
      if (!mounted) {
        return;
      }
      setState(() {
        _catalogue = catalogue;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.centreName(widget.providerName))),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : _buildCatalogue(l10n, locale),
      ),
    );
  }

  Widget _buildCatalogue(L10n l10n, String locale) {
    final catalogue = _catalogue?.value;
    if (catalogue == null || catalogue.offerings.isEmpty) {
      return EmptyView(
        title: l10n.t('clinics.noOfferings'),
        body: l10n.t('clinics.emptyBody'),
        icon: Icons.medical_services_outlined,
      );
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.md,
        AppSpacing.lg,
        AppSpacing.xxxl,
      ),
      children: <Widget>[
        if (_catalogue?.isStale ?? false) const CachedBanner(),
        Text(
          l10n.t('clinics.services'),
          style: const TextStyle(
            fontSize: 16,
            fontWeight: FontWeight.w600,
            color: AppColors.text,
          ),
        ),
        const SizedBox(height: AppSpacing.md),
        ...catalogue.offerings.map((offering) {
          final service = catalogue.serviceFor(offering);
          return Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: Container(
              padding: const EdgeInsets.all(AppSpacing.lg),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadius.card),
                border: Border.all(color: AppColors.border),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      ServiceThumb(
                        photoUrl:
                            offering.servicePhotoUrl ?? service?.photoUrl,
                        serviceName:
                            service?.name(locale) ?? l10n.t('clinics.offering'),
                      ),
                      const SizedBox(width: AppSpacing.md),
                      Expanded(
                        child: Text(
                          service?.name(locale) ?? l10n.t('clinics.offering'),
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w600,
                            color: AppColors.text,
                          ),
                        ),
                      ),
                      Text(
                        !offering.priceKnown
                            ? l10n.t('booking.priceLater')
                            : offering.priceMinor == 0
                            ? l10n.t('booking.free')
                            : formatMoney(
                                offering.priceMinor,
                                offering.currency,
                                locale,
                              ),
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                          color: AppColors.primary,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    <String>[
                      if (offering.doctorName != null) offering.doctorName!,
                      if (offering.branchName != null) offering.branchName!,
                      l10n.t('clinics.minutes', <String, Object?>{
                        'count': offering.durationMinutes,
                      }),
                    ].join(' · '),
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.md),
                  SizedBox(
                    width: double.infinity,
                    child: OutlinedButton(
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => SlotPickerPage(
                            offering: offering,
                            providerName: widget.providerName,
                            serviceName:
                                service?.name(locale) ??
                                l10n.t('clinics.offering'),
                          ),
                        ),
                      ),
                      child: Text(l10n.t('home.bookNow')),
                    ),
                  ),
                ],
              ),
            ),
          );
        }),
      ],
    );
  }
}
