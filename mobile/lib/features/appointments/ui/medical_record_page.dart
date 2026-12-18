import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/appointment_view.dart';
import '../models/appointment.dart';

/// One visit's clinical note. The API returns the original plus every
/// correction, so the page shows the current text and says when it was amended.
class MedicalRecordPage extends StatefulWidget {
  const MedicalRecordPage({required this.view, super.key});

  final AppointmentView view;

  @override
  State<MedicalRecordPage> createState() => _MedicalRecordPageState();
}

class _MedicalRecordPageState extends State<MedicalRecordPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  MedicalRecord? _record;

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
    try {
      final record = await AppScope.of(context)
          .appointments
          .record(widget.view.appointment.id);
      if (!mounted) {
        return;
      }
      setState(() {
        _record = record;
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
    final entry = _record?.current;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('record.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 2)
            : _error != null
                ? ErrorView(error: _error!, onRetry: _load)
                : entry == null
                    ? EmptyView(
                        title: l10n.t('appointments.noRecord'),
                        body: l10n.t('appointments.noRecordBody'),
                        icon: Icons.note_alt_outlined,
                      )
                    : ListView(
                        padding: const EdgeInsets.all(AppSpacing.lg),
                        children: <Widget>[
                          Text(
                            widget.view.doctorName ??
                                widget.view.providerName ??
                                l10n.t('record.doctor'),
                            style: const TextStyle(
                              fontSize: 17,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            formatDayTime(widget.view.appointment.startsAt, locale),
                            style: const TextStyle(
                              fontSize: 12,
                              color: AppColors.muted,
                            ),
                          ),
                          const SizedBox(height: AppSpacing.xl),
                          _Block(
                            title: l10n.t('record.diagnosis'),
                            body: entry.diagnosis?.trim().isNotEmpty ?? false
                                ? entry.diagnosis!
                                : '—',
                          ),
                          const SizedBox(height: AppSpacing.md),
                          _Block(
                            title: l10n.t('record.notes'),
                            body: entry.notes?.trim().isNotEmpty ?? false
                                ? entry.notes!
                                : '—',
                          ),
                          if ((_record?.corrections ?? 0) > 0) ...<Widget>[
                            const SizedBox(height: AppSpacing.md),
                            Text(
                              l10n.t(
                                'record.corrected',
                                <String, Object?>{
                                  'count': _record!.corrections,
                                },
                              ),
                              style: const TextStyle(
                                fontSize: 12,
                                color: AppColors.muted,
                              ),
                            ),
                          ],
                        ],
                      ),
      ),
    );
  }
}

class _Block extends StatelessWidget {
  const _Block({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            title,
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppColors.muted,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(body, style: const TextStyle(fontSize: 14, height: 1.6)),
        ],
      ),
    );
  }
}
