import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/appointment_view.dart';
import '../models/appointment.dart';
import 'medical_record_page.dart';

/// The record tab: the visits that produced a clinical note, newest first.
///
/// The API keeps records per appointment, so this is a list of visits rather
/// than one document — which is also how a patient remembers them. A visit the
/// doctor has not written up yet is not listed here; it is still in the
/// appointments tab, where it belongs.
class MedicalRecordTab extends StatefulWidget {
  const MedicalRecordTab({super.key});

  @override
  State<MedicalRecordTab> createState() => _MedicalRecordTabState();
}

class _MedicalRecordTabState extends State<MedicalRecordTab> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  List<AppointmentView> _views = const <AppointmentView>[];
  final Map<String, MedicalRecord> _records = <String, MedicalRecord>{};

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
    try {
      final page = await scope.appointments.list(past: true);
      final views = await AppointmentPresenter(
        scope.marketplace,
        Localizations.localeOf(context).languageCode,
      ).resolveAll(page.value);
      // One request per past visit, a few at a time: a note is what makes a
      // visit belong here, and the API only tells us per appointment.
      final records = <String, MedicalRecord>{};
      const int batch = 4;
      for (int i = 0; i < views.length; i += batch) {
        final slice = views.skip(i).take(batch);
        final found = await Future.wait(
          slice.map(
            (AppointmentView view) => scope.appointments
                .record(view.appointment.id)
                .then(
                  (MedicalRecord? record) =>
                      MapEntry<String, MedicalRecord?>(view.appointment.id, record),
                ),
          ),
        );
        for (final entry in found) {
          final record = entry.value;
          if (record != null) {
            records[entry.key] = record;
          }
        }
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _records
          ..clear()
          ..addAll(records);
        _views = views
            .where(
              (AppointmentView view) =>
                  records.containsKey(view.appointment.id),
            )
            .toList(growable: false);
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

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.md,
              ),
              child: Text(
                l10n.t('record.title'),
                style: Theme.of(context).textTheme.headlineSmall,
              ),
            ),
            Expanded(
              child: _loading
                  ? const LoadingView(rows: 3)
                  : _error != null
                  ? ErrorView(error: _error!, onRetry: _load)
                  : _views.isEmpty
                  ? EmptyView(
                      title: l10n.t('record.empty'),
                      body: l10n.t('record.emptyBody'),
                      icon: Icons.folder_open_rounded,
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(
                          AppSpacing.lg,
                          0,
                          AppSpacing.lg,
                          AppSpacing.xxxl,
                        ),
                        itemCount: _views.length,
                        separatorBuilder: (_, _) =>
                            const SizedBox(height: AppSpacing.md),
                        itemBuilder: (BuildContext context, int index) {
                          final view = _views[index];
                          return Material(
                            color: Colors.transparent,
                            child: InkWell(
                              borderRadius: BorderRadius.circular(
                                AppRadius.card,
                              ),
                              onTap: () => Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => MedicalRecordPage(
                                    view: view,
                                    initial: _records[view.appointment.id],
                                  ),
                                ),
                              ),
                              child: Container(
                                padding: const EdgeInsets.all(AppSpacing.lg),
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(
                                    AppRadius.card,
                                  ),
                                  border: Border.all(color: AppColors.border),
                                ),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: <Widget>[
                                    Text(
                                      view.doctorName ??
                                          view.providerName ??
                                          l10n.t('record.visit'),
                                      style: const TextStyle(
                                        fontSize: 15,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    const SizedBox(height: 2),
                                    Text(
                                      formatDayTime(
                                        view.appointment.startsAt,
                                        locale,
                                      ),
                                      style: const TextStyle(
                                        fontSize: 12,
                                        color: AppColors.muted,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          );
                        },
                      ),
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
