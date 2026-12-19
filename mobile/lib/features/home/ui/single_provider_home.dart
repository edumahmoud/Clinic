import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../marketplace/models/marketplace.dart';
import '../../marketplace/ui/clinic_page.dart';

/// One clinic, the whole app.
///
/// When the build carries a provider id there is nothing to choose: this screen
/// reads that provider and hands straight over to its own page — services,
/// doctors, prices, booking. The marketplace list is never shown.
class SingleProviderHome extends StatefulWidget {
  const SingleProviderHome({super.key});

  @override
  State<SingleProviderHome> createState() => _SingleProviderHomeState();
}

class _SingleProviderHomeState extends State<SingleProviderHome> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  ClinicProvider? _provider;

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
      final id = AppConfig.centerProviderId.trim();
      final clinics = await AppScope.of(context).marketplace.providers();
      final match = clinics.value.where((ClinicProvider p) => p.id == id).toList();
      if (!mounted) {
        return;
      }
      setState(() {
        _provider = match.isEmpty ? null : match.first;
        _error = match.isEmpty ? StateError('provider_missing') : null;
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
    final provider = _provider;

    if (_loading) {
      return const Scaffold(body: SafeArea(child: LoadingView()));
    }
    if (_error != null || provider == null) {
      return Scaffold(
        body: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.xl),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  const Icon(Icons.storefront_outlined,
                      size: 40, color: AppColors.subtle),
                  const SizedBox(height: AppSpacing.md),
                  Text(
                    L10n.of(context).t('single.notAvailable'),
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontSize: 14, color: AppColors.muted),
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  OutlinedButton(
                    onPressed: _load,
                    child: Text(L10n.of(context).t('common.retry')),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    return ClinicPage(
      providerId: provider.id,
      providerName: provider.displayName,
    );
  }
}
