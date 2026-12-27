import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/data/notifications_repository.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../appointments/ui/notification_text.dart';

/// The patient's inbox: what the centre told them, newest first.
///
/// Every line here is the API's own sentence, in the language the screen is in.
/// The app never writes a notification: a reminder, an apology and a
/// cancellation are all the same row, and the words come with them.
class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key});

  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage>
    with WidgetsBindingObserver {
  bool _started = false;
  bool _watching = false;
  ValueNotifier<int>? _revision;
  bool _loading = true;
  bool _more = false;
  Object? _error;
  int _page = 1;
  bool _hasMore = false;
  List<AppNotification> _items = const <AppNotification>[];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_watching) {
      _watching = true;
      _revision = AppScope.of(context).notifications.revision;
      _revision!.addListener(_onInboxChanged);
    }
    if (!_started) {
      _started = true;
      _load();
    }
  }

  /// A push that arrived while the app was open, or a visit the centre touched:
  /// the list reloads itself instead of waiting for a pull.
  void _onInboxChanged() {
    if (!mounted || _loading) {
      return;
    }
    _load(keepList: true);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Coming back to the app is the other moment the list can be stale: the
    // phone was in a pocket while the centre changed the visit.
    if (state == AppLifecycleState.resumed && _started && mounted) {
      _load(keepList: true);
    }
  }

  @override
  void dispose() {
    _revision?.removeListener(_onInboxChanged);
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  /// Emptying the inbox asks first: it is one press that removes everything.
  Future<void> _confirmClear() async {
    final l10n = L10n.of(context);
    final bool? yes = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: Text(l10n.t('notifications.deleteAll')),
        content: Text(l10n.t('notifications.deleteAllBody')),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(l10n.t('common.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(l10n.t('common.delete')),
          ),
        ],
      ),
    );
    if (yes != true || !mounted) {
      return;
    }
    await AppScope.of(context).notifications.clearAll();
    await _load();
  }

  Future<void> _deleteOne(AppNotification item) async {
    await AppScope.of(context).notifications.delete(item.id);
    await _load(keepList: true);
  }

  Future<void> _load({bool keepList = false}) async {
    setState(() {
      _loading = !keepList;
      _error = null;
    });
    try {
      final result = await AppScope.of(context).notifications.list();
      if (!mounted) {
        return;
      }
      setState(() {
        _items = result.items;
        _hasMore = result.hasMore;
        _page = 1;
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

  /// The next page, appended: the list a patient already read stays put.
  Future<void> _loadMore() async {
    if (_more) {
      return;
    }
    setState(() => _more = true);
    try {
      final result = await AppScope.of(context).notifications.list(
        page: _page + 1,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _items = <AppNotification>[..._items, ...result.items];
        _hasMore = result.hasMore;
        _page += 1;
        _more = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _more = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(L10n.of(context).t('common.genericError'))),
      );
    }
  }

  Future<void> _open(AppNotification item) async {
    final scope = AppScope.of(context);
    // Reading it is what "read" means: the row changes as soon as it is opened,
    // whether or not it leads anywhere.
    if (!item.isRead) {
      setState(() {
        _items = <AppNotification>[
          for (final AppNotification other in _items)
            other.id == item.id
                ? AppNotification(
                    id: other.id,
                    eventType: other.eventType,
                    createdAt: other.createdAt,
                    readAt: DateTime.now().toIso8601String(),
                    titleAr: other.titleAr,
                    titleEn: other.titleEn,
                    bodyAr: other.bodyAr,
                    bodyEn: other.bodyEn,
                    appointmentId: other.appointmentId,
                    payload: other.payload,
                  )
                : other,
        ];
      });
      try {
        await scope.notifications.markRead(item.id);
      } catch (_) {
        // A read receipt that does not land is not worth a message: the screen
        // already shows the row as read, and the next load corrects it.
      }
    }
    final appointmentId = item.appointmentId;
    if (appointmentId == null || appointmentId.isEmpty || !mounted) {
      return;
    }
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => BookingDetailsPage(appointmentId: appointmentId),
      ),
    );
    if (mounted) {
      await _load(keepList: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).toString();
    final language = Localizations.localeOf(context).languageCode;
    final unread = _items.where((AppNotification item) => !item.isRead).length;

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: <Widget>[
            Text(l10n.t('notifications.title')),
            if (unread > 0) ...<Widget>[
              const SizedBox(width: AppSpacing.sm),
              _UnreadBadge(count: unread, l10n: l10n),
            ],
          ],
        ),
        actions: <Widget>[
          if (unread > 0)
            TextButton(
              onPressed: () async {
                await AppScope.of(context).notifications.markAllRead();
                await _load(keepList: true);
              },
              child: Text(l10n.t('notifications.markAll')),
            ),
          if (_items.isNotEmpty)
            IconButton(
              tooltip: l10n.t('notifications.deleteAll'),
              icon: const Icon(Icons.delete_sweep_outlined),
              onPressed: _confirmClear,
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
                  itemCount: _items.length + (_hasMore ? 1 : 0),
                  separatorBuilder: (_, _) =>
                      const SizedBox(height: AppSpacing.md),
                  itemBuilder: (BuildContext context, int index) {
                    if (index == _items.length) {
                      return OutlinedButton(
                        onPressed: _more ? null : _loadMore,
                        child: _more
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                              )
                            : Text(l10n.t('notifications.more')),
                      );
                    }
                    final item = _items[index];
                    // The API's sentence when it wrote one, the app's own
                    // wording for the event when it did not. A raw event code
                    // never reaches the screen.
                    final text = NotificationText.of(item, l10n, language, locale);
                    final title = text.title;
                    final body = text.body;
                    return Material(
                      color: Colors.transparent,
                      child: InkWell(
                        onTap: () => _open(item),
                        borderRadius: BorderRadius.circular(AppRadius.card),
                        child: Container(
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
                              Row(
                                children: <Widget>[
                                  if (!item.isRead) ...<Widget>[
                                    Container(
                                      width: 8,
                                      height: 8,
                                      decoration: BoxDecoration(
                                        color: AppColors.primary,
                                        shape: BoxShape.circle,
                                      ),
                                    ),
                                    const SizedBox(width: AppSpacing.sm),
                                  ],
                                  Expanded(
                                    child: Text(
                                      title,
                                      style: const TextStyle(
                                        fontSize: 14,
                                        fontWeight: FontWeight.w600,
                                        height: 1.5,
                                      ),
                                    ),
                                  ),
                                  // One line leaves the inbox; the centre's record of
                                  // what it sent stays with the centre.
                                  IconButton(
                                    tooltip: l10n.t('common.delete'),
                                    visualDensity: VisualDensity.compact,
                                    icon: const Icon(
                                      Icons.delete_outline,
                                      size: 18,
                                      color: AppColors.muted,
                                    ),
                                    onPressed: () => _deleteOne(item),
                                  ),
                                ],
                              ),
                              if (body != null) ...<Widget>[
                                const SizedBox(height: AppSpacing.xs),
                                Text(
                                  body,
                                  style: const TextStyle(
                                    fontSize: 13,
                                    height: 1.6,
                                    color: AppColors.text,
                                  ),
                                ),
                              ],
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
                        ),
                      ),
                    );
                  },
                ),
              ),
      ),
    );
  }
}

/// The number waiting, beside the screen's own title.
class _UnreadBadge extends StatelessWidget {
  const _UnreadBadge({required this.count, required this.l10n});

  final int count;
  final L10n l10n;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(
        color: AppColors.primary,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Text(
        // One kind of digit on screen: the app's own rule for Arabic.
        l10n.t('notifications.badge', <String, Object?>{'value': '$count'}),
        style: const TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w700,
          color: Colors.white,
        ),
      ),
    );
  }
}
