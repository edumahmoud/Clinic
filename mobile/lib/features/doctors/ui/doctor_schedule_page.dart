import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/clock.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/time.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/widgets/state_views.dart';
import '../models/doctor_week.dart';

/// «مواعيد الطبيب»: one doctor's published week, one row a day.
///
/// The API decides what is on this page. A day that is closed, has no published
/// week or has passed is not in the answer at all, so nothing here filters it
/// out and no row says «لا مواعيد» for a day the clinic never opened. A day the
/// clinic published and filled arrives with its own state, and that row says so
/// in words instead of disappearing: the two are different facts.
///
/// Each row folds. Today opens on arrival, and opening a day closes the one
/// before it, so the page stays one screen tall however many days the centre
/// published.
class DoctorSchedulePage extends StatefulWidget {
  const DoctorSchedulePage({
    required this.doctorId,
    this.doctorName,
    super.key,
  });

  final String doctorId;

  /// The name the card already showed, so the title is never empty while the
  /// week loads.
  final String? doctorName;

  @override
  State<DoctorSchedulePage> createState() => _DoctorSchedulePageState();
}

class _DoctorSchedulePageState extends State<DoctorSchedulePage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  DoctorWeek? _week;

  /// The branch the patient is reading, or null for every branch.
  String? _branchId;

  /// The day rows that are open, by date. One at a time.
  String? _openDay;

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
    final DateTime from = _dayOf(appNow());
    try {
      final week = await scope.marketplace.doctorWeek(
        widget.doctorId,
        from: from,
        to: from.add(const Duration(days: 6)),
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _week = week;
        _loading = false;
        _openDay = _firstOpenDay(week, _branchId);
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

  static DateTime _dayOf(DateTime value) =>
      DateTime(value.year, value.month, value.day);

  /// Today when the week has it, otherwise the first day it does have.
  String? _firstOpenDay(DoctorWeek? week, String? branchId) {
    final List<DoctorDay> days = week?.daysAt(branchId) ?? const <DoctorDay>[];
    if (days.isEmpty) {
      return null;
    }
    final String today = _key(_dayOf(appNow()));
    for (final DoctorDay day in days) {
      if (_key(day.date) == today) {
        return today;
      }
    }
    return _key(days.first.date);
  }

  static String _key(DateTime date) =>
      '${date.year.toString().padLeft(4, '0')}-'
      '${date.month.toString().padLeft(2, '0')}-'
      '${date.day.toString().padLeft(2, '0')}';

  void _pickBranch(String? branchId) {
    setState(() {
      _branchId = branchId;
      _openDay = _firstOpenDay(_week, branchId);
    });
  }

  void _toggleDay(String key) {
    setState(() => _openDay = _openDay == key ? null : key);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final week = _week;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('doctors.scheduleTitle'))),
      body: SafeArea(
        bottom: false,
        child: _loading
            ? const LoadingView(rows: 3)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : week == null || !week.hasSchedule
            ? EmptyView(
                title: l10n.t('doctors.noSchedule'),
                body: l10n.t('doctors.scheduleTitle'),
                icon: Icons.event_busy_outlined,
              )
            : RefreshIndicator(
                onRefresh: _load,
                color: AppColors.primary,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxxl,
                  ),
                  children: <Widget>[
                    _Head(
                      week: week,
                      locale: locale,
                      next: _nextFor(week, _branchId),
                    ),
                    if (week.branches.length > 1) ...<Widget>[
                      const SizedBox(height: AppSpacing.md),
                      _BranchRow(
                        branches: week.branches,
                        chosen: _branchId,
                        onPick: _pickBranch,
                      ),
                    ],
                    const SizedBox(height: AppSpacing.md),
                    ..._dayRows(week, locale),
                  ],
                ),
              ),
      ),
    );
  }

  /// The nearest hour the chosen branch has, so the line above the week never
  /// names a branch the patient filtered out.
  static DoctorSummarySlot? _nextFor(DoctorWeek week, String? branchId) {
    if (branchId == null) {
      return week.nextSlot;
    }
    for (final DoctorDay day in week.daysAt(branchId)) {
      if (day.slots.isEmpty) {
        continue;
      }
      final DoctorSlot slot = day.slots.first;
      return DoctorSummarySlot(
        startsAt: slot.startsAt,
        branchId: day.branchId ?? '',
        branchName: day.branchName ?? '',
        offeringId: slot.offeringId,
        serviceName: slot.serviceName,
        timezone: day.timezone,
      );
    }
    return null;
  }

  List<Widget> _dayRows(DoctorWeek week, String locale) {
    final l10n = L10n.of(context);
    final List<DoctorDay> days = week.daysAt(_branchId);
    if (days.isEmpty) {
      return <Widget>[
        Padding(
          padding: const EdgeInsets.only(top: AppSpacing.lg),
          child: Text(
            l10n.t('doctors.weekEmpty'),
            style: const TextStyle(fontSize: 13, color: AppColors.muted),
          ),
        ),
      ];
    }
    final String today = _key(_dayOf(appNow()));
    return <Widget>[
      for (final DoctorDay day in days)
        Padding(
          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
          child: _DayCard(
            day: day,
            locale: locale,
            isToday: _key(day.date) == today,
            open: _openDay == _key(day.date),
            onTap: () => _toggleDay(_key(day.date)),
          ),
        ),
    ];
  }
}

