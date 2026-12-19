import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/models/appointment.dart';
import '../../marketplace/models/marketplace.dart';
import 'confirm_booking_page.dart';

/// Pick a free slot. The API answers with UTC instants and the branch timezone;
/// the app groups them by the branch's own calendar day.
class SlotPickerPage extends StatefulWidget {
  const SlotPickerPage({
    required this.offering,
    required this.providerName,
    required this.serviceName,
    this.rescheduleFor,
    this.initialDay,
    super.key,
  });

  final Offering offering;
  final String providerName;
  final String serviceName;
  final Appointment? rescheduleFor;

  /// A day to open on, when the patient already chose it in the doctor's page.
  final String? initialDay;

  @override
  State<SlotPickerPage> createState() => _SlotPickerPageState();
}

class _SlotPickerPageState extends State<SlotPickerPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Availability? _availability;
  String? _selectedDay;
  Slot? _selected;
  final ScrollController _strip = ScrollController();
  double _chipWidth = 84;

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
      final availability = await AppScope.of(context).marketplace
          .availability(widget.offering.id);
      if (!mounted) {
        return;
      }
      final days = _groupByDay(availability.slots).keys.toList();
      setState(() {
        _availability = availability;
        _selectedDay = widget.initialDay != null && days.contains(widget.initialDay)
            ? widget.initialDay
            : (days.isEmpty ? null : days.first);
        _selected = null;
        _loading = false;
      });
      // The first day with a free time can be weeks out, and the strip starts
      // at today: bring the chosen day's chip into view so the times below
      // always belong to a day the patient can see.
      WidgetsBinding.instance.addPostFrameCallback((_) => _revealSelectedDay());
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

  void _revealSelectedDay() {
    if (!mounted || !_strip.hasClients) {
      return;
    }
    final day = _selectedDay;
    if (day == null) {
      return;
    }
    final days = _window(_groupByDay(_availability?.slots ?? const <Slot>[]));
    final int index = days.indexOf(day);
    if (index <= 0) {
      return;
    }
    final double chip = _chipWidth + AppSpacing.sm;
    final double offset = (index * chip).clamp(
      0.0,
      _strip.position.maxScrollExtent,
    );
    _strip.jumpTo(offset);
  }

  @override
  void dispose() {
    _strip.dispose();
    super.dispose();
  }

  /// The days the strip shows: from today to the last day with a slot, at
  /// least a fortnight. A day with nothing keeps its place and is disabled,
  /// so the patient sees the shape of the week instead of a jump.
  List<String> _window(Map<String, List<Slot>> grouped) {
    final today = DateTime.now();
    final first = DateTime(today.year, today.month, today.day);
    final keys = grouped.keys.toList()..sort();
    final last = keys.isEmpty ? first : DateTime.parse(keys.last);
    final span = last.difference(first).inDays + 1;
    final length = span < 14 ? 14 : span;
    return <String>[
      for (int i = 0; i < length; i++) _key(first.add(Duration(days: i))),
    ];
  }

  String _key(DateTime value) {
    final month = value.month.toString().padLeft(2, '0');
    final day = value.day.toString().padLeft(2, '0');
    return '${value.year}-$month-$day';
  }

  Map<String, List<Slot>> _groupByDay(List<Slot> slots) {
    final grouped = <String, List<Slot>>{};
    final now = DateTime.now();
    for (final slot in slots) {
      // The server hides the past too; the screen does not take it on trust.
      if (!slot.startsAt.isAfter(now)) {
        continue;
      }
      final key = _dayKey(slot.startsAt);
      grouped.putIfAbsent(key, () => <Slot>[]).add(slot);
    }
    for (final list in grouped.values) {
      list.sort((a, b) => a.startsAt.compareTo(b.startsAt));
    }
    return grouped;
  }

  String _dayKey(DateTime value) {
    final month = value.month.toString().padLeft(2, '0');
    final day = value.day.toString().padLeft(2, '0');
    return '${value.year}-$month-$day';
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final isReschedule = widget.rescheduleFor != null;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          isReschedule
              ? l10n.t('appointments.rescheduleTitle')
              : l10n.t('booking.chooseTime'),
        ),
      ),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : _buildSlots(l10n, isReschedule),
      ),
      bottomNavigationBar: _selected == null
          ? null
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: FilledButton(
                  onPressed: () => _continue(l10n, isReschedule),
                  child: Text(
                    isReschedule
                        ? l10n.t('appointments.rescheduleTitle')
                        : l10n.t('booking.continueCta'),
                  ),
                ),
              ),
            ),
    );
  }

  Widget _buildSlots(L10n l10n, bool isReschedule) {
    final availability = _availability;
    if (availability == null || availability.slots.isEmpty) {
      return EmptyView(
        title: l10n.t('booking.noSlots'),
        body: l10n.t('booking.noSlotsBody'),
        icon: Icons.event_busy_outlined,
        actionLabel: l10n.t('common.retry'),
        onAction: _load,
      );
    }

    final grouped = _groupByDay(availability.slots);
    final days = _window(grouped);
    final daySlots = grouped[_selectedDay] ?? const <Slot>[];
    final locale = Localizations.localeOf(context).languageCode;
    final today = DateTime.now();
    // One width for every chip, wide enough for the longest day name and count
    // the strip carries, so a long Arabic weekday is never cut and the chosen
    // chip is the same size as the rest.
    final double chipWidth = _measureChipWidth(
      context,
      days,
      grouped,
      locale,
      today,
      l10n,
    );
    _chipWidth = chipWidth;

    return ListView(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.lg,
        AppSpacing.lg,
        AppSpacing.xxxl,
      ),
      children: <Widget>[
        Text(
          <String>[
            if (widget.offering.doctorName != null) widget.offering.doctorName!,
            widget.providerName,
          ].join(' · '),
          style: const TextStyle(fontSize: 13, color: AppColors.muted),
        ),
        const SizedBox(height: AppSpacing.lg),
        SizedBox(
          height: 72,
          child: ListView.separated(
            controller: _strip,
            scrollDirection: Axis.horizontal,
            itemCount: days.length,
            separatorBuilder: (_, _) => const SizedBox(width: AppSpacing.sm),
            itemBuilder: (BuildContext context, int index) {
              final key = days[index];
              final slots = grouped[key] ?? const <Slot>[];
              final open = slots.isNotEmpty;
              final date = open ? slots.first.startsAt : DateTime.parse(key);
              final selected = key == _selectedDay;
              return Opacity(
                opacity: open ? 1 : 0.45,
                child: GestureDetector(
                  onTap: open
                      ? () => setState(() {
                          _selectedDay = key;
                          _selected = null;
                        })
                      : null,
                  child: Container(
                    width: chipWidth,
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpacing.xs,
                      vertical: AppSpacing.xs,
                    ),
                    decoration: BoxDecoration(
                      color: selected
                          ? AppColors.primary
                          : AppColors.background,
                      borderRadius: BorderRadius.circular(AppRadius.field),
                      border: Border.all(
                        color: selected ? AppColors.primary : AppColors.border,
                      ),
                    ),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: <Widget>[
                        Text(
                          formatStripDay(
                            date,
                            today,
                            locale,
                            todayLabel: l10n.t('common.today'),
                            tomorrowLabel: l10n.t('common.tomorrow'),
                          ),
                          textAlign: TextAlign.center,
                          maxLines: 2,
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            height: 1.2,
                            color: selected ? Colors.white : AppColors.text,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          open ? '${slots.length}' : l10n.t('common.none'),
                          style: TextStyle(
                            fontSize: 11,
                            color: selected ? Colors.white70 : AppColors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: AppSpacing.lg),
        // The day's own schedule as a grid: the times the doctor is free in the
        // app's colour, the times between them grey and out of reach. Tapping a
        // day up there redraws this, so the page always carries a working day.
        _TimeGrid(
          slots: daySlots,
          locale: locale,
          selectedId: _selected?.id,
          onPick: (Slot slot) => setState(() => _selected = slot),
        ),
      ],
    );
  }

  /// The width one day chip needs: the longest label in the strip on two lines
  /// plus room either side, never narrower than the old fixed chip.
  double _measureChipWidth(
    BuildContext context,
    List<String> days,
    Map<String, List<Slot>> grouped,
    String locale,
    DateTime today,
    L10n l10n,
  ) {
    const TextStyle labelStyle = TextStyle(
      fontSize: 11,
      fontWeight: FontWeight.w600,
      height: 1.2,
    );
    const TextStyle countStyle = TextStyle(fontSize: 11);
    final TextDirection direction = Directionality.of(context);
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    double widest = 0;
    for (final String key in days) {
      final List<Slot> slots = grouped[key] ?? const <Slot>[];
      final DateTime date = slots.isNotEmpty
          ? slots.first.startsAt
          : DateTime.parse(key);
      final String label = formatStripDay(
        date,
        today,
        locale,
        todayLabel: l10n.t('common.today'),
        tomorrowLabel: l10n.t('common.tomorrow'),
      );
      for (final String line in <String>[
        ...label.split('\n'),
        slots.isNotEmpty ? '${slots.length}' : l10n.t('common.none'),
      ]) {
        final TextPainter painter = TextPainter(
          text: TextSpan(text: line, style: line == '${slots.length}' ? countStyle : labelStyle),
          textDirection: direction,
          textScaler: scaler,
        )..layout();
        if (painter.width > widest) {
          widest = painter.width;
        }
      }
    }
    return (widest + AppSpacing.md).clamp(84.0, 150.0);
  }

  Future<void> _continue(L10n l10n, bool isReschedule) async {
    final slot = _selected;
    if (slot == null) {
      return;
    }

    if (!isReschedule) {
      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => ConfirmBookingPage(
            offering: widget.offering,
            slot: slot,
            providerName: widget.providerName,
            serviceName: widget.serviceName,
          ),
        ),
      );
      return;
    }

    final scope = AppScope.of(context);
    try {
      await scope.appointments.reschedule(widget.rescheduleFor!.id, slot.id);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(l10n.t('appointments.rescheduled'))),
      );
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }
}

/// One day's times, laid out as a grid. A free time is a filled chip in the
/// app's colour; a time inside the doctor's day that is not free is grey, and
/// there is nothing to press.
class _TimeGrid extends StatelessWidget {
  const _TimeGrid({
    required this.slots,
    required this.locale,
    required this.selectedId,
    required this.onPick,
  });

  final List<Slot> slots;
  final String locale;
  final String? selectedId;
  final ValueChanged<Slot> onPick;

  @override
  Widget build(BuildContext context) {
    final List<_TimeCell> timeline = _timeline(slots);
    if (timeline.isEmpty) {
      return const SizedBox.shrink();
    }
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        const double gap = AppSpacing.sm;
        // Four to a row, unless that leaves one time alone on the last row: a
        // stray tile reads as a mistake, so the row count drops until the last
        // row carries at least two. Every tile keeps the same size either way.
        final int count = timeline.length;
        int columns = 4;
        for (final int candidate in <int>[4, 3, 2]) {
          if (count > candidate && count % candidate != 1) {
            columns = candidate;
            break;
          }
        }
        final double width = (constraints.maxWidth - gap * (columns - 1)) / columns;
        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: <Widget>[
            for (final _TimeCell cell in timeline)
              SizedBox(
                width: width,
                height: 42,
                child: _cell(context, cell),
              ),
          ],
        );
      },
    );
  }

  Widget _cell(BuildContext context, _TimeCell cell) {
    final Slot? slot = cell.slot;
    final bool selected = slot != null && slot.id == selectedId;
    final bool open = slot != null;

    final Widget face = Container(
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: !open
            ? AppColors.surfaceAlt
            : selected
                ? AppColors.primaryDark
                : AppColors.primary,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(
          color: open ? Colors.transparent : AppColors.border,
        ),
      ),
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: Text(
            formatTime(cell.time, locale),
            style: TextStyle(
              fontSize: 13,
              fontWeight: open ? FontWeight.w600 : FontWeight.w500,
              color: open ? Colors.white : AppColors.subtle,
            ),
          ),
        ),
      ),
    );

    if (!open) {
      // Not free: no tap, and nothing that looks pressable.
      return ExcludeSemantics(child: face);
    }
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(onTap: () => onPick(slot), child: face),
    );
  }

  /// The day from its first free time to its last, with the times in between
  /// that are not free. The step is the doctor's own: the smallest gap between
  /// two free times, never more than half an hour.
  List<_TimeCell> _timeline(List<Slot> slots) {
    if (slots.isEmpty) {
      return const <_TimeCell>[];
    }
    final sorted = <Slot>[...slots]
      ..sort((Slot a, Slot b) => a.startsAt.compareTo(b.startsAt));

    int step = 30;
    for (int i = 1; i < sorted.length; i++) {
      final int gap =
          sorted[i].startsAt.difference(sorted[i - 1].startsAt).inMinutes;
      if (gap > 0 && gap < step) {
        step = gap;
      }
    }

    final Map<int, Slot> free = <int, Slot>{
      for (final Slot slot in sorted)
        slot.startsAt.millisecondsSinceEpoch ~/ 60000: slot,
    };

    final List<_TimeCell> cells = <_TimeCell>[];
    final DateTime last = sorted.last.startsAt;
    DateTime at = sorted.first.startsAt;
    while (!at.isAfter(last)) {
      cells.add(
        _TimeCell(at, free[at.millisecondsSinceEpoch ~/ 60000]),
      );
      at = at.add(Duration(minutes: step));
    }
    return cells;
  }
}

class _TimeCell {
  const _TimeCell(this.time, this.slot);

  final DateTime time;
  final Slot? slot;
}
