import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../data/appointment_view.dart';
import 'appointment_card.dart';
import 'booking_details_page.dart';

/// Upcoming and past bookings, with the history kept where a patient expects it.
class MyBookingsPage extends StatefulWidget {
  const MyBookingsPage({super.key});

  @override
  State<MyBookingsPage> createState() => _MyBookingsPageState();
}

class _MyBookingsPageState extends State<MyBookingsPage>
    with AutoRefresh<MyBookingsPage> {
  bool _started = false;
  bool _loading = true;
  bool _past = false;
  Object? _error;
  Cached<List<AppointmentView>>? _views;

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

  /// The desk and the doctor move a visit along while the patient is looking at
  /// this list, so it asks again every minute - and only while it is the screen
  /// on top with the app in front.
  @override
  Duration? get pollEvery => const Duration(seconds: 60);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    final scope = AppScope.of(context);
    try {
      final page = await scope.appointments.list(past: _past);
      final presenter = AppointmentPresenter(
        scope.marketplace,
        Localizations.localeOf(context).languageCode,
      );
      final views = await presenter.resolveAll(page.value);
      if (!mounted) {
        return;
      }
      setState(() {
        _views = Cached<List<AppointmentView>>(views, storedAt: page.storedAt);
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

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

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
                l10n.t('appointments.title'),
                style: Theme.of(context).textTheme.headlineSmall,
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
              child: _Tabs(
                past: _past,
                onChanged: (bool value) {
                  setState(() => _past = value);
                  _load();
                },
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            Expanded(child: _buildBody(l10n)),
          ],
        ),
      ),
    );
  }

  Widget _buildBody(L10n l10n) {
    if (_loading) {
      return const LoadingView();
    }
    if (_error != null) {
      return ErrorView(error: _error!, onRetry: _load);
    }
    final views = _views?.value ?? const <AppointmentView>[];
    if (views.isEmpty) {
      return EmptyView(
        title: _past
            ? l10n.t('appointments.emptyPast')
            : l10n.t('appointments.empty'),
        body: _past
            ? l10n.t('appointments.emptyPastBody')
            : l10n.t('appointments.emptyBody'),
        icon: Icons.event_note_outlined,
      );
    }

    final stale = _views?.isStale ?? false;
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.fromLTRB(
          AppSpacing.lg,
          0,
          AppSpacing.lg,
          AppSpacing.xxxl,
        ),
        itemCount: views.length + (stale ? 1 : 0),
        separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
        itemBuilder: (BuildContext context, int index) {
          if (stale && index == 0) {
            return const CachedBanner();
          }
          final view = views[index - (stale ? 1 : 0)];
          return AppointmentCard(
            view: view,
            onTap: () async {
              await Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) =>
                      BookingDetailsPage(appointmentId: view.appointment.id),
                ),
              );
              await _load();
            },
          );
        },
      ),
    );
  }
}

class _Tabs extends StatelessWidget {
  const _Tabs({required this.past, required this.onChanged});

  final bool past;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: <Widget>[
          _tab(
            context,
            l10n.t('appointments.upcoming'),
            !past,
            () => onChanged(false),
          ),
          _tab(
            context,
            l10n.t('appointments.past'),
            past,
            () => onChanged(true),
          ),
        ],
      ),
    );
  }

  Widget _tab(
    BuildContext context,
    String label,
    bool active,
    VoidCallback onTap,
  ) {
    return Expanded(
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.md),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: active ? AppColors.background : Colors.transparent,
            borderRadius: BorderRadius.circular(AppRadius.field - 2),
            border: Border.all(
              color: active ? AppColors.border : Colors.transparent,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: active ? AppColors.text : AppColors.muted,
            ),
          ),
        ),
      ),
    );
  }
}
