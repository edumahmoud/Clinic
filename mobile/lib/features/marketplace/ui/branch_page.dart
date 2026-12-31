import 'package:flutter/material.dart';

import '../../../core/clock.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/theme/app_theme.dart';
import '../models/marketplace.dart';

/// One branch of the centre: where it is, how to ring it, and when it works.
///
/// Nothing is fetched here. The branches route is refused for a patient token
/// (403: it sits inside the centre's own membership group), and every offering
/// already carries its branch with the address, the phone and the week. A field
/// the data does not have is shown as «—», never as an empty line.
class BranchPage extends StatelessWidget {
  const BranchPage({
    required this.providerName,
    required this.name,
    this.address,
    this.phone,
    this.hours,
    this.week,
    this.days,
    this.latitude,
    this.longitude,
    super.key,
  });

  final String providerName;
  final String name;
  final String? address;
  final String? phone;
  final String? hours;

  /// The pin the centre set for this branch, when it has one: it is what the
  /// directions button hands to the phone's maps app.
  final double? latitude;
  final double? longitude;

  /// The week as the API sends it: a day code to its hours. A day named with
  /// nothing is closed.
  final Map<String, String>? week;

  /// The same week in the normalised shape: every day named, with whether the
  /// clinic shut it and the windows it is open. A day with a midday break has
  /// two windows, and both are printed.
  final Map<String, BranchDay>? days;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('clinics.branch'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: <Widget>[
            Text(
              name,
              style: const TextStyle(
                fontSize: 18,
                fontWeight: FontWeight.w700,
                color: AppColors.text,
              ),
            ),
            const SizedBox(height: AppSpacing.xs),
            Text(
              providerName,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
            const SizedBox(height: AppSpacing.lg),
            _Field(
              icon: Icons.place_outlined,
              label: l10n.t('branch.address'),
              value: address,
            ),
            _Field(
              icon: Icons.call_outlined,
              label: l10n.t('branch.phone'),
              value: phone,
              latin: true,
            ),
            _Hours(hours: hours, week: week, days: days),
            if (latitude != null && longitude != null) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              FilledButton.icon(
                onPressed: () =>
                    openDirections(latitude!, longitude!, label: name),
                icon: const Icon(Icons.directions_rounded, size: 18),
                label: Text(l10n.t('branches.directions')),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// One line of the branch: its label, and the fact or a dash.
class _Field extends StatelessWidget {
  const _Field({
    required this.icon,
    required this.label,
    required this.value,
    this.latin = false,
  });

  final IconData icon;
  final String label;
  final String? value;
  final bool latin;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final String text = (value ?? '').trim();
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(icon, size: 18, color: AppColors.muted),
          const SizedBox(width: AppSpacing.sm),
          SizedBox(
            width: 84,
            child: Text(
              label,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Directionality(
              // A number and an address are Latin runs: left to right even on
              // an Arabic row, or the plus sign jumps to the end.
              textDirection: latin
                  ? TextDirection.ltr
                  : Directionality.of(context),
              child: Text(
                text.isEmpty ? l10n.t('branch.empty') : text,
                style: TextStyle(
                  fontSize: 14,
                  color: text.isEmpty ? AppColors.subtle : AppColors.text,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// The week as the branch states it, or a dash when the data carries none.
/// The branch's week as a table: a day column and an hours column, one row a
/// day, the day it is today marked, and a day the clinic shut written as shut
/// rather than dropped from the list.
///
/// The hours arrive as "09:00-23:00" - the clinic's own clock, written in the
/// 24-hour form the console keeps. A patient reads twelve hours with ص/م, the
/// same as every other time in the app, so each window goes through the same
/// formatter the appointment times go through.
class _Hours extends StatelessWidget {
  const _Hours({required this.hours, required this.week, this.days});

  final String? hours;
  final Map<String, String>? week;
  final Map<String, BranchDay>? days;

  /// The API's day codes, in the order a week is read here.
  static const List<String> _order = <String>[
    'sat',
    'sun',
    'mon',
    'tue',
    'wed',
    'thu',
    'fri',
  ];

  /// The API's code for the day it is now, in the phone's own zone.
  static String get _todayCode {
    const Map<int, String> byWeekday = <int, String>{
      DateTime.monday: 'mon',
      DateTime.tuesday: 'tue',
      DateTime.wednesday: 'wed',
      DateTime.thursday: 'thu',
      DateTime.friday: 'fri',
      DateTime.saturday: 'sat',
      DateTime.sunday: 'sun',
    };
    // The app's own clock, not the machine's: a golden image photographed with
    // "today" read straight from DateTime.now() moves its marked row at midnight
    // and the image stops matching the code that drew it.
    return byWeekday[appNow().weekday] ?? '';
  }

  @override
  Widget build(BuildContext context) {
    final L10n l10n = L10n.of(context);
    final String locale = Localizations.localeOf(context).languageCode;
    final List<_HoursRow> rows = _rows(l10n, locale);

    // A clinic that has not told us its hours has not told us anything: no card
    // rather than an empty frame with a title over nothing.
    if (rows.isEmpty) {
      return const SizedBox.shrink();
    }

    final String today = _todayCode;
    final bool someUnsaid = rows.length < _order.length;

    // One line with no day to name it: the centre wrote its week as a single
    // string, so there is no column to align and nothing to mark.
    if (rows.length == 1 && rows.first.day.isEmpty) {
      return Container(
        padding: const EdgeInsets.all(AppSpacing.md),
        decoration: BoxDecoration(
          color: AppColors.surfaceAlt,
          borderRadius: BorderRadius.circular(AppRadius.field),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(
              l10n.t('branch.hours'),
              style: const TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppColors.text,
              ),
            ),
            const SizedBox(height: AppSpacing.sm),
            Text(
              rows.first.hours,
              style: TextStyle(
                fontSize: 13,
                color: rows.first.subtle ? AppColors.subtle : AppColors.text,
              ),
            ),
          ],
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.field),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            l10n.t('branch.hours'),
            style: const TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppColors.text,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Table(
            columnWidths: const <int, TableColumnWidth>{
              0: FixedColumnWidth(92),
              1: FlexColumnWidth(),
            },
            defaultVerticalAlignment: TableCellVerticalAlignment.middle,
            children: <TableRow>[
              for (final _HoursRow row in rows)
                TableRow(
                  decoration: row.day == today
                      ? BoxDecoration(
                          color: AppColors.primary.withValues(alpha: 0.08),
                          borderRadius: BorderRadius.circular(6),
                        )
                      : null,
                  children: <Widget>[
                    Padding(
                      padding: const EdgeInsets.symmetric(
                        vertical: 7,
                        horizontal: 6,
                      ),
                      child: Text(
                        l10n.t('day.${row.day}'),
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: row.day == today
                              ? FontWeight.w700
                              : FontWeight.w500,
                          color: row.day == today
                              ? AppColors.primary
                              : AppColors.text,
                        ),
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.symmetric(
                        vertical: 7,
                        horizontal: 6,
                      ),
                      // The window reads start then end in the app's own
                      // direction. Forcing the cell left-to-right put the
                      // closing hour where an Arabic reader starts: a Saturday
                      // kept 09:00 to 23:00 read «١١:٠٠ م – ٩:٠٠ ص». Each end is
                      // still its own isolated run (formatClock), so the clock
                      // itself never reorders; only the pair follows the text.
                      child: Text(
                        row.hours,
                        textAlign: TextAlign.start,
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: row.day == today
                              ? FontWeight.w600
                              : FontWeight.w400,
                          color: row.subtle
                              ? AppColors.subtle
                              : AppColors.text,
                        ),
                      ),
                    ),
                  ],
                ),
            ],
          ),
          if (someUnsaid)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                l10n.t('branch.hoursByAvailability'),
                style: const TextStyle(fontSize: 12, color: AppColors.subtle),
              ),
            ),
        ],
      ),
    );
  }

  /// The rows the table draws: the normalised week when the API sends it, the
  /// flat one when it does not, and a single line when neither is there.
  ///
  /// A day the clinic shut is a row that says so. A day nobody wrote is not a
  /// row at all - an unset day restricts nothing, and printing it as shut would
  /// tell a patient something the clinic never said - and one quiet line under
  /// the table says the unlisted days are by availability.
  List<_HoursRow> _rows(L10n l10n, String locale) {
    final Map<String, BranchDay>? normalised = days;

    if (normalised != null && normalised.isNotEmpty) {
      return <_HoursRow>[
        for (final String day in _order)
          if (normalised[day] != null && !normalised[day]!.notSaid)
            _HoursRow(
              day: day,
              hours: normalised[day]!.closed
                  ? l10n.t('branch.closed')
                  : normalised[day]!.windows
                        .map((String window) => formatWindow(window, locale))
                        .join(' · '),
              subtle: normalised[day]!.closed,
            ),
      ];
    }

    final Map<String, String>? flat = week;

    if (flat != null && flat.isNotEmpty) {
      return <_HoursRow>[
        for (final String day in _order)
          if ((flat[day] ?? '').trim().isNotEmpty)
            _HoursRow(
              day: day,
              hours: formatWindow(flat[day]!.trim(), locale),
            ),
      ];
    }

    final String line = (hours ?? '').trim();

    return <_HoursRow>[
      _HoursRow(
        day: '',
        hours: line.isEmpty ? l10n.t('branch.empty') : formatWindow(line, locale),
        subtle: line.isEmpty,
      ),
    ];
  }
}

/// One row of the week: the day's code and the hours it keeps.
class _HoursRow {
  const _HoursRow({
    required this.day,
    required this.hours,
    this.subtle = false,
  });

  final String day;
  final String hours;
  final bool subtle;
}
