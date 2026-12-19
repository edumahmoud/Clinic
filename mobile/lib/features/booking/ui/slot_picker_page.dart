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
///
/// The page fills the screen it is given: the days are cards three to a row,
/// and the times below take whatever height is left, so a day with a few free
/// times reads as a full page instead of a short list over a band of white.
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

  /// The days the page shows: the window the server answered for, plus any day
  /// it named as free outside that window, so a free day is never hidden. A day
  /// with nothing keeps its place and is greyed, so the patient sees the shape
  /// of the fortnight rather than a jump.
  List<String> _window(Map<String, List<Slot>> grouped) {
    final today = DateTime.now();
    final DateTime first = DateTime(today.year, today.month, today.day);
    DateTime start = first;
    DateTime end = first.add(const Duration(days: 13));

    final DateTime? from = _parseDay(_availability?.from);
    final DateTime? to = _parseDay(_availability?.to);
    if (from != null && to != null && !to.isBefore(from)) {
      start = from;
      end = to;
    }

    final keys = grouped.keys.toList()..sort();
    if (keys.isNotEmpty) {
      final DateTime earliest = DateTime.parse(keys.first);
      final DateTime latest = DateTime.parse(keys.last);
      if (earliest.isBefore(start)) {
        start = earliest;
      }
      if (latest.isAfter(end)) {
        end = latest;
      }
    }

    final int span = end.difference(start).inDays + 1;
    final int length = span < 14 ? 14 : span;
    return <String>[
      for (int i = 0; i < length && i < 21; i++)
        _dayKey(start.add(Duration(days: i))),
    ];
  }

  DateTime? _parseDay(String? value) {
    if (value == null) {
      return null;
    }
    final parsed = DateTime.tryParse(value);
    if (parsed == null) {
      return null;
    }
    return DateTime(parsed.year, parsed.month, parsed.day);
  }

  String _dayKey(DateTime value) {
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

    final List<_TimeCell> timeline = _timelineFor(daySlots);
    final int timeColumns = _timeColumns(timeline.length);
    final int timeRows =
        timeline.isEmpty ? 0 : (timeline.length / timeColumns).ceil();

    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final int dayRows = (days.length / _DayCards.columns).ceil();
        const double headerHeight = 18 + AppSpacing.lg;
        const double rowGap = AppSpacing.sm;
        const EdgeInsets padding = EdgeInsets.fromLTRB(
          AppSpacing.lg,
          AppSpacing.lg,
          AppSpacing.lg,
          AppSpacing.md,
        );
        // What is left for the cards and the times once the page's own padding
        // and the doctor's name are taken out.
        final double room = constraints.maxHeight -
            padding.vertical -
            headerHeight -
            AppSpacing.lg;

        // The two blocks share the height: cards and tiles start at a size that
        // reads, then any space left over goes to the cards first and the tiles
        // after, so the page is full without a band of white at the bottom.
        double cardsHeight = dayRows * 64 + (dayRows - 1) * rowGap;
        double timesHeight = timeRows == 0
            ? 0
            : timeRows * 68 + (timeRows - 1) * rowGap;
        final double total = cardsHeight + timesHeight;
        if (total < room) {
          double extra = room - total;
          final double cardRoom = dayRows * 20.0;
          final double cardGrow = extra < cardRoom ? extra : cardRoom;
          cardsHeight += cardGrow;
          extra -= cardGrow;
          if (timeRows > 0) {
            final double tileRoom = timeRows * 52.0;
            timesHeight += extra < tileRoom ? extra : tileRoom;
          }
        } else if (total > room) {
          double short = total - room;
          final double cardGive = dayRows * 16.0;
          final double cardShrink = short < cardGive ? short : cardGive;
          cardsHeight -= cardShrink;
          short -= cardShrink;
          if (timeRows > 0 && short > 0) {
            final double tileGive = timeRows * 24.0;
            timesHeight -= short < tileGive ? short : tileGive;
          }
        }
        final double cardHeight =
            (cardsHeight - (dayRows - 1) * rowGap) / dayRows;

        // On a phone the two blocks fill the height exactly. On a short
        // screen they keep their minimum sizes and the page scrolls, rather
        // than squeezing a card until its text spills.
        return SingleChildScrollView(
          padding: padding,
          child: ConstrainedBox(
            constraints: BoxConstraints(
              minHeight: constraints.maxHeight - padding.vertical,
            ),
            child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                <String>[
                  if (widget.offering.doctorName != null)
                    widget.offering.doctorName!,
                  widget.providerName,
                ].join(' · '),
                style: const TextStyle(fontSize: 13, color: AppColors.muted),
              ),
              const SizedBox(height: AppSpacing.lg),
              _DayCards(
                days: days,
                grouped: grouped,
                selectedDay: _selectedDay,
                today: today,
                locale: locale,
                l10n: l10n,
                cardHeight: cardHeight,
                onPick: (String key) => setState(() {
                  _selectedDay = key;
                  _selected = null;
                }),
              ),
              const SizedBox(height: AppSpacing.lg),
              // The day's own schedule: the times the doctor is free in the
              // app's colour, the times between them grey and out of reach.
              // Tapping a day up there redraws this.
              SizedBox(
                height: timesHeight,
                child: _TimeGrid(
                  cells: timeline,
                  columns: timeColumns,
                  locale: locale,
                  selectedId: _selected?.id,
                  onPick: (Slot slot) => setState(() => _selected = slot),
                ),
              ),
            ],
            ),
          ),
        );
      },
    );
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

