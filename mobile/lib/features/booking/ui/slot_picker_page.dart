import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/errors.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/models/appointment.dart';
import '../../auth/ui/phone_verify.dart';
import '../../marketplace/data/marketplace_repository.dart' show Cached;
import '../../marketplace/models/marketplace.dart';
import 'confirm_booking_page.dart';
import 'day_cards.dart';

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
    this.branchOptions = const <Offering>[],
    super.key,
  });

  final Offering offering;

  /// The same service at the other branches the doctor gives it at. More than
  /// one and the screen offers the branch: the hours below are the chosen
  /// branch's hours, so a patient books the place they can get to.
  final List<Offering> branchOptions;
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
  bool _phoneBlocked = false;
  Availability? _availability;
  String? _selectedDay;
  Slot? _selected;

  /// The branch the hours on screen belong to. It starts as the branch the
  /// patient pressed a time in, and moves when they pick another.
  late Offering _offering = widget.offering;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  /// The days the patient already has a visit on. One visit a day is the
  /// clinic's rule, and the API refuses a second one for the day - so the day
  /// is not offered at all, instead of letting them pick a time and be refused
  /// at the end. The appointment being moved is not one of them: it is the one
  /// leaving.
  Future<Set<String>> _daysAlreadyBooked() async {
    final Set<String> booked = <String>{};
    try {
      final Cached<List<Appointment>> answer =
          await AppScope.of(context).appointments.list();
      for (final Appointment appointment in answer.value) {
        if (!appointment.isLive) {
          continue;
        }
        if (appointment.id == widget.rescheduleFor?.id) {
          continue;
        }
        booked.add(_dayKey(appointment.startsAt.toLocal()));
      }
    } catch (_) {
      // The rule is still enforced by the API; a list that will not load must
      // not stop the patient from seeing the times.
    }
    return booked;
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      // The window starts at the day the patient picked on the doctor's page, so
      // that day is in the answer even when it sits past the default two weeks.
      final availability = await AppScope.of(context).marketplace
          .availability(_offering.id, from: _chosenDay());
      final Set<String> booked = await _daysAlreadyBooked();
      if (!mounted) {
        return;
      }
      final allDays = _groupByDay(availability.slots).keys.toList();
      final days = allDays
          .where((String day) => !booked.contains(day))
          .toList(growable: false);
      _hiddenDays = allDays.length - days.length;
      setState(() {
        _availability = availability;
        // The day the patient picked on the doctor's page is the day on screen,
        // even when it has no free time left: swapping it for another day in
        // silence is how a booking landed on a date nobody chose.
        _selectedDay =
            _keepInitialDay &&
                widget.initialDay != null &&
                widget.initialDay!.isNotEmpty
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
        _phoneBlocked = isPhoneUnverified(error);
        _loading = false;
      });
    }
  }

  /// How many days the rule took off the row, so the screen can say why.
  int _hiddenDays = 0;

  /// Whether the day the patient picked on the doctor's page still leads the
  /// screen. It does until they change branch: the other branch may not work
  /// on that day at all, and a day it does not keep is not a day to show.
  bool _keepInitialDay = true;

  /// Another branch of the same service: its own calendar, on the first day it
  /// has, and nothing chosen yet.
  void _switchBranch(Offering offering) {
    if (offering.id == _offering.id) {
      return;
    }
    setState(() {
      _offering = offering;
      _selected = null;
      _keepInitialDay = false;
    });
    _load();
  }

  /// The day the patient picked on the doctor's page, as a date, or null when
  /// the page opened without one.
  DateTime? _chosenDay() {
    final String? day = widget.initialDay;
    if (day == null || day.isEmpty) {
      return null;
    }
    final DateTime? parsed = DateTime.tryParse(day);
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
            // The times take a moment: the screen says so with a spinner and a
            // line. Four pale cards on white read as an empty page, which is
            // what a patient sees for the seconds the request takes.
            ? Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    const SizedBox(
                      width: 26,
                      height: 26,
                      child: CircularProgressIndicator(strokeWidth: 2.4),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      l10n.t('common.loading'),
                      style: const TextStyle(
                        fontSize: 13,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                ),
              )
            : _error != null
            ? (_phoneBlocked
                  ? _phoneBlockedView(l10n)
                  : ErrorView(error: _error!, onRetry: _load))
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

  /// The API will not hand out a slot until the number is confirmed. The screen
  /// says that, and gives the one button that fixes it, instead of a retry that
  /// fails for the same reason every time.
  Widget _phoneBlockedView(L10n l10n) {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: PhoneVerifyBanner(
        message: l10n.t('errors.phoneUnverified'),
        onVerify: () async {
          final bool done = await openPhoneVerification(context);
          if (done && mounted) {
            await _load();
          }
        },
        onRetry: _load,
      ),
    );
  }

  Widget _buildSlots(L10n l10n, bool isReschedule) {
    final availability = _availability;
    if (availability == null || availability.slots.isEmpty) {
      // Two different truths: a week that was never published for this service,
      // and a published week with nothing free in it. Saying "no free times"
      // over the first sends the patient back to retry a calendar that does
      // not exist.
      final bool published = availability?.hasSchedule ?? true;

      return EmptyView(
        title: l10n.t(published ? 'booking.noSlots' : 'booking.noSchedule'),
        body: l10n.t(published ? 'booking.noSlotsBody' : 'booking.noScheduleBody'),
        icon: Icons.event_busy_outlined,
        actionLabel: l10n.t('common.retry'),
        onAction: _load,
      );
    }

    final grouped = _groupByDay(availability.availableSlots);
    // Only the days that actually have a free time: an empty day is a card
    // with nothing behind it, so it is not shown at all.
    // Only the days with a free time, plus the day the patient picked: a full
    // day stays off the strip (the centre asked for that), but the day he chose
    // is never silently swapped for another.
    final Set<String> daySet = <String>{
      ...grouped.keys,
      if (_selectedDay != null) _selectedDay!,
    };
    final days = daySet.toList()..sort();
    // The day's own times, taken and blocked ones included: the API gives each
    // of them a state, and the screen says which is which.
    // The times the API lists for the day, and only those it lists: a slot it
    // calls unavailable is not on the screen at all.
    final Map<String, List<Slot>> everySlot = <String, List<Slot>>{};
    for (final Slot slot in availability.slots) {
      if (slot.status == SlotStatus.unavailable) {
        continue;
      }
      everySlot.putIfAbsent(_dayKey(slot.startsAt), () => <Slot>[]).add(slot);
    }
    final daySlots = everySlot[_selectedDay] ?? const <Slot>[];
    final locale = Localizations.localeOf(context).languageCode;
    final today = DateTime.now();

    final List<_TimeCell> timeline = _timelineFor(daySlots);

    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final int dayRows = (days.length / DayCards.columns).ceil();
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
        final double room =
            constraints.maxHeight -
            padding.vertical -
            headerHeight -
            AppSpacing.lg;

        // The cards keep a compact height and the times take everything that is
        // left, so the page is full without a band of white under the last row.
        double cardsHeight =
            dayRows * DayCards.defaultCardHeight + (dayRows - 1) * rowGap;
        if (timeline.isNotEmpty) {
          final double cardRoom = dayRows * 24.0;
          final double slack = room - cardsHeight;
          if (slack > 0) {
            cardsHeight += slack < cardRoom ? slack : cardRoom;
          } else {
            final double cardGive = dayRows * 8.0;
            cardsHeight += slack > -cardGive ? slack : -cardGive;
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
                    if (_offering.doctorName != null) _offering.doctorName!,
                    l10n.centreName(widget.providerName),
                  ].join(' · '),
                  style: const TextStyle(fontSize: 13, color: AppColors.muted),
                ),
                if (widget.branchOptions.length > 1) ...<Widget>[
                  const SizedBox(height: AppSpacing.sm),
                  _BranchChoice(
                    offerings: widget.branchOptions,
                    chosen: _offering,
                    onPick: _switchBranch,
                  ),
                ],
                if (_hiddenDays > 0) ...<Widget>[
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    l10n.t('booking.dayAlreadyBooked'),
                    style: const TextStyle(fontSize: 12, color: AppColors.muted),
                  ),
                ],
                const SizedBox(height: AppSpacing.lg),
                DayCards(
                  days: days,
                  // The chosen day carries an entry even when it has no time
                  // left, so its card can say so.
                  grouped: <String, List<Slot>>{
                    ...grouped,
                    if (_selectedDay != null && !grouped.containsKey(_selectedDay))
                      _selectedDay!: const <Slot>[],
                  },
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
                if (timeline.isEmpty)
                  // A day with nothing free says so, instead of leaving the
                  // space under the cards blank.
                  Padding(
                    padding: const EdgeInsets.symmetric(
                      vertical: AppSpacing.xl,
                    ),
                    child: Column(
                      children: <Widget>[
                        const Icon(
                          Icons.event_busy_outlined,
                          size: 28,
                          color: AppColors.muted,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        Text(
                          l10n.t('booking.noFreeTime'),
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 13,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
                    ),
                  )
                else
                  _TimeGrid(
                    cells: timeline,
                    locale: locale,
                    selectedId: _selected?.id,
                    onPick: (Slot slot) => setState(() => _selected = slot),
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
            offering: _offering,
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
        SnackBar(content: Text(l10n.t('appointments.rescheduleRequested'))),
      );
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      // The API answers with a reason code; the screen says the sentence a
      // patient reads, the same way every other refusal in the app does.
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(describeFailure(context, error))),
      );
    }
  }
}

