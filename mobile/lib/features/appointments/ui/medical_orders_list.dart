import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/text.dart';
import '../../../core/theme/app_theme.dart';
import '../models/appointment.dart';

/// What the doctor ordered for a visit, as a list a patient can read.
///
/// The type is the API's own (`lab`, `imaging`, `procedure`), the state is the
/// centre's, and a title or a note that is really an internal reference is not
/// shown at all.
class MedicalOrdersList extends StatelessWidget {
  const MedicalOrdersList({required this.orders, this.dense = false, super.key});

  final List<MedicalOrder> orders;

  /// In the appointment's own card the rows sit close together; on the record's
  /// page they are tiles.
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).toString();
    final shown = orders
        .where(
          (MedicalOrder order) =>
              (order.title.isNotEmpty || (order.notes ?? '').isNotEmpty),
        )
        .toList(growable: false);

    if (shown.isEmpty) {
      return Text(
        l10n.t('record.ordersEmpty'),
        style: const TextStyle(
          fontSize: 13,
          color: AppColors.muted,
          height: 1.5,
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        for (final MedicalOrder order in shown)
          Padding(
            padding: EdgeInsets.only(bottom: dense ? AppSpacing.sm : AppSpacing.md),
            child: _OrderTile(order: order, locale: locale),
          ),
      ],
    );
  }
}

class _OrderTile extends StatelessWidget {
  const _OrderTile({required this.order, required this.locale});

  final MedicalOrder order;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final IconData icon = switch (order.type) {
      'lab' => Icons.science_outlined,
      'imaging' => Icons.medical_information_outlined,
      'procedure' => Icons.healing_outlined,
      _ => Icons.assignment_outlined,
    };
    final String type = _known(l10n, 'record.orderType.${order.type}', order.type);
    final String status = _known(
      l10n,
      'record.orderStatus.${order.status}',
      order.status,
    );
    final bool done = order.status == 'completed';
    final bool dropped = order.status == 'cancelled';
    final String? note = patientNote(order.notes);
    final DateTime? when = order.completedAt ?? order.createdAt;

    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Icon(
                icon,
                size: 18,
                color: dropped ? AppColors.subtle : AppColors.primary,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  order.title.isEmpty ? type : order.title,
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w600,
                    color: dropped ? AppColors.muted : AppColors.text,
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              _StatusPill(label: status, done: done, dropped: dropped),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            <String>[
              type,
              if (when != null) formatDay(when.toLocal(), locale),
            ].join(' · '),
            style: const TextStyle(fontSize: 11.5, color: AppColors.muted),
          ),
          if (note != null) ...<Widget>[
            const SizedBox(height: AppSpacing.xs),
            Text(
              note,
              style: const TextStyle(fontSize: 12.5, height: 1.5),
            ),
          ],
        ],
      ),
    );
  }

  /// The app's own word for a code it knows, and the code's own words when it
  /// does not: a missing translation never leaves a key on screen.
  String _known(L10n l10n, String key, String code) {
    final String text = l10n.t(key);
    if (text != key) {
      return text;
    }
    final String bare = code.replaceAll('_', ' ');
    return bare.isEmpty ? '—' : bare;
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({
    required this.label,
    required this.done,
    required this.dropped,
  });

  final String label;
  final bool done;
  final bool dropped;

  @override
  Widget build(BuildContext context) {
    final Color background = dropped
        ? AppColors.surfaceAlt
        : done
        ? AppColors.primarySoft
        : AppColors.cautionSoft;
    final Color foreground = dropped
        ? AppColors.muted
        : done
        ? AppColors.tealDark
        : AppColors.caution;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w600,
          color: foreground,
        ),
      ),
    );
  }
}