/// The doctor and the nearest hour the centre has for them.
class _Head extends StatelessWidget {
  const _Head({required this.week, required this.locale, this.next});

  final DoctorWeek week;
  final String locale;
  final DoctorSummarySlot? next;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        DoctorAvatar(name: week.name, photoUrl: week.photoUrl, size: 48),
        const SizedBox(width: AppSpacing.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                week.name,
                style: const TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w700,
                  color: AppColors.text,
                ),
              ),
              if ((week.specialty ?? '').isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text(
                    week.specialty!,
                    style: const TextStyle(
                      fontSize: 12.5,
                      color: AppColors.muted,
                    ),
                  ),
                ),
              if (next != null)
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Text(
                    '${l10n.t('doctors.nextSlot')} · '
                    '${formatDayTime(next!.inBranch, locale)} · ${next!.branchName}',
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppColors.mutedStrong,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The branches the doctor works at, as one row of chips. A doctor at one
/// branch gets no row: a filter with a single choice is decoration.
class _BranchRow extends StatelessWidget {
  const _BranchRow({
    required this.branches,
    required this.chosen,
    required this.onPick,
  });

  final List<DoctorBranch> branches;
  final String? chosen;
  final ValueChanged<String?> onPick;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.sm,
      children: <Widget>[
        _Chip(
          label: l10n.t('doctors.allBranches'),
          selected: chosen == null,
          onTap: () => onPick(null),
        ),
        for (final DoctorBranch branch in branches)
          _Chip(
            label: branch.branchName,
            selected: chosen == branch.branchId,
            onTap: () => onPick(branch.branchId),
          ),
      ],
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primary : AppColors.background,
      borderRadius: BorderRadius.circular(AppRadius.pill),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.pill),
            border: Border.all(
              color: selected ? AppColors.primary : AppColors.border,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12.5,
              fontWeight: FontWeight.w600,
              color: selected ? AppColors.background : AppColors.text,
            ),
          ),
        ),
      ),
    );
  }
}

/// One day: a header that folds, and the day's hours under it.
class _DayCard extends StatelessWidget {
  const _DayCard({
    required this.day,
    required this.locale,
    required this.isToday,
    required this.open,
    required this.onTap,
  });

  final DoctorDay day;
  final String locale;
  final bool isToday;
  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final String label = isToday
        ? '${l10n.t('common.today')} · ${formatDay(day.date, locale)}'
        : formatDay(day.date, locale);

    return Container(
      decoration: BoxDecoration(
        color: AppColors.background,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          InkWell(
            borderRadius: BorderRadius.circular(AppRadius.card),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: AppSpacing.md,
                vertical: 12,
              ),
              child: Row(
                children: <Widget>[
                  Icon(
                    open ? Icons.expand_less_rounded : Icons.expand_more_rounded,
                    size: 20,
                    color: AppColors.muted,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      label,
                      style: TextStyle(
                        fontSize: 13.5,
                        fontWeight: isToday ? FontWeight.w700 : FontWeight.w600,
                        color: isToday ? AppColors.primary : AppColors.text,
                      ),
                    ),
                  ),
                  if ((day.branchName ?? '').isNotEmpty)
                    Text(
                      day.branchName!,
                      style: const TextStyle(
                        fontSize: 11.5,
                        color: AppColors.muted,
                      ),
                    ),
                ],
              ),
            ),
          ),
          if (open)
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.md,
                0,
                AppSpacing.md,
                AppSpacing.md,
              ),
              child: day.isFull
                  ? Text(
                      l10n.t('doctors.fullyBooked'),
                      style: const TextStyle(
                        fontSize: 12.5,
                        color: AppColors.mutedStrong,
                      ),
                    )
                  : Wrap(
                      spacing: AppSpacing.sm,
                      runSpacing: AppSpacing.sm,
                      children: <Widget>[
                        for (final DoctorSlot slot in day.slots)
                          _SlotChip(slot: slot, timezone: day.timezone, locale: locale),
                      ],
                    ),
            ),
        ],
      ),
    );
  }
}

/// One free hour, on the branch's clock.
class _SlotChip extends StatelessWidget {
  const _SlotChip({
    required this.slot,
    required this.timezone,
    required this.locale,
  });

  final DoctorSlot slot;
  final String? timezone;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final DateTime at = inZone(slot.startsAt, timezone);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(color: AppColors.border),
      ),
      child: Text(
        formatTime(at, locale),
        style: const TextStyle(
          fontSize: 12.5,
          fontWeight: FontWeight.w600,
          color: AppColors.text,
        ),
      ),
    );
  }
}