/// The days, as cards three to a row. Each card carries the weekday, the date
/// and how many times are free that day; the chosen one is filled in the app's
/// colour and a day with nothing free is grey and out of reach. Cards are one
/// width so the row reads as a grid, and they wrap instead of scrolling
/// sideways.
/// One day's times, laid out as a grid that fills the height it is given. A
/// free time is a filled tile in the app's colour; a time inside the doctor's
/// day that is not free is grey, and there is nothing to press.
class _TimeGrid extends StatelessWidget {
  const _TimeGrid({
    required this.cells,
    required this.locale,
    required this.selectedId,
    required this.onPick,
  });

  final List<_TimeCell> cells;
  final String locale;
  final String? selectedId;
  final ValueChanged<Slot> onPick;

  /// Four to a row, and each tile nearly square: a time is a word, not a bar.
  /// A short tile keeps a whole day on one screen instead of stretching six
  /// times down the page.
  static const int columns = 4;
  static const double gap = AppSpacing.sm;

  @override
  Widget build(BuildContext context) {
    if (cells.isEmpty) {
      return const SizedBox.shrink();
    }
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final int count = cells.length;
        final int rows = (count / columns).ceil();
        final double width =
            (constraints.maxWidth - gap * (columns - 1)) / columns;
        // Square: four to a row, and a time reads as a tile rather than a bar.
        final double height = width.clamp(38.0, 96.0);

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
                    ? _cell(context, cells[index], height)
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

        return Column(mainAxisSize: MainAxisSize.min, children: rowsOfTiles);
      },
    );
  }

  /// A time in one of four states: a free one wears the centre's peach tint, a
  /// booked one a grey tile with a lock, a held one the amber of something that
  /// may come back with an hourglass, and the time the patient chose the light
  /// teal with a check. The brand colour belongs to the page's button, so a
  /// chosen time is never the same red as the button that takes them on.
  ///
  /// A busy time is never marked by a paler grey alone: the shade carries the
  /// difference at a glance and the mark carries it for a patient who cannot
  /// tell the shades apart.
  ///
  /// The teal is light, so everything written on it is the app's ink; white on
  /// it would be unreadable.
  ///
  /// The chosen tile does not grow: the time gets a little smaller and rises to
  /// the top of the tile, and the check comes in under it. Both move, so the
  /// change is seen rather than just found.
  Widget _cell(BuildContext context, _TimeCell cell, double tileHeight) {
    final Slot? slot = cell.slot;
    final bool open = slot?.isAvailable ?? false;
    final bool selected = open && slot!.id == selectedId;
    // A time somebody is holding this minute is not the same as a visit that is
    // already booked: one may come back, the other will not. The two are told
    // apart by colour and by a mark, never by colour alone.
    final bool held = !open && (slot?.reason ?? '') == 'held';
    final bool booked = !open && !held;
    final double timeSize = (tileHeight * 0.28).clamp(11.0, 13.5);
    const Duration move = Duration(milliseconds: 170);

    final Widget face = AnimatedContainer(
      duration: move,
      curve: Curves.easeOut,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: held
            ? AppColors.cautionSoft
            : booked
            ? AppColors.surfaceAlt
            : selected
            ? AppColors.secondary
            : AppColors.peachSoft,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(
          color: held
              ? AppColors.cautionBorder
              : booked
              ? AppColors.border
              : selected
              ? AppColors.secondary
              : AppColors.peach,
          width: selected ? 1.6 : 1,
        ),
      ),
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              // The animated style replaces the inherited one, so it starts
              // from it: the app's own font carries the Arabic digits, and a
              // bare style would draw empty boxes instead.
              AnimatedDefaultTextStyle(
                duration: move,
                curve: Curves.easeOut,
                style: DefaultTextStyle.of(context).style.merge(
                  TextStyle(
                    fontSize: selected ? timeSize * 0.86 : timeSize,
                    fontWeight: open ? FontWeight.w600 : FontWeight.w500,
                    // A busy time is read, not guessed at: the ink is dark
                    // enough to read in daylight, and the tile says why it is
                    // busy with a mark of its own rather than a paler grey.
                    color: held
                        ? AppColors.caution
                        : booked
                        ? AppColors.mutedStrong
                        : selected
                        ? AppColors.onSecondary
                        : AppColors.text,
                    height: 1.1,
                  ),
                ),
                child: Text(formatTime(cell.time, locale)),
              ),
              // The check takes its room as it arrives, which is what lifts the
              // time to the top of the tile.
              ClipRect(
                child: AnimatedAlign(
                  duration: move,
                  curve: Curves.easeOut,
                  alignment: Alignment.topCenter,
                  // The room under the time carries the state: a check for the
                  // time the patient chose, a lock for a visit already booked,
                  // an hourglass for a time somebody is holding. A shape is
                  // read where a shade is not, by every eye and in the sun.
                  heightFactor: selected || booked || held ? 1 : 0,
                  child: AnimatedOpacity(
                    duration: move,
                    opacity: selected || booked || held ? 1 : 0,
                    child: Icon(
                      selected
                          ? Icons.check_rounded
                          : held
                          ? Icons.hourglass_empty_rounded
                          : Icons.lock_outline_rounded,
                      size: 14,
                      color: selected
                          ? AppColors.onSecondary
                          : held
                          ? AppColors.caution
                          : AppColors.mutedStrong,
                    ),
                  ),
                ),
              ),
            ],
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
      child: GestureDetector(onTap: () => onPick(slot!), child: face),
    );
  }
}

