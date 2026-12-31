import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../marketplace/models/marketplace.dart';

/// The days a patient can book on, in order.
///
/// Only days that hold at least one free time: an empty day is a card with
/// nothing behind it, so it is not shown at all. The keys are `YYYY-MM-DD`, so
/// sorting them sorts the days.
List<String> daysWithSlots(Map<String, List<Slot>> grouped) {
  final List<String> keys = <String>[
    for (final MapEntry<String, List<Slot>> entry in grouped.entries)
      if (entry.value.isNotEmpty) entry.key,
  ]..sort();
  return keys;
}

/// A day's card: the day it is, and how many free times it holds.
class DayCards extends StatelessWidget {
  const DayCards({
    required this.days,
    required this.grouped,
    required this.selectedDay,
    required this.today,
    required this.locale,
    required this.l10n,
    required this.cardHeight,
    required this.onPick,
    this.fullDays = const <String>{},
    super.key,
  });

  static const int columns = 3;
  static const double defaultCardHeight = 56;
  static const double gap = AppSpacing.sm;

  final List<String> days;
  final Map<String, List<Slot>> grouped;
  final String? selectedDay;
  final DateTime today;
  final String locale;
  final L10n l10n;
  final double cardHeight;
  final ValueChanged<String> onPick;

  /// Days the clinic published and filled: the card stays, and says so instead
  /// of counting hours that are all taken.
  final Set<String> fullDays;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final double cardWidth =
            (constraints.maxWidth - gap * (columns - 1)) / columns;
        final double scale = _textScale(context, cardWidth);
        final List<Widget> rows = <Widget>[];
        for (int start = 0; start < days.length; start += columns) {
          final List<Widget> cells = <Widget>[];
          for (int index = start; index < start + columns; index++) {
            cells.add(
              Expanded(
                child: index < days.length
                    ? _card(context, days[index], scale)
                    : const SizedBox.shrink(),
              ),
            );
            if (index < start + columns - 1) {
              cells.add(const SizedBox(width: gap));
            }
          }
          rows.add(
            SizedBox(
              height: cardHeight,
              child: Row(children: cells),
            ),
          );
          if (start + columns < days.length) {
            rows.add(const SizedBox(height: gap));
          }
        }
        return Column(mainAxisSize: MainAxisSize.min, children: rows);
      },
    );
  }

  /// One text scale for every card, taken from the longest label and the
  /// tallest stack of the three lines. Each card then reads at the same size:
  /// a card that scales its own text leaves the chosen day smaller than its
  /// neighbours.
  double _textScale(BuildContext context, double cardWidth) {
    const TextStyle nameStyle = TextStyle(
      fontSize: 10.5,
      fontWeight: FontWeight.w600,
    );
    const TextStyle dateStyle = TextStyle(
      fontSize: 13,
      fontWeight: FontWeight.w700,
      height: 1.1,
    );
    const TextStyle countStyle = TextStyle(fontSize: 9.5);
    final TextDirection direction = Directionality.of(context);
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    double widest = 0;
    for (final String key in days) {
      final List<Slot> slots = grouped[key] ?? const <Slot>[];
      if (slots.isEmpty) {
        continue;
      }
      final DateTime date = slots.first.startsAt;
      final List<(String, TextStyle)> lines = <(String, TextStyle)>[
        (
          formatWeekdayName(
            date,
            today,
            locale,
            todayLabel: l10n.t('common.today'),
            tomorrowLabel: l10n.t('common.tomorrow'),
          ),
          nameStyle,
        ),
        (formatDayMonth(date, locale), dateStyle),
        (
          slots.length == 1
              ? l10n.t('booking.slotCountOne')
              : l10n.t('booking.slotsCount', <String, Object?>{
                  'count': slots.length,
                }),
          countStyle,
        ),
      ];
      for (final (String text, TextStyle style) in lines) {
        final TextPainter painter = TextPainter(
          text: TextSpan(text: text, style: style),
          textDirection: direction,
          textScaler: scaler,
        )..layout();
        if (painter.width > widest) {
          widest = painter.width;
        }
      }
    }
    if (widest <= 0) {
      return 1;
    }
    final double room = cardWidth - AppSpacing.xs * 2;
    return (room / widest).clamp(0.7, 1.0);
  }

  Widget _card(BuildContext context, String key, double scale) {
    final List<Slot> slots = grouped[key] ?? const <Slot>[];
    final bool selected = key == selectedDay;
    // A day the patient picked can be on the strip with nothing left on it: it
    // is still his day, and the card must draw without a time to read the date
    // from.
    final DateTime date = slots.isEmpty
        ? (DateTime.tryParse(key) ?? DateTime.now())
        : slots.first.startsAt;
    // The chosen day wears the same light teal as the chosen time below it:
    // the brand red is kept for the button that finishes the booking. The teal
    // is light, so the card's words are the app's ink, not white.
    final Color ink = selected ? AppColors.onSecondary : AppColors.text;
    final Color soft = selected
        ? AppColors.onSecondary.withValues(alpha: 0.72)
        : AppColors.muted;

    final Widget face = Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.xs,
        vertical: 3,
      ),
      decoration: BoxDecoration(
        color: selected ? AppColors.secondary : AppColors.background,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(
          color: selected ? AppColors.secondary : AppColors.border,
          width: selected ? 1.6 : 1,
        ),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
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
              fontSize: 10.5 * scale,
              fontWeight: FontWeight.w600,
              color: ink,
            ),
          ),
          const SizedBox(height: 1),
          _line(
            formatDayMonth(date, locale),
            TextStyle(
              fontSize: 13 * scale,
              fontWeight: FontWeight.w700,
              height: 1.1,
              color: ink,
            ),
          ),
          const SizedBox(height: 1),
          _line(
            fullDays.contains(key)
                ? l10n.t('doctors.dayFullShort')
                : slots.length == 1
                ? l10n.t('booking.slotCountOne')
                : l10n.t('booking.slotsCount', <String, Object?>{
                    'count': slots.length,
                  }),
            TextStyle(fontSize: 9.5 * scale, color: soft),
          ),
        ],
      ),
    );

    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(onTap: () => onPick(key), child: face),
    );
  }

  /// One line of a card. The size was measured for the longest label, so a
  /// line is never cut: it only clips if the platform font ignores that.
  Widget _line(String text, TextStyle style) {
    return Text(
      text,
      maxLines: 1,
      textAlign: TextAlign.center,
      overflow: TextOverflow.clip,
      style: style,
    );
  }
}
