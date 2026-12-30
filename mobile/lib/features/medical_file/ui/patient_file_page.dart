import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/models/prescription.dart';
import '../data/medical_file.dart';
import 'attachment_viewer.dart';
import '../data/patient_file_repository.dart';
import 'patient_file_edit_page.dart';

/// The patient's medical file: who they are medically, and every visit behind it.
///
/// One page rather than two, because that is how a patient and a dentist both
/// think about it: the four facts that change what can be done, then the visits
/// that recorded what was done. Reading only - the app never writes a note.
///
/// The visits come from `GET /me/medical-file`, which answers the whole file in
/// one call. A visit the doctor has not written up yet still belongs here: the
/// prescription it produced is often the only thing the patient came away with,
/// and hiding the visit because its note is empty hid the prescription too.
class PatientFilePage extends StatefulWidget {
  const PatientFilePage({super.key});

  @override
  State<PatientFilePage> createState() => _PatientFilePageState();
}

class _PatientFilePageState extends State<PatientFilePage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  MedicalFile? _file;
  // Which visit is open. The newest is open on arrival, and only one is open at a
  // time: a row that opens in place, the way the console's records read.
  int _openVisit = 0;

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
    final repository = PatientFileRepository(
      appointments: scope.appointments,
      marketplace: scope.marketplace,
      locale: Localizations.localeOf(context).languageCode,
    );
    try {
      final file = await repository.file();
      if (!mounted) {
        return;
      }
      setState(() {
        _file = file;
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

  /// Opens the patient's own answers, and draws what the API stored on return.
  Future<void> _edit() async {
    final saved = await Navigator.of(context).push<PatientProfile>(
      MaterialPageRoute<PatientProfile>(
        builder: (_) => PatientFileEditPage(profile: _profileForEdit()),
      ),
    );
    if (saved == null || !mounted) {
      return;
    }
    setState(() {
      _file = MedicalFile(
        profile: MedicalProfile(
          bloodType: saved.bloodType,
          allergies: saved.allergies,
          medications: saved.medications,
          chronicConditions: saved.chronicConditions,
          emergencyContactName: saved.emergencyContactName,
          emergencyContactPhone: saved.emergencyContactPhone,
        ),
        visits: _file?.visits ?? const <MedicalFileVisit>[],
      );
    });
  }

  /// The edit screen speaks the older shape; the file answers the newer one.
  PatientProfile? _profileForEdit() {
    final profile = _file?.profile;
    if (profile == null) {
      return null;
    }
    return PatientProfile(
      bloodType: profile.bloodType,
      allergies: profile.allergies,
      medications: profile.medications,
      chronicConditions: profile.chronicConditions,
      emergencyContactName: profile.emergencyContactName,
      emergencyContactPhone: profile.emergencyContactPhone,
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final file = _file;
    final profile = file?.profile;
    final visits = file?.visits ?? const <MedicalFileVisit>[];
    final hasProfile = profile != null && !profile.isEmpty;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.t('medicalFile.title')),
        actions: <Widget>[
          IconButton(
            tooltip: l10n.t('medicalFile.edit'),
            icon: const Icon(Icons.edit_outlined),
            onPressed: _loading || _error != null ? null : _edit,
          ),
        ],
      ),
      body: SafeArea(
        bottom: false,
        child: _loading
            ? const LoadingView(rows: 4)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : !hasProfile && visits.isEmpty
            ? EmptyView(
                title: l10n.t('medicalFile.empty'),
                body: l10n.t('medicalFile.emptyBody'),
                icon: Icons.folder_open_rounded,
                actionLabel: l10n.t('medicalFile.editTitle'),
                onAction: _edit,
              )
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxxl,
                  ),
                  children: <Widget>[
                    if (hasProfile) ...<Widget>[
                      _ProfileCard(profile: profile),
                      const SizedBox(height: AppSpacing.lg),
                    ],
                    if (visits.isNotEmpty) ...<Widget>[
                      Text(
                        l10n.t('medicalFile.visits'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      for (int i = 0; i < visits.length; i += 1)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: _VisitCard(
                            visit: visits[i],
                            locale: locale,
                            open: _openVisit == i,
                            onToggle: () => setState(
                              () => _openVisit = _openVisit == i ? -1 : i,
                            ),
                          ),
                        ),
                    ],
                  ],
                ),
              ),
      ),
    );
  }
}

/// The four facts, each drawn only when it has something in it.
class _ProfileCard extends StatelessWidget {
  const _ProfileCard({required this.profile});

  final MedicalProfile profile;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final rows = <Widget>[];

    void add(String label, String value) {
      if (value.trim().isEmpty) {
        return;
      }
      rows.add(
        Padding(
          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              SizedBox(
                width: 120,
                child: Text(
                  label,
                  style: const TextStyle(fontSize: 13, color: AppColors.muted),
                ),
              ),
              Expanded(
                child: Text(
                  value,
                  style: const TextStyle(fontSize: 14, height: 1.4),
                ),
              ),
            ],
          ),
        ),
      );
    }

    add(l10n.t('medicalFile.bloodType'), profile.bloodType ?? '');
    add(l10n.t('medicalFile.allergies'), profile.allergies.join('، '));
    add(l10n.t('medicalFile.medications'), profile.medications.join('، '));
    add(
      l10n.t('medicalFile.chronic'),
      profile.chronicConditions.join('، '),
    );

    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            l10n.t('medicalFile.profile'),
            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: AppSpacing.sm),
          ...rows,
        ],
      ),
    );
  }
}

