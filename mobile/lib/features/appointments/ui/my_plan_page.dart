import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../models/appointment.dart';

/// «خطتي»: the doctor's plan, read from the patient's own side.
///
/// What the doctor planned, what it costs, what has been paid and what is
/// still owed, and the visits booked against each item. Nothing here is
/// edited: the clinic writes the plan, the patient reads it.
class MyPlanPage extends StatefulWidget {
  const MyPlanPage({super.key});

  @override
  State<MyPlanPage> createState() => _MyPlanPageState();
}

class _MyPlanPageState extends State<MyPlanPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  List<TreatmentPlan> _plans = const <TreatmentPlan>[];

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
      final plans = await scope.appointments.treatmentPlans();
      if (!mounted) {
        return;
      }
      setState(() {
        _plans = plans;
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
            : _plans.isEmpty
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
                    for (final TreatmentPlan plan in _plans) ...<Widget>[
                      const SizedBox(height: AppSpacing.lg),
                      _PlanCard(plan: plan, locale: locale),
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
            icon: Icons.assignment_outlined,
            title: l10n.t('plan.empty'),
            body: l10n.t('plan.emptyBody'),
          ),
        ],
      ),
    );
  }
}

class _PlanCard extends StatelessWidget {
  const _PlanCard({required this.plan, required this.locale});

  final TreatmentPlan plan;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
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
              // "البنود ٣" reads right to left; "3 items" reads the other way.
              if (Directionality.of(context) == TextDirection.ltr) ...<Widget>[
                _Count(value: plan.items.length),
                const SizedBox(width: 6),
                _ItemsLabel(),
              ] else ...<Widget>[
                _ItemsLabel(),
                const SizedBox(width: 6),
                _Count(value: plan.items.length),
              ],
              const Spacer(),
              _Pill(status: plan.status),
            ],
          ),
          if (plan.openedAt != null)
            _Line(
              label: l10n.t('plan.opened'),
              value: formatDay(plan.openedAt!, locale),
            ),
          if ((plan.doctorName ?? '').isNotEmpty)
            _Line(label: l10n.t('plan.doctor'), value: plan.doctorName!),
          if ((plan.branchName ?? '').isNotEmpty)
            _Line(label: l10n.t('plan.branch'), value: plan.branchName!),
          if ((plan.notes ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            Text(
              plan.notes!,
              style: const TextStyle(fontSize: 12, height: 1.5),
            ),
          ],
          for (final TreatmentPlanItem item in plan.items) ...<Widget>[
            const SizedBox(height: AppSpacing.md),
            _ItemCard(item: item, locale: locale),
          ],
        ],
      ),
    );
  }
}

class _ItemsLabel extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Text(
      L10n.of(context).t('plan.items'),
      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
    );
  }
}

class _Count extends StatelessWidget {
  const _Count({required this.value});

  final int value;

  @override
  Widget build(BuildContext context) {
    return Text(
      L10n.of(context).t('plan.count', <String, Object?>{'count': value}),
      style: const TextStyle(
        fontSize: 15,
        fontWeight: FontWeight.w700,
        color: AppColors.muted,
      ),
    );
  }
}

class _ItemCard extends StatelessWidget {
  const _ItemCard({required this.item, required this.locale});

  final TreatmentPlanItem item;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final PaymentObligation? obligation = item.obligation;
    return Container(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.md,
        AppSpacing.sm + 2,
        AppSpacing.md,
        AppSpacing.sm + 2,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: Text(
                  item.name(locale),
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    height: 1.4,
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              _Pill(status: item.status),
            ],
          ),
          if ((item.toothArea ?? '').isNotEmpty)
            _Line(label: l10n.t('plan.tooth'), value: item.toothArea!),
          _Line(
            label: l10n.t('plan.sessions'),
            value: l10n.t('plan.count', <String, Object?>{
              'count': item.sessions,
            }),
          ),
          // How far the plan has got, read from the visits the item carries: the
          // counter the console shows is the same count over the same visits.
          _Line(
            label: l10n.t('plan.done'),
            value: l10n.t('plan.doneOf', <String, Object?>{
              'done': item.visits
                  .where((PlanVisit visit) => visit.status == 'completed')
                  .length,
              'total': item.sessions,
            }),
          ),
          _Line(
            label: l10n.t('plan.price'),
            value: formatMoney(item.priceMinor, item.currency, locale),
          ),
          // The ledger's own figures: what is due, what was taken, what is
          // left. A voided item owes nothing, so it carries no numbers.
          if (obligation != null && !obligation.isVoid) ...<Widget>[
            _Line(
              label: l10n.t('payment.required'),
              value: formatMoney(
                obligation.amountMinor,
                obligation.currency,
                locale,
              ),
            ),
            _Line(
              label: l10n.t('payment.paid'),
              value: formatMoney(
                obligation.paidMinor,
                obligation.currency,
                locale,
              ),
            ),
            _Line(
              label: l10n.t('payment.remaining'),
              value: formatMoney(
                obligation.remainingMinor,
                obligation.currency,
                locale,
              ),
            ),
            if (obligation.remainingMinor == 0)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xs),
                child: Row(
                  children: <Widget>[
                    const Icon(
                      Icons.verified_outlined,
                      size: 15,
                      color: AppColors.tealDark,
                    ),
                    const SizedBox(width: AppSpacing.xs),
                    Text(
                      l10n.t('payment.settled'),
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.tealDark,
                      ),
                    ),
                  ],
                ),
              ),
          ],
          const SizedBox(height: AppSpacing.sm),
          Text(
            l10n.t('plan.visits'),
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppColors.muted,
            ),
          ),
          if (item.visits.isEmpty)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.xs),
              child: Text(
                l10n.t('plan.noVisits'),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            )
          else
            for (final PlanVisit visit in item.visits)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xs),
                child: Row(
                  children: <Widget>[
                    const Icon(
                      Icons.event_outlined,
                      size: 15,
                      color: AppColors.muted,
                    ),
                    const SizedBox(width: AppSpacing.xs),
                    Expanded(
                      child: Text(
                        '${formatDayMonth(visit.startsAt, locale)}'
                        ' · ${formatTime(visit.startsAt, locale)}',
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    if ((visit.status ?? '').isNotEmpty)
                      Text(
                        l10n.status(visit.status!),
                        style: const TextStyle(
                          fontSize: 11,
                          color: AppColors.muted,
                        ),
                      ),
                  ],
                ),
              ),
        ],
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final bool dropped = status.startsWith('cancelled');
    final bool finished = status == 'completed';
    final Color background = dropped
        ? AppColors.dangerSoft
        : finished
        ? AppColors.background
        : AppColors.primarySoft;
    final Color foreground = dropped
        ? AppColors.danger
        : finished
        ? AppColors.muted
        : AppColors.primary;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.pill),
        border: finished ? Border.all(color: AppColors.border) : null,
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
}

class _Line extends StatelessWidget {
  const _Line({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 2),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SizedBox(
            width: 104,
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
              ),
            ),
          ),
        ],
      ),
    );
  }
}