/// The days, as cards three to a row. Each card carries the weekday, the date
/// and how many times are free that day; the chosen one is filled in the app's
/// colour and a day with nothing free is grey and out of reach. Cards are one
/// width so the row reads as a grid, and they wrap instead of scrolling
/// sideways.
class _DayCards extends StatelessWidget {
  const _DayCards({
    required this.days,
    required this.grouped,
    required this.selectedDay,
    required this.today,
    required this.locale,
    required this.l10n,
    required this.cardHeight,
    required this.onPick,
  });

  static const int columns = 3;
  static const double defaultCardHeight = 62;
  static const double gap = AppSpacing.sm;

  final List<String> days;
  final Map<String, List<Slot>> grouped;
  final String? selectedDay;
  final DateTime today;
  final String locale;
  final L10n l10n;
  final double cardHeight;
  final ValueChanged<String> onPick;

  @override
  Widget build(BuildContext context) {
    final List<Widget> rows = <Widget>[];
    for (int start = 0; start < days.length; start += columns) {
      final List<Widget> cells = <Widget>[];
      for (int index = start; index < start + columns; index++) {
        cells.add(
          Expanded(
            child: index < days.length
                ? _card(context, days[index])
                : const SizedBox.shrink(),
          ),
        );
        if (index < start + columns - 1) {
          cells.add(const SizedBox(width: gap));
        }
      }
      rows.add(SizedBox(height: cardHeight, child: Row(children: cells)));
      if (start + columns < days.length) {
        rows.add(const SizedBox(height: gap));
      }
    }
    return Column(mainAxisSize: MainAxisSize.min, children: rows);
  }

