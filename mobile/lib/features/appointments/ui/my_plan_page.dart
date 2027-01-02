import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../models/follow_up_item.dart';

/// «المتابعة»: the day the doctor asked the patient to come back.
///
/// The doctor decides the day and says why; the call centre turns it into a
/// booking. The patient reads it here - the day, the doctor and the doctor's own
/// words - and nothing is edited from this side.
///
/// The list comes from `GET /me/follow-ups`, the patient's own endpoint, so a
/// follow-up shows up even when the visit that asked for it is gone. The state
/// is the patient's truth, not the queue's: nothing booked yet says «لم يُحجز
/// بعد», and a booked one says «تم التأكيد» and names the hour it was booked
/// for, read on the branch's clock rather than the phone's.
class MyPlanPage extends StatefulWidget {
  const MyPlanPage({super.key});

  @override
  State<MyPlanPage> createState() => _MyPlanPageState();
}

class _MyPlanPageState extends State<MyPlanPage>
    with AutoRefresh<MyPlanPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  List<FollowUpItem> _items = const <FollowUpItem>[];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  Future<void> refreshQuietly() => _load(quiet: true);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    final scope = AppScope.of(context);
    try {
      final list = await scope.appointments.followUps();
      if (!mounted) {
        return;
      }
      setState(() {
        _items = list..sort((a, b) => a.dueOn.compareTo(b.dueOn));
        _loading = false;
      });
    } catch (error) {
      if (quiet) {
        return;
      }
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
            : _items.isEmpty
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
                    for (final FollowUpItem item in _items) ...<Widget>[
                      const SizedBox(height: AppSpacing.lg),
                      _FollowUpCard(item: item, locale: locale),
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

/// One ask: the day, who asked, what he said, and the visit it became.
class _FollowUpCard extends StatelessWidget {
  const _FollowUpCard({required this.item, required this.locale});

  final FollowUpItem item;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final DateTime? booked = item.bookedInBranch;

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
                formatDay(item.dueOn, locale),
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
                  item.isBooked ? 'status.confirmed' : 'followUp.notBooked',
                ),
              ),
            ],
          ),
          if ((item.doctorName ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Line(label: l10n.t('plan.doctor'), value: item.doctorName!),
          ],
          if (booked != null) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Line(
              label: l10n.t('followUp.confirmedOn'),
              value: formatDayTime(booked, locale),
            ),
          ],
          if ((item.note ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Line(label: l10n.t('followUp.note'), value: item.note!),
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
