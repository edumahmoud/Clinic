import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/widgets/state_views.dart';
import '../models/appointment.dart';

/// The times offered in place of a visit the doctor could not keep.
///
/// Two lists, as the API sends them: the same doctor first, because that is the
/// visit the patient had, and then another doctor for the same service. Picking
/// one books it on the spot.
enum AlternativesFocus { sameDoctor, otherDoctor }

class AlternativesPage extends StatefulWidget {
  const AlternativesPage({
    required this.appointmentId,
    this.focus = AlternativesFocus.sameDoctor,
    super.key,
  });

  final String appointmentId;

  /// Which list the patient asked for: it is drawn first, and the other one
  /// follows, so either button leads to the right times.
  final AlternativesFocus focus;

  @override
  State<AlternativesPage> createState() => _AlternativesPageState();
}

class _AlternativesPageState extends State<AlternativesPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  bool _booking = false;
  AppointmentAlternatives? _alternatives;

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
      final alternatives = await AppScope.of(context).appointments
          .alternatives(widget.appointmentId);
      if (!mounted) {
        return;
      }
      setState(() {
        _alternatives = alternatives;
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

  Future<void> _book(AlternativeSlot slot) async {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final doctor = slot.doctorName ?? l10n.t('record.doctor');
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (BuildContext dialogContext) => AlertDialog(
        title: Text(
          l10n.t('alternatives.confirm', <String, Object?>{
            'doctor': doctor,
            'time': formatDayTime(slot.startsAt, locale),
          }),
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(l10n.t('appointments.keep')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(l10n.t('alternatives.book')),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) {
      return;
    }
    setState(() => _booking = true);
    final scope = AppScope.of(context);
    try {
      final patient = await scope.session.ensurePatient(
        displayName: scope.session.user?.name ?? '',
      );
      await scope.appointments.book(
        slotId: slot.slotId,
        patientId: patient.id,
        idempotencyKey: 'alt-${slot.slotId}-${DateTime.now().millisecondsSinceEpoch}',
      );
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(l10n.t('alternatives.booked'))),
      );
      Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _booking = false);
      // The time was taken between the list and the tap: the screen asks the
      // API for the nearest ones again and says what happened.
      final bool taken =
          error is ApiException && error.isConflict ||
          (error is ApiException && error.reason == 'slot_already_reserved');
      if (taken) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(l10n.t('alternatives.taken'))),
        );
        await _load();
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error is ApiException
                ? describeFailure(context, error)
                : l10n.t('common.genericError'),
          ),
        ),
      );
    }
  }

  /// The two lists, the one the patient asked for first.
  List<Widget> _sections(L10n l10n) {
    final alternatives = _alternatives!;
    List<Widget> block(String title, List<AlternativeSlot> slots) => <Widget>[
      if (slots.isNotEmpty) ...<Widget>[
        _SectionTitle(title),
        for (final AlternativeSlot slot in slots)
          _SlotTile(slot: slot, busy: _booking, onTap: () => _book(slot)),
        const SizedBox(height: AppSpacing.lg),
      ],
    ];

    final same = block(
      l10n.t('appointments.nearestSameDoctor'),
      alternatives.sameDoctor,
    );
    final other = block(
      l10n.t('appointments.nearestOtherDoctor'),
      alternatives.otherDoctor,
    );
    return widget.focus == AlternativesFocus.sameDoctor
        ? <Widget>[...same, ...other]
        : <Widget>[...other, ...same];
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('alternatives.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 3)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : (_alternatives?.isEmpty ?? true)
            ? EmptyView(
                title: l10n.t('alternatives.empty'),
                body: l10n.t('alternatives.emptyBody'),
                icon: Icons.event_busy_outlined,
              )
            : ListView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: _sections(l10n),
              ),
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Text(
        text,
        style: const TextStyle(
          fontSize: 13,
          fontWeight: FontWeight.w600,
          color: AppColors.muted,
        ),
      ),
    );
  }
}

class _SlotTile extends StatelessWidget {
  const _SlotTile({
    required this.slot,
    required this.busy,
    required this.onTap,
  });

  final AlternativeSlot slot;
  final bool busy;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          onTap: busy ? null : onTap,
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: Container(
            padding: const EdgeInsets.all(AppSpacing.md),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadius.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Row(
              children: <Widget>[
                DoctorAvatar(
                  name: slot.doctorName ?? '',
                  id: slot.doctorProfileId,
                  photoUrl: slot.doctorPhotoUrl,
                  size: 40,
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        slot.doctorName ?? l10n.t('record.doctor'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        formatDayTime(slot.startsAt, locale),
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppColors.muted,
                        ),
                      ),
                      if ((slot.branchName ?? '').isNotEmpty)
                        Text(
                          slot.branchName!,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: AppColors.subtle,
                          ),
                        ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                Text(
                  formatMoney(slot.priceMinor, slot.currency, locale),
                  style: const TextStyle(fontSize: 12.5),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
