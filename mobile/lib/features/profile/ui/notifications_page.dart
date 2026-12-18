import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/data/notifications_repository.dart';

/// The patient's inbox: what the platform told them, newest first.
class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key});

  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  List<AppNotification> _items = const <AppNotification>[];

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
      final items = await AppScope.of(context).notifications.list();
      if (!mounted) {
        return;
      }
      setState(() {
        _items = items;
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
    final unread = _items.where((item) => !item.isRead).length;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.t('notifications.title')),
        actions: <Widget>[
          if (unread > 0)
            TextButton(
              onPressed: () async {
                await AppScope.of(context).notifications.markAllRead();
                await _load();
              },
              child: Text(l10n.t('notifications.markAll')),
            ),
        ],
      ),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 5)
            : _error != null
                ? ErrorView(error: _error!, onRetry: _load)
                : _items.isEmpty
                    ? EmptyView(
                        title: l10n.t('notifications.empty'),
                        body: l10n.t('notifications.emptyBody'),
                        icon: Icons.notifications_none_rounded,
                      )
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: ListView.separated(
                          padding: const EdgeInsets.all(AppSpacing.lg),
                          itemCount: _items.length,
                          separatorBuilder: (_, _) =>
                              const SizedBox(height: AppSpacing.md),
                          itemBuilder: (BuildContext context, int index) {
                            final item = _items[index];
                            return Container(
                              padding: const EdgeInsets.all(AppSpacing.lg),
                              decoration: BoxDecoration(
                                color: item.isRead
                                    ? AppColors.background
                                    : AppColors.primarySoft,
                                borderRadius: BorderRadius.circular(AppRadius.card),
                                border: Border.all(color: AppColors.border),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: <Widget>[
                                  Text(
                                    item.message ?? item.eventType,
                                    style: const TextStyle(
                                      fontSize: 14,
                                      fontWeight: FontWeight.w500,
                                      height: 1.5,
                                    ),
                                  ),
                                  if (item.createdAt != null) ...<Widget>[
                                    const SizedBox(height: AppSpacing.xs),
                                    Text(
                                      formatDayTime(item.createdAt!, locale),
                                      style: const TextStyle(
                                        fontSize: 11,
                                        color: AppColors.muted,
                                      ),
                                    ),
                                  ],
                                ],
                              ),
                            );
                          },
                        ),
                      ),
      ),
    );
  }
}
