import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../models/appointment.dart';

/// «المتابعة»: the day the doctor asked the patient to come back.
///
/// The doctor decides the day and says why; the call centre turns it into a
/// booking. The patient reads it here - the day, the doctor and the doctor's own
/// words - and nothing is edited from this side.
///
/// This screen used to draw the treatment plan, which the patient could not act
/// on and the clinic could not see them read. The follow-up is the thing the
/// doctor actually asks for at the end of a visit, so this is what the screen
/// carries now.
class MyPlanPage extends StatefulWidget {
  const MyPlanPage({super.key});

  @override
  State<MyPlanPage> createState() => _MyPlanPageState();
}

class _MyPlanPageState extends State<MyPlanPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  List<Appointment> _visits = const <Appointment>[];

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
    final scope = AppScope.of(context);
    try {
      // Both lists: the doctor's ask rides on the visit it was written at, and
      // that visit is history the moment it is over.
      final upcoming = await scope.appointments.list();
      final past = await scope.appointments.list(past: true);
      if (!mounted) {
        return;
      }
      // Keyed by the visit: the two lists are two scopes of one endpoint, so a
      // visit that answered in both is one visit, not two rows.
      final asked = <String, Appointment>{
        for (final visit in <Appointment>[
          ...upcoming.value,
          ...past.value,
        ])
          if (visit.followUp != null) visit.id: visit,
      }.values.toList()
        ..sort((a, b) => a.followUp!.dueOn.compareTo(b.followUp!.dueOn));
      setState(() {
        _visits = asked;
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
      appBar: AppBar(title: Text(l10n.t('plan.title'))),
      body: SafeArea(
        bottom: false,
        child: _loading
            ? const LoadingView(rows: 3)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : _visits.isEmpty
            ? _Empty(onRefresh: _load)
            : RefreshIndicator(
                onRefresh: _load,
                color: AppColors.primary,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxl,
                  ),
                  children: <Widget>[
                    Text(
                      l10n.t('plan.readOnly'),
                      style: const TextStyle(
                        fontSize: 11.5,
                        height: 1.4,
                        color: AppColors.muted,
                      ),
                    ),
                    for (final Appointment visit in _visits) ...<Widget>[
                      const SizedBox(height: AppSpacing.lg),
                      _FollowUpCard(visit: visit, locale: locale),
                    ],
                  ],
                ),
              ),
      ),
    );
  }
}

class _Empty extends StatelessWidget {
  const _Empty({required this.onRefresh});

  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return RefreshIndicator(
      onRefresh: onRefresh,
      color: AppColors.primary,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(AppSpacing.lg),
        children: <Widget>[
          const SizedBox(height: 60),
          EmptyView(
            icon: Icons.event_repeat_outlined,
            title: l10n.t('plan.empty'),
            body: l10n.t('plan.emptyBody'),
          ),
        ],
      ),
    );
  }
}

/// One ask: the day, who asked, and what he said about it.
class _FollowUpCard extends StatelessWidget {
  const _FollowUpCard({required this.visit, required this.locale});

  final Appointment visit;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final FollowUp ask = visit.followUp!;

    return Container(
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
              Text(
                l10n.t('followUp.due'),
                style: const TextStyle(
                  fontSize: 12,
                  color: AppColors.muted,
                ),
              ),
              const SizedBox(width: 6),
              Text(
                formatDay(ask.dueOn, locale),
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w700,
                  color: AppColors.text,
                ),
              ),
              const Spacer(),
              // What is true for this patient, not what the queue calls the stage. A
              // follow-up with no appointment behind it is not booked, so it cannot say
              // «محجوز»: the doctor named a day and nobody has made the visit yet.
              _Pill(
                label: l10n.t(
                  ask.state == 'booked'
                      ? 'status.confirmed'
                      : 'followUp.notBooked',
                ),
              ),
            ],
          ),
          if ((visit.doctorName ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Line(label: l10n.t('plan.doctor'), value: visit.doctorName!),
          ],
          if ((ask.note ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Line(label: l10n.t('followUp.note'), value: ask.note!),
          ],
        ],
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Text(
        label,
        style: const TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w600,
          color: AppColors.mutedStrong,
        ),
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        SizedBox(
          width: 90,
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
              height: 1.4,
              color: AppColors.text,
            ),
          ),
        ),
      ],
    );
  }
}
