import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../data/medical_file.dart';
import '../data/patient_file_repository.dart';
import 'medical_file_visit_page.dart';
import 'patient_file_edit_page.dart';

/// The patient's medical record: every visit behind it, as a list of lines.
///
/// The health facts have their own page - they were repeated at the top of this one
/// and the owner asked for them to go. What is here is the record itself: a row per
/// visit, and the visit on a page of its own when a row is opened. Reading only -
/// the app never writes a note.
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

class _PatientFilePageState extends State<PatientFilePage>
    with AutoRefresh<PatientFilePage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  MedicalFile? _file;
  // Which visit is open. The newest is open on arrival, and only one is open at a
  // time: a row that opens in place, the way the console's records read.

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  Future<void> refreshQuietly() => _load(quiet: true);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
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
      if (quiet) {
        return;
      }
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
    // The facts themselves live on the health file's own page; this screen is the
    // record of the visits, and repeating them here was the same four lines twice
    // (owner, 2026-12-30). What is still asked of the profile is whether there is
    // anything at all to show.
    final hasProfile = profile != null && !profile.isEmpty;

    return Scaffold(
      // No pencil: the one this screen carried opened the health file, which is
      // another screen's subject. A control that does something else is worse than
      // no control (owner, 2026-12-30).
      appBar: AppBar(title: Text(l10n.t('medicalFile.title'))),
      body: SafeArea(
        bottom: false,
        child: _loading
            ? const LoadingView(rows: 4)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            // No visits is an empty record, whether or not the health file has
            // been filled in. This used to fall through to the list whenever the
            // profile had anything in it, and the list drew nothing: a patient
            // with a blood type and no visits got a white screen under the title.
            : visits.isEmpty
            ? EmptyView(
                title: l10n.t('medicalFile.empty'),
                body: l10n.t('medicalFile.emptyBody'),
                icon: Icons.folder_open_rounded,
                // The health file is the only thing to do from here, and only
                // while it is still empty: a patient who already answered is
                // not asked again from an empty record.
                actionLabel: hasProfile ? null : l10n.t('medicalFile.editTitle'),
                onAction: hasProfile ? null : _edit,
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
                    if (visits.isNotEmpty) ...<Widget>[
                      Text(
                        l10n.t('medicalFile.visits'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      for (final MedicalFileVisit visit in visits)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: _VisitRow(
                            visit: visit,
                            locale: locale,
                            onOpen: () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => MedicalFileVisitPage(visit: visit),
                              ),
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

/// One visit in the list: who saw them, when, and where it stands.
///
/// The row is a line, not a page: the visit itself opens on its own screen with a
/// back control, the way a record is read (owner, 2026-12-30).
class _VisitRow extends StatelessWidget {
  const _VisitRow({
    required this.visit,
    required this.locale,
    required this.onOpen,
  });

  final MedicalFileVisit visit;
  final String locale;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    // A status the strings do not name is left off rather than printed as a key.
    final statusKey = 'status.${visit.status}';
    final spoken = visit.status.isEmpty ? '' : l10n.t(statusKey);
    final statusLabel = spoken == statusKey ? '' : spoken;

    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: onOpen,
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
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
                      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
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
              const SizedBox(width: AppSpacing.sm),
              const Icon(Icons.chevron_left, size: 20, color: AppColors.muted),
            ],
          ),
        ),
      ),
    );
  }
}
