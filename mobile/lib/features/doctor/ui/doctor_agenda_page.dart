import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/ui/appointment_card.dart' show StatusPill;
import '../../roles/data/membership_repository.dart';
import '../models/doctor_appointment.dart';
import 'doctor_appointment_page.dart';

/// The doctor's whole phone experience: the agenda, and two verbs on a visit.
///
/// Nothing else from the clinic opens here — no records, no money, no staff.
class DoctorAgendaPage extends StatefulWidget {
  const DoctorAgendaPage({super.key});

  @override
  State<DoctorAgendaPage> createState() => _DoctorAgendaPageState();
}

class _DoctorAgendaPageState extends State<DoctorAgendaPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  bool _unavailable = false;
  List<DoctorAppointment> _items = const <DoctorAppointment>[];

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
      _unavailable = false;
    });
    try {
      final items = await AppScope.of(context).doctor.agenda();
      if (!mounted) {
        return;
      }
      setState(() {
        _items = items;
        _loading = false;
      });
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        // The narrow doctor route is not live yet on every environment; that is a
        // "not yet", not a crash.
        _unavailable = error.isNotFound || error.statusCode == 403 || error.statusCode == 501;
        _error = _unavailable ? null : error;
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
    final session = AppScope.of(context).session;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.t('doctor.title')),
        actions: <Widget>[
          if (session.role == AppRole.doctorAndPatient)
            IconButton(
              tooltip: l10n.t('role.myBookings'),
              onPressed: () => session.chooseRole(AppRole.patient),
              icon: const Icon(Icons.person_outline_rounded),
            ),
          IconButton(
            tooltip: l10n.t('auth.signOut'),
            onPressed: session.signOut,
            icon: const Icon(Icons.logout_rounded),
          ),
        ],
      ),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 4)
            : _unavailable
                ? EmptyView(
                    title: l10n.t('doctor.unavailable'),
                    body: l10n.t('doctor.unavailableBody'),
                    icon: Icons.event_busy_outlined,
                    actionLabel: l10n.t('common.retry'),
                    onAction: _load,
                  )
                : _error != null
                    ? ErrorView(error: _error!, onRetry: _load)
                    : _items.isEmpty
                        ? EmptyView(
                            title: l10n.t('doctor.empty'),
                            body: l10n.t('doctor.emptyBody'),
                            icon: Icons.event_available_outlined,
                          )
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: _buildList(l10n),
                          ),
      ),
    );
  }

  Widget _buildList(L10n l10n) {
    final locale = Localizations.localeOf(context).languageCode;
    final groups = <String, List<DoctorAppointment>>{};
    for (final item in _items) {
      final key = '${item.startsAt.year}-${item.startsAt.month}-${item.startsAt.day}';
      groups.putIfAbsent(key, () => <DoctorAppointment>[]).add(item);
    }

    final children = <Widget>[];
    for (final entry in groups.entries) {
      final day = entry.value.first.startsAt;
      children.add(
        Padding(
          padding: const EdgeInsets.fromLTRB(0, AppSpacing.lg, 0, AppSpacing.sm),
          child: Text(
            formatDay(day, locale),
            style: const TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppColors.muted,
            ),
          ),
        ),
      );
      for (final item in entry.value) {
        children.add(
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: _DoctorRow(
              appointment: item,
              onTap: () async {
                final changed = await Navigator.of(context).push<bool>(
                  MaterialPageRoute<bool>(
                    builder: (_) => DoctorAppointmentPage(appointment: item),
                  ),
                );
                if (changed == true) {
                  await _load();
                }
              },
            ),
          ),
        );
      }
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        0,
        AppSpacing.lg,
        AppSpacing.xxxl,
      ),
      children: children,
    );
  }
}

class _DoctorRow extends StatelessWidget {
  const _DoctorRow({required this.appointment, required this.onTap});

  final DoctorAppointment appointment;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              // The time keeps its own column at a fixed width and is allowed to
              // shrink to fit rather than be clipped: a cut-off time is a wrong
              // time on a doctor's agenda.
              SizedBox(
                width: 92,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(
                        formatTime(appointment.startsAt, locale),
                        maxLines: 1,
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                    const SizedBox(height: 2),
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(
                        l10n.t('clinics.minutes', <String, Object?>{
                          'count': appointment.endsAt
                              .difference(appointment.startsAt)
                              .inMinutes,
                        }),
                        maxLines: 1,
                        style: const TextStyle(fontSize: 11, color: AppColors.muted),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      appointment.patientName ?? l10n.t('doctor.patient'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      <String>[
                        if (appointment.serviceName != null) appointment.serviceName!,
                        if (appointment.branchName != null) appointment.branchName!,
                      ].join(' · '),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontSize: 12, color: AppColors.muted),
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: StatusPill(status: appointment.status),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
