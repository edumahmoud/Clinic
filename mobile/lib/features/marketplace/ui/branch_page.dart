import 'package:flutter/material.dart';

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

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    final List<Widget> rows = _rows(l10n);

    // A clinic that has not told us its hours has not told us anything: no card
    // rather than an empty frame with a title over nothing.
    if (rows.isEmpty) {
      return const SizedBox.shrink();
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
          ...rows,
        ],
      ),
    );
  }

  /// The week as rows: the normalised one when the API sends it, the flat one
  /// when it does not, and a single line when neither is there.
  ///
  /// A day nobody wrote is not a row. An unset day restricts nothing - the
  /// branch may well be open - so printing it as a blank line, or as shut, would
  /// tell a patient something the clinic never said. When the week is only
  /// partly written, one quiet line under the rows says the unlisted days are
  /// by availability, which is the honest version of the same fact.
  List<Widget> _rows(L10n l10n) {
    final Map<String, BranchDay>? normalised = days;

    if (normalised != null && normalised.isNotEmpty) {
      final List<String> written = <String>[
        for (final String day in _order)
          if (normalised[day] != null && !normalised[day]!.notSaid) day,
      ];

      return <Widget>[
        for (final String day in written) _dayRow(l10n, day),
        if (written.isNotEmpty && written.length < _order.length)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              l10n.t('branch.hoursByAvailability'),
              style: const TextStyle(fontSize: 12, color: AppColors.subtle),
            ),
          ),
      ];
    }

    final Map<String, String>? flat = week;

    if (flat != null && flat.isNotEmpty) {
      return <Widget>[
        for (final String day in _order)
          if (flat.containsKey(day)) _flatRow(l10n, day, flat[day]!),
      ];
    }

    final String line = (hours ?? '').trim();

    return <Widget>[
      Text(
        line.isEmpty ? l10n.t('branch.empty') : line,
        style: const TextStyle(fontSize: 13, color: AppColors.text),
      ),
    ];
  }

  /// One day, in the normalised week.
  ///
  /// Three states on one row: shut, open with every window it keeps (a midday
  /// break makes two), and not written down at all, which is a dash because
  /// unknown is not the same answer as shut.
  Widget _dayRow(L10n l10n, String day) {
    final BranchDay? entry = days?[day];

    if (entry == null || entry.notSaid) {
      return _line(l10n, day, l10n.t('branch.empty'), subtle: true);
    }

    if (entry.closed) {
      return _line(l10n, day, l10n.t('branch.closed'), subtle: true);
    }

    return _line(l10n, day, entry.windows.join(' · '));
  }

  /// One day, in the flat week: the shape the API sent before the normalised
  /// one, kept so a deployment without it still draws.
  Widget _flatRow(L10n l10n, String day, String flat) {
    final String text = flat.trim();
    return _line(
      l10n,
      day,
      text.isEmpty ? l10n.t('branch.closed') : text,
      subtle: text.isEmpty,
    );
  }

  Widget _line(L10n l10n, String day, String text, {bool subtle = false}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      // The day keeps its own width and the hours take the rest, so two windows
      // still sit on one line and four wrap onto a second rather than being
      // truncated or shrunk.
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            l10n.t('day.$day'),
            style: const TextStyle(fontSize: 13, color: AppColors.muted),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Directionality(
              textDirection: TextDirection.ltr,
              child: Text(
                text,
                textAlign: TextAlign.end,
                softWrap: true,
                style: TextStyle(
                  fontSize: 13,
                  color: subtle ? AppColors.subtle : AppColors.text,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