/// The day's times in the order the clock puts them, and nothing else: a free
/// time, a taken one and the one the patient chose all sit where their hour
/// belongs, so the grid never gathers one state on one side of the page.
///
/// It never invents a time the API did not send either: a gap in the doctor's
/// day is a gap, not a grey tile that pretends somebody booked it. When the API
/// starts sending the times that are taken, they land in their own place in the
/// same order, grey and out of reach.
List<_TimeCell> _timelineFor(List<Slot> slots) {
  final List<Slot> sorted = <Slot>[...slots]
    ..sort((Slot a, Slot b) => a.startsAt.compareTo(b.startsAt));
  return <_TimeCell>[
    for (final Slot slot in sorted) _TimeCell(slot.startsAt, slot),
  ];
}

class _TimeCell {
  const _TimeCell(this.time, this.slot);

  final DateTime time;
  final Slot? slot;
}

/// The branches a service is given at, as pills above the hours: the one the
/// patient came in on is chosen, and picking another asks for that branch's
/// calendar.
class _BranchChoice extends StatelessWidget {
  const _BranchChoice({
    required this.offerings,
    required this.chosen,
    required this.onPick,
  });

  final List<Offering> offerings;
  final Offering chosen;
  final ValueChanged<Offering> onPick;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 34,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.zero,
        children: <Widget>[
          for (final Offering offering in offerings) ...<Widget>[
            if (offering.id != offerings.first.id) const SizedBox(width: 6),
            _BranchPill(
              label: (offering.branchName ?? '').trim(),
              selected: offering.id == chosen.id,
              onTap: () => onPick(offering),
            ),
          ],
        ],
      ),
    );
  }
}

class _BranchPill extends StatelessWidget {
  const _BranchPill({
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
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.pill),
            border: Border.all(
              color: selected ? AppColors.primary : AppColors.border,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 11.5,
              fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
              color: selected ? Colors.white : AppColors.text,
            ),
          ),
        ),
      ),
    );
  }
}