/// One visit on the file: who, when, what was written, what was prescribed.
///
/// Everything a visit carries is drawn here, so the patient does not have to
/// open a second page to learn what they were given. A visit with no note says
/// so in one line and still shows its prescription.
/// One visit: a row that opens.
///
/// Closed it says who saw the patient, when, and what state the visit is in; open
/// it holds the note, the prescription and the files. One row is open at a time,
/// the newest on arrival, so a file with ten visits is a list rather than ten
/// documents (owner, 2026-12-30).
class _VisitCard extends StatelessWidget {
  const _VisitCard({
    required this.visit,
    required this.locale,
    required this.open,
    required this.onToggle,
  });

  final MedicalFileVisit visit;
  final String locale;
  final bool open;
  final VoidCallback onToggle;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final note = visit.currentNote;
    // A status the strings do not name is left off rather than printed as a key.
    final statusKey = 'status.${visit.status}';
    final spoken = visit.status.isEmpty ? '' : l10n.t(statusKey);
    final statusLabel = spoken == statusKey ? '' : spoken;

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          InkWell(
            borderRadius: BorderRadius.circular(AppRadius.card),
            onTap: onToggle,
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Expanded(
                              child: Text(
                                (visit.doctorName ?? '').trim().isEmpty
                                    ? l10n.t('record.visit')
                                    : visit.doctorName!,
                                style: const TextStyle(
                                  fontSize: 15,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ),
                            if (statusLabel.isNotEmpty)
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                decoration: BoxDecoration(
                                  color: AppColors.surfaceAlt,
                                  borderRadius: BorderRadius.circular(20),
                                ),
                                child: Text(
                                  statusLabel,
                                  style: const TextStyle(fontSize: 11, color: AppColors.muted),
                                ),
                              ),
                          ],
                        ),
                        if (visit.startsAt != null) ...<Widget>[
                          const SizedBox(height: 2),
                          Text(
                            formatDayTime(visit.startsAt!, locale),
                            style: const TextStyle(fontSize: 12, color: AppColors.muted),
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Icon(
                    open ? Icons.expand_less : Icons.expand_more,
                    size: 20,
                    color: AppColors.muted,
                  ),
                ],
              ),
            ),
          ),
          if (open)
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                0,
                AppSpacing.lg,
                AppSpacing.lg,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  if (visit.hasNote) ...<Widget>[
                    if ((note?.diagnosis ?? '').trim().isNotEmpty) ...<Widget>[
                      _Line(
                        label: l10n.t('record.diagnosis'),
                        value: note!.diagnosis!.trim(),
                      ),
                      const SizedBox(height: 4),
                    ],
                    if ((note?.notes ?? '').trim().isNotEmpty)
                      _Line(label: l10n.t('record.notes'), value: note!.notes!.trim()),
                  ] else
                    Text(
                      l10n.t('medicalFile.noNote'),
                      style: const TextStyle(fontSize: 12, color: AppColors.muted),
                    ),
                  for (final Prescription script in visit.prescriptions) ...<Widget>[
                    const SizedBox(height: AppSpacing.sm),
                    _PrescriptionBlock(script: script),
                  ],
                  if (visit.attachments.isNotEmpty) ...<Widget>[
                    const SizedBox(height: AppSpacing.sm),
                    Text(
                      '${l10n.t('record.attachments')} · ${visit.attachments.length}',
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                    ),
                    for (final MedicalRecordAttachment file in visit.attachments)
                      AttachmentTile(attachment: file),
                  ],
                ],
              ),
            ),
        ],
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
    return Row(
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
          child: Text(value, style: const TextStyle(fontSize: 13, height: 1.4)),
        ),
      ],
    );
  }
}

/// The prescription a visit produced: the drugs, with what the patient was told.
class _PrescriptionBlock extends StatelessWidget {
  const _PrescriptionBlock({required this.script});

  final Prescription script;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            l10n.t('record.prescription'),
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: 4),
          if (script.lines.isEmpty)
            Text(
              l10n.t('record.prescriptionEmpty'),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          for (final PrescriptionLine line in script.lines)
            Padding(
              padding: const EdgeInsets.only(bottom: 2),
              child: Text(
                _lineText(line),
                style: const TextStyle(fontSize: 13, height: 1.4),
              ),
            ),
          if ((script.instructions ?? '').trim().isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                script.instructions!.trim(),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ),
        ],
      ),
    );
  }

  /// "Cefrofloxacin 500 tab · 1 · 3× · 15 days", skipping whatever the API left out.
  static String _lineText(PrescriptionLine line) {
    final parts = <String>[
      line.drugName,
      if ((line.dose ?? '').trim().isNotEmpty) line.dose!.trim(),
      if ((line.frequency ?? '').trim().isNotEmpty) line.frequency!.trim(),
      if ((line.duration ?? '').trim().isNotEmpty) line.duration!.trim(),
    ];
    return parts.join(' · ');
  }
}