  Widget _card(BuildContext context, String key) {
    final List<Slot> slots = grouped[key] ?? const <Slot>[];
    final bool open = slots.isNotEmpty;
    final bool selected = key == selectedDay;
    final DateTime date = open ? slots.first.startsAt : DateTime.parse(key);
    final Color ink = selected ? Colors.white : AppColors.text;
    final Color soft = selected ? Colors.white70 : AppColors.muted;
    final double scale = (cardHeight / defaultCardHeight).clamp(0.9, 1.4);

    final Widget face = Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.xs,
        vertical: AppSpacing.xs,
      ),
      decoration: BoxDecoration(
        color: selected ? AppColors.primary : AppColors.background,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(
          color: selected ? AppColors.primary : AppColors.border,
        ),
      ),
      child: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: Alignment.center,
        child: Column(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          _line(
            formatWeekdayName(
              date,
              today,
              locale,
              todayLabel: l10n.t('common.today'),
              tomorrowLabel: l10n.t('common.tomorrow'),
            ),
            TextStyle(
              fontSize: 11 * scale,
              fontWeight: FontWeight.w600,
              color: ink,
            ),
          ),
          const SizedBox(height: 2),
          _line(
            formatDayMonth(date, locale),
            TextStyle(
              fontSize: 14 * scale,
              fontWeight: FontWeight.w700,
              height: 1.1,
              color: ink,
            ),
          ),
          const SizedBox(height: 2),
          _line(
            open
                ? (slots.length == 1
                    ? l10n.t('booking.slotCountOne')
                    : l10n.t('booking.slotsCount', <String, Object?>{
                        'count': slots.length,
                      }))
                : l10n.t('common.none'),
            TextStyle(fontSize: 10 * scale, color: soft),
          ),
        ],
      ),
      ),
    );

    if (!open) {
      // Nothing free that day: dimmed, no tap, and nothing that looks pressable.
      return ExcludeSemantics(
        child: Opacity(opacity: 0.55, child: face),
      );
    }
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(onTap: () => onPick(key), child: face),
    );
  }

  /// One line of a card, shrunk to fit rather than clipped: the Arabic weekday
  /// names are long and a card is a third of the width.
  Widget _line(String text, TextStyle style) {
    return FittedBox(
      fit: BoxFit.scaleDown,
      alignment: Alignment.center,
      child: Text(text, maxLines: 1, style: style),
    );
  }
}

/// One day's times, laid out as a grid that fills the height it is given. A
/// free time is a filled tile in the app's colour; a time inside the doctor's
/// day that is not free is grey, and there is nothing to press.
class _TimeGrid extends StatelessWidget {
  const _TimeGrid({
    required this.cells,
    required this.columns,
    required this.locale,
    required this.selectedId,
    required this.onPick,
  });

  final List<_TimeCell> cells;
  final int columns;
  final String locale;
  final String? selectedId;
  final ValueChanged<Slot> onPick;

  @override
  Widget build(BuildContext context) {
    if (cells.isEmpty) {
      return const SizedBox.shrink();
    }
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        const double gap = AppSpacing.sm;
        final int count = cells.length;
        final int rows = (count / columns).ceil();
        final double width =
            (constraints.maxWidth - gap * (columns - 1)) / columns;
        // The rows share the height the day cards leave, so the times fill the
        // page instead of huddling at the top of it.
        final double height =
            ((constraints.maxHeight - gap * (rows - 1)) / rows).clamp(44.0, 120.0);
        final double scale = (height / 56).clamp(0.9, 1.5);

        final List<Widget> rowsOfTiles = <Widget>[];
        for (int row = 0; row < rows; row++) {
          final List<Widget> tiles = <Widget>[];
          for (int column = 0; column < columns; column++) {
            final int index = row * columns + column;
            tiles.add(
              SizedBox(
                width: width,
                height: height,
                child: index < count
                    ? _cell(context, cells[index], scale)
                    : const SizedBox.shrink(),
              ),
            );
            if (column < columns - 1) {
              tiles.add(const SizedBox(width: gap));
            }
          }
          rowsOfTiles.add(Row(children: tiles));
          if (row < rows - 1) {
            rowsOfTiles.add(const SizedBox(height: gap));
          }
        }

        return Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: rowsOfTiles,
        );
      },
    );
  }

  Widget _cell(BuildContext context, _TimeCell cell, double scale) {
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
              fontSize: 13 * scale,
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

}

/// Four to a row, unless that leaves one time alone on the last row: a stray
/// tile reads as a mistake, so the column count drops until the last row
/// carries at least two.
int _timeColumns(int count) {
  for (final int candidate in <int>[4, 3, 2]) {
    if (count > candidate && count % candidate != 1) {
      return candidate;
    }
  }
  return 4;
}

/// The day from its first free time to its last, with the times in between
/// that are not free. The step is the doctor's own: the smallest gap between
/// two free times, never more than half an hour.
List<_TimeCell> _timelineFor(List<Slot> slots) {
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
    cells.add(_TimeCell(at, free[at.millisecondsSinceEpoch ~/ 60000]));
    at = at.add(Duration(minutes: step));
  }
  return cells;
}

class _TimeCell {
  const _TimeCell(this.time, this.slot);

  final DateTime time;
  final Slot? slot;
}
