import 'package:flutter/material.dart';

import '../errors.dart';
import '../i18n/l10n.dart';
import '../net/api_exception.dart';
import '../theme/app_theme.dart';

/// The three states every screen with a request has, in one place.
class LoadingView extends StatelessWidget {
  const LoadingView({this.rows = 4, super.key});

  final int rows;

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      padding: const EdgeInsets.all(AppSpacing.lg),
      itemCount: rows,
      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
      itemBuilder: (_, _) => Container(
        height: 76,
        decoration: BoxDecoration(
          color: AppColors.surfaceAlt,
          borderRadius: BorderRadius.circular(AppRadius.card),
        ),
      ),
    );
  }
}

class ErrorView extends StatelessWidget {
  const ErrorView({required this.error, this.onRetry, super.key});

  final Object error;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final offline = error is ApiException && (error as ApiException).isNetwork;
    final title = offline
        ? l10n.t('common.offlineTitle')
        : l10n.t('common.errorTitle');
    final body = offline
        ? l10n.t('common.offlineBody')
        : _body(context, l10n, error);

    return _CenteredState(
      icon: offline ? Icons.wifi_off_rounded : Icons.error_outline_rounded,
      title: title,
      body: body,
      actionLabel: onRetry == null ? null : l10n.t('common.retry'),
      onAction: onRetry,
    );
  }

  String _body(BuildContext context, L10n l10n, Object error) {
    if (error is ApiException) {
      if (error.isUnauthorized) {
        return l10n.t('common.sessionExpired');
      }
      if (error.fieldErrors.isNotEmpty) {
        return error.fieldErrors.values.first.first;
      }
      // A 500 arrives as the words "Server Error", which tell a patient
      // nothing. Every failure gets the sentence the app has for it.
      return describeFailure(context, error);
    }
    return l10n.t('common.genericError');
  }
}

class EmptyView extends StatelessWidget {
  const EmptyView({
    required this.title,
    required this.body,
    this.icon = Icons.inbox_outlined,
    this.actionLabel,
    this.onAction,
    super.key,
  });

  final String title;
  final String body;
  final IconData icon;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => _CenteredState(
    icon: icon,
    title: title,
    body: body,
    actionLabel: actionLabel,
    onAction: onAction,
  );
}

/// A quiet line that says the screen is showing a saved copy.
class CachedBanner extends StatelessWidget {
  const CachedBanner({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.sm,
        AppSpacing.lg,
        0,
      ),
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.sm,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: <Widget>[
          const Icon(Icons.cloud_off_rounded, size: 16, color: AppColors.muted),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(
              L10n.of(context).t('common.offlineBody'),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ),
        ],
      ),
    );
  }
}

class _CenteredState extends StatelessWidget {
  const _CenteredState({
    required this.icon,
    required this.title,
    required this.body,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String body;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.xxl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Container(
              width: 56,
              height: 56,
              decoration: const BoxDecoration(
                color: AppColors.surfaceAlt,
                shape: BoxShape.circle,
              ),
              child: Icon(icon, color: AppColors.muted, size: 26),
            ),
            const SizedBox(height: AppSpacing.lg),
            Text(
              title,
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleMedium,
            ),
            const SizedBox(height: AppSpacing.sm),
            Text(
              body,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 13,
                color: AppColors.muted,
                height: 1.5,
              ),
            ),
            if (actionLabel != null) ...<Widget>[
              const SizedBox(height: AppSpacing.xl),
              SizedBox(
                width: 200,
                child: FilledButton(
                  onPressed: onAction,
                  child: Text(actionLabel!),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
