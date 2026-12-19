import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../models/doctor_appointment.dart';

/// One visit, and the only two things a doctor may do to it from a phone.
class DoctorAppointmentPage extends StatefulWidget {
  const DoctorAppointmentPage({required this.appointment, super.key});

  final DoctorAppointment appointment;

  @override
  State<DoctorAppointmentPage> createState() => _DoctorAppointmentPageState();
}

class _DoctorAppointmentPageState extends State<DoctorAppointmentPage> {
  bool _busy = false;
  String? _error;

  Future<void> _act(DoctorAction action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    final l10n = L10n.of(context);
    try {
      await AppScope.of(context).doctor.confirm(widget.appointment.id, action);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            action == DoctorAction.checkIn
                ? l10n.t('doctor.confirmed')
                : l10n.t('doctor.noShowDone'),
          ),
        ),
      );
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _busy = false;
        if (error.isNotFound) {
          _error = l10n.t('doctor.unavailableBody');
        } else if (error.isConflict) {
          _error = error.reason == 'no_show_too_early'
              ? l10n.t('doctor.tooEarly')
              : l10n.t('doctor.conflict');
        } else if (error.statusCode == 403) {
          _error = l10n.t('doctor.notYours');
        } else {
          _error = error.message;
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final appointment = widget.appointment;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('appointments.details'))),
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
                children: <Widget>[
                  _Row(
                    label: l10n.t('doctor.patient'),
                    value: appointment.patientName ?? '—',
                  ),
                  _Row(
                    label: l10n.t('appointments.details'),
                    value: formatDayTime(appointment.startsAt, locale),
                  ),
                  if (appointment.serviceName != null)
                    _Row(
                      label: l10n.t('clinics.offering'),
                      value: appointment.serviceName!,
                    ),
                  if (appointment.branchName != null)
                    _Row(
                      label: l10n.t('clinics.branch'),
                      value: appointment.branchName!,
                    ),
                  if (appointment.bookingReference != null)
                    _Row(
                      label: l10n.t('booking.reference'),
                      value: appointment.bookingReference!,
                    ),
                  _Row(
                    label: l10n.t('appointments.status'),
                    value: l10n.status(appointment.status),
                  ),
                ],
              ),
            ),
            if (_error != null) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              Text(
                _error!,
                style: const TextStyle(fontSize: 13, color: AppColors.danger),
              ),
            ],
            const SizedBox(height: AppSpacing.xl),
            Text(
              l10n.t('doctor.actions'),
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppColors.muted,
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            FilledButton(
              onPressed: _busy || !appointment.canConfirm ? null : () => _act(DoctorAction.checkIn),
              child: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : Text(l10n.t('doctor.confirm')),
            ),
            const SizedBox(height: AppSpacing.sm),
            OutlinedButton(
              onPressed: _busy || !appointment.canMarkNoShow
                  ? null
                  : () => _act(DoctorAction.noShow),
              style: OutlinedButton.styleFrom(foregroundColor: AppColors.danger),
              child: Text(l10n.t('doctor.noShow')),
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
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500),
            ),
          ),
        ],
      ),
    );
  }
}
