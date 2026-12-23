import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/data/appointments_repository.dart';
import '../../marketplace/models/marketplace.dart';
import '../../auth/ui/phone_verify.dart';
import 'booking_confirmed_page.dart';

/// The last screen before the booking exists: everything the patient is about to
/// commit to, on one page.
class ConfirmBookingPage extends StatefulWidget {
  const ConfirmBookingPage({
    required this.offering,
    required this.slot,
    required this.providerName,
    required this.serviceName,
    super.key,
  });

  final Offering offering;
  final Slot slot;
  final String providerName;
  final String serviceName;

  @override
  State<ConfirmBookingPage> createState() => _ConfirmBookingPageState();
}

class _ConfirmBookingPageState extends State<ConfirmBookingPage> {
  final IdempotencyKeys _keys = IdempotencyKeys();
  String? _key;
  bool _busy = false;
  String? _error;

  /// The API refused because the phone is not confirmed. The button stops
  /// working and the screen says why, with the one button that fixes it: a
  /// banner saying "not open to your account" over a button that still worked
  /// was a contradiction the patient had no way out of.
  bool _phoneBlocked = false;

  Future<void> _confirm() async {
    final scope = AppScope.of(context);
    final user = scope.session.user;
    if (user == null) {
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
      _key ??= _keys.next();
    });

    try {
      final patient = await scope.session.ensurePatient(displayName: user.name);
      final outcome = await scope.appointments.book(
        slotId: widget.slot.id,
        patientId: patient.id,
        idempotencyKey: _key!,
      );
      if (!mounted) {
        return;
      }
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => BookingConfirmedPage(
            outcome: outcome,
            offering: widget.offering,
            slot: widget.slot,
            providerName: widget.providerName,
            serviceName: widget.serviceName,
          ),
        ),
      );
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      final bool blocked = isPhoneUnverified(error);
      setState(() {
        _busy = false;
        _phoneBlocked = blocked;
        // The reason the API gave, not a blanket "no times": a 409 that says
        // the patient already has a visit that day is not a sold-out day, and
        // telling them it is leaves them picking another slot on the same day
        // and being refused again. An unknown conflict still reads as one.
        _error = blocked ? null : describeFailure(context, error);
        // A refused booking needs a fresh key only if the slot itself changed;
        // the same key is safe to reuse for a network retry.
        _key = error.isNetwork ? _key : null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final patientName = AppScope.of(context).session.user?.name ?? '';

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('booking.confirmTitle'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: <Widget>[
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
                    l10n.t('booking.summary'),
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.md),
                  _Row(
                    label: l10n.t('clinics.offering'),
                    value: widget.serviceName,
                  ),
                  // The department the centre put this offering in, as the API
                  // names it. The app keeps no list of its own.
                  if ((widget.offering.category ?? '').isNotEmpty)
                    _Row(
                      label: l10n.t('booking.category'),
                      value: widget.offering.category!,
                    ),
                  _Row(
                    label: l10n.t('clinics.doctors'),
                    value: widget.offering.doctorName ?? widget.providerName,
                  ),
                  if (widget.offering.branchName != null)
                    _Row(
                      label: l10n.t('clinics.branch'),
                      value: widget.offering.branchName!,
                    ),
                  _Row(
                    label: l10n.t('appointments.details'),
                    value: formatDayTime(widget.slot.startsAt, locale),
                  ),
                  _Row(
                    label: l10n.t('appointments.duration'),
                    value: l10n.t('clinics.minutes', <String, Object?>{
                      'count': widget.offering.durationMinutes,
                    }),
                  ),
                  _Row(
                    label: l10n.t('appointments.price'),
                    value: !widget.offering.priceKnown
                        ? l10n.t('booking.priceLater')
                        : widget.offering.priceMinor == 0
                        ? l10n.t('booking.free')
                        : formatMoney(
                            widget.offering.priceMinor,
                            widget.offering.currency,
                            locale,
                          ),
                  ),
                  _Row(label: l10n.t('booking.patient'), value: patientName),
                  // Cash at the centre, and nothing else: the patient pays
                  // when they arrive, so the screen says so before they
                  // confirm instead of leaving it to the receipt.
                  _Row(
                    label: l10n.t('booking.payment'),
                    value: l10n.t('booking.payAtClinicCash'),
                  ),
                ],
              ),
            ),
            if (_error != null) ...<Widget>[
              const SizedBox(height: AppSpacing.lg),
              Container(
                padding: const EdgeInsets.all(AppSpacing.md),
                decoration: BoxDecoration(
                  color: AppColors.dangerSoft,
                  borderRadius: BorderRadius.circular(AppRadius.field),
                ),
                child: Text(
                  _error!,
                  style: const TextStyle(fontSize: 13, color: AppColors.danger),
                ),
              ),
            ],
            if (_phoneBlocked) ...<Widget>[
              const SizedBox(height: AppSpacing.lg),
              PhoneVerifyBanner(
                onVerify: () async {
                  final bool done = await openPhoneVerification(context);
                  if (done && mounted) {
                    setState(() => _phoneBlocked = false);
                  }
                },
              ),
            ],
            const SizedBox(height: AppSpacing.xl),
            FilledButton(
              onPressed: _busy || _phoneBlocked ? null : _confirm,
              child: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : Text(l10n.t('booking.confirmCtaWhen', <String, Object?>{
                      'when': formatDayTime(widget.slot.startsAt, locale),
                    })),
            ),
          ],
        ),
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SizedBox(
            width: 110,
            child: Text(
              label,
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w500,
                color: AppColors.text,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
