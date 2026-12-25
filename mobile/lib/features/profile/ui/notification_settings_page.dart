import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';

/// What this app is allowed to tell you.
///
/// The switches are the API's own rows: a category with no row reads as its default, and
/// turning one off writes the row that the sender reads before it sends. Offers are the
/// one category a person did not ask for, so the hint under them says where the switch is
/// and that it can be used at any time.
class NotificationSettingsPage extends StatefulWidget {
  const NotificationSettingsPage({super.key});

  @override
  State<NotificationSettingsPage> createState() =>
      _NotificationSettingsPageState();
}

class _NotificationSettingsPageState extends State<NotificationSettingsPage> {
  static const List<List<String>> _categories = <List<String>>[
    <String>['new_booking', 'notificationSettings.booking'],
    <String>['appointment_reminder', 'notificationSettings.reminders'],
    <String>['visit_checked_in', 'notificationSettings.visit'],
    <String>['payment_collected', 'notificationSettings.payments'],
    <String>['offers', 'notificationSettings.offers'],
  ];

  bool _started = false;
  bool _loading = true;
  Object? _error;
  Map<String, bool> _enabled = <String, bool>{};
  String? _busy;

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
      final Map<String, bool> answer =
          await AppScope.of(context).notifications.preferences();
      if (!mounted) {
        return;
      }
      setState(() {
        _enabled = answer;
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

  Future<void> _toggle(String category, bool value) async {
    final l10n = L10n.of(context);
    final bool previous = _enabled[category] ?? true;

    setState(() {
      _enabled = <String, bool>{..._enabled, category: value};
      _busy = category;
    });

    try {
      await AppScope.of(context)
          .notifications
          .savePreference(category: category, enabled: value);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(l10n.t('notificationSettings.saved'))),
      );
    } catch (_) {
      if (!mounted) {
        return;
      }
      // The row goes back to what the API still holds: a switch that stays off on
      // screen while the server still sends is worse than the failure itself.
      setState(() {
        _enabled = <String, bool>{..._enabled, category: previous};
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(l10n.t('notificationSettings.saveFailed')),
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _busy = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('notificationSettings.title'))),
      body: SafeArea(
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(AppSpacing.lg),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Text(
                            l10n.t('common.genericError'),
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: AppColors.muted),
                          ),
                          const SizedBox(height: AppSpacing.md),
                          TextButton(
                            onPressed: _load,
                            child: Text(l10n.t('common.retry')),
                          ),
                        ],
                      ),
                    ),
                  )
                : ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: <Widget>[
                      Text(
                        l10n.t('notificationSettings.subtitle'),
                        style: const TextStyle(
                          fontSize: 13,
                          color: AppColors.muted,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.lg),
                      for (final List<String> row in _categories) ...<Widget>[
                        Container(
                          margin: const EdgeInsets.only(bottom: AppSpacing.sm),
                          decoration: BoxDecoration(
                            border: Border.all(color: AppColors.border),
                            borderRadius: BorderRadius.circular(AppRadius.card),
                          ),
                          child: Column(
                            children: <Widget>[
                              SwitchListTile(
                                value: _enabled[row[0]] ?? true,
                                onChanged: _busy == row[0]
                                    ? null
                                    : (bool value) => _toggle(row[0], value),
                                title: Text(
                                  l10n.t(row[1]),
                                  style: const TextStyle(
                                    fontSize: 15,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                                contentPadding:
                                    const EdgeInsets.symmetric(horizontal: 16),
                              ),
                              if (row[0] == 'offers')
                                Padding(
                                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                                  child: Align(
                                    alignment: AlignmentDirectional.centerStart,
                                    child: Text(
                                      l10n.t('notificationSettings.offersHint'),
                                      style: const TextStyle(
                                        fontSize: 12,
                                        color: AppColors.muted,
                                      ),
                                    ),
                                  ),
                                ),
                            ],
                          ),
                        ),
                      ],
                    ],
                  ),
      ),
    );
  }
}
