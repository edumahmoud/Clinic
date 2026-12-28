import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/data/appointment_view.dart';
import '../../appointments/ui/medical_record_page.dart';
import '../data/patient_file_repository.dart';
import 'patient_file_edit_page.dart';

/// The patient's medical file: who they are medically, and every visit behind it.
///
/// One page rather than two, because that is how a patient and a dentist both
/// think about it: the four facts that change what can be done, then the visits
/// that recorded what was done. Reading only - the app never writes a note.
class PatientFilePage extends StatefulWidget {
  const PatientFilePage({super.key});

  @override
  State<PatientFilePage> createState() => _PatientFilePageState();
}

class _PatientFilePageState extends State<PatientFilePage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  PatientProfile? _profile;
  List<AppointmentView> _visits = const <AppointmentView>[];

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
      final profile = await repository.profile();
      final visits = await repository.visitsWithNotes();
      if (!mounted) {
        return;
      }
      setState(() {
        _profile = profile;
        _visits = visits;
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
        builder: (_) => PatientFileEditPage(profile: _profile),
      ),
    );
    if (saved == null || !mounted) {
      return;
    }
    setState(() => _profile = saved);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final profile = _profile;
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
            : !hasProfile && _visits.isEmpty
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
                    if (_visits.isNotEmpty) ...<Widget>[
                      Text(
                        l10n.t('medicalFile.visits'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      for (final AppointmentView view in _visits)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: _VisitRow(
                            view: view,
                            locale: locale,
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => MedicalRecordPage(view: view),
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

/// The four facts, each drawn only when it has something in it.
class _ProfileCard extends StatelessWidget {
  const _ProfileCard({required this.profile});

  final PatientProfile profile;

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

/// One visit on the file: who, when, and what it was for.
class _VisitRow extends StatelessWidget {
  const _VisitRow({
    required this.view,
    required this.locale,
    required this.onTap,
  });

  final AppointmentView view;
  final String locale;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                view.doctorName ?? view.providerName ?? l10n.t('record.visit'),
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w600,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                formatDayTime(view.appointment.startsAt, locale),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
              if ((view.serviceName ?? '').isNotEmpty) ...<Widget>[
                const SizedBox(height: 2),
                Text(
                  view.serviceName!,
                  style: const TextStyle(fontSize: 12, color: AppColors.muted),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
