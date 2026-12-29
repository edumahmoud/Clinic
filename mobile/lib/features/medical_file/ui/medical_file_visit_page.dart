import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/models/prescription.dart';
import '../data/medical_file.dart';

/// One visit of the patient's file, on a page of its own.
///
/// The list on «ملفي الطبي» is a summary; this is the visit itself: who saw
/// them and when, what was written, what was prescribed, and the files that
/// came with it. Everything here comes from the same `GET /me/medical-file`
/// answer the list is built from - nothing is asked for a second time, and
/// nothing is written that the doctor did not write.
class MedicalFileVisitPage extends StatelessWidget {
  const MedicalFileVisitPage({super.key, required this.visit});

  final MedicalFileVisit visit;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final note = visit.currentNote;
    final statusKey = 'status.${visit.status}';
    final spoken = visit.status.isEmpty ? '' : l10n.t(statusKey);
    final statusLabel = spoken == statusKey ? '' : spoken;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('medicalFile.visitDetails'))),
      body: SafeArea(
        bottom: false,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.md,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        (visit.doctorName ?? '').trim().isEmpty
                            ? l10n.t('record.visit')
                            : visit.doctorName!,
                        style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      if (visit.startsAt != null) ...<Widget>[
                        const SizedBox(height: 2),
                        Text(
                          formatDayTime(visit.startsAt!, locale),
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                if (statusLabel.isNotEmpty)
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 3,
                    ),
                    decoration: BoxDecoration(
                      color: AppColors.surfaceAlt,
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      statusLabel,
                      style: const TextStyle(
                        fontSize: 11,
                        color: AppColors.muted,
                      ),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: AppSpacing.lg),
            _Section(
              title: l10n.t('record.section'),
              children: <Widget>[
                if (visit.hasNote) ...<Widget>[
                  if ((note?.diagnosis ?? '').trim().isNotEmpty)
                    _Row(
                      label: l10n.t('record.diagnosis'),
                      value: note!.diagnosis!.trim(),
                    ),
                  if ((note?.notes ?? '').trim().isNotEmpty)
                    _Row(
                      label: l10n.t('record.notes'),
                      value: note!.notes!.trim(),
                    ),
                ] else
                  Text(
                    l10n.t('medicalFile.noNote'),
                    style: const TextStyle(fontSize: 13, color: AppColors.muted),
                  ),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            _Section(
              title: l10n.t('record.prescription'),
              children: <Widget>[
                if (visit.prescriptions.isEmpty)
                  Text(
                    l10n.t('record.prescriptionEmpty'),
                    style: const TextStyle(fontSize: 13, color: AppColors.muted),
                  ),
                for (final Prescription script in visit.prescriptions) ...<Widget>[
                  _PrescriptionTable(script: script),
                  const SizedBox(height: AppSpacing.sm),
                ],
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            _Section(
              title: l10n.t('record.attachments'),
              children: <Widget>[
                if (visit.attachments.isEmpty)
                  Text(
                    l10n.t('medicalFile.noAttachments'),
                    style: const TextStyle(fontSize: 13, color: AppColors.muted),
                  ),
                for (final MedicalRecordAttachment file in visit.attachments)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 4),
                    child: Row(
                      children: <Widget>[
                        const Icon(
                          Icons.attach_file,
                          size: 15,
                          color: AppColors.muted,
                        ),
                        const SizedBox(width: 4),
                        Expanded(
                          child: Text(
                            file.filename,
                            style: const TextStyle(fontSize: 13),
                          ),
                        ),
                        Text(
                          l10n.t(file.kindKey),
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
          ],
        ),
      ),
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            title,
            style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: AppSpacing.sm),
          ...children,
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SizedBox(
            width: 96,
            child: Text(
              label,
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(fontSize: 13, height: 1.4),
            ),
          ),
        ],
      ),
    );
  }
}

/// One prescription: a header row, then a line per drug.
class _PrescriptionTable extends StatelessWidget {
  const _PrescriptionTable({required this.script});

  final Prescription script;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        if ((script.doctorName ?? '').trim().isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Text(
              script.doctorName!.trim(),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ),
        Container(
          padding: const EdgeInsets.symmetric(vertical: 6),
          decoration: const BoxDecoration(
            border: Border(
              bottom: BorderSide(color: AppColors.border),
            ),
          ),
          child: Row(
            children: <Widget>[
              Expanded(
                flex: 4,
                child: Text(
                  l10n.t('medicalFile.drug'),
                  style: const TextStyle(fontSize: 11, color: AppColors.muted),
                ),
              ),
              Expanded(
                child: Text(
                  l10n.t('medicalFile.dose'),
                  style: const TextStyle(fontSize: 11, color: AppColors.muted),
                ),
              ),
              Expanded(
                child: Text(
                  l10n.t('medicalFile.frequency'),
                  style: const TextStyle(fontSize: 11, color: AppColors.muted),
                ),
              ),
              Expanded(
                child: Text(
                  l10n.t('medicalFile.duration'),
                  style: const TextStyle(fontSize: 11, color: AppColors.muted),
                ),
              ),
            ],
          ),
        ),
        for (final PrescriptionLine line in script.lines)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Expanded(
                      flex: 4,
                      child: Text(
                        line.drugName,
                        style: const TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                    Expanded(
                      child: Text(
                        (line.dose ?? '—').trim(),
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    Expanded(
                      child: Text(
                        (line.frequency ?? '—').trim(),
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    Expanded(
                      child: Text(
                        (line.duration ?? '—').trim(),
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                  ],
                ),
                if ((line.instructions ?? '').trim().isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 2),
                    child: Text(
                      line.instructions!.trim(),
                      style: const TextStyle(
                        fontSize: 11,
                        color: AppColors.muted,
                      ),
                    ),
                  ),
              ],
            ),
          ),
        if (script.lines.isEmpty)
          Text(
            l10n.t('record.prescriptionEmpty'),
            style: const TextStyle(fontSize: 13, color: AppColors.muted),
          ),
        if ((script.instructions ?? '').trim().isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              script.instructions!.trim(),
              style: const TextStyle(fontSize: 12, height: 1.4),
            ),
          ),
      ],
    );
  }
}
