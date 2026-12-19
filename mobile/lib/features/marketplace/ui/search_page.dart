import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/initials_avatar.dart';
import '../../../core/widgets/state_views.dart';
import '../data/marketplace_repository.dart';
import '../models/marketplace.dart';
import 'clinic_page.dart';

/// Search over the clinics the platform actually has. The marketplace endpoint
/// has no search parameter yet, so the filter runs on the answer the API gave.
class SearchPage extends StatefulWidget {
  const SearchPage({this.embedded = false, super.key});

  /// True when shown as a tab, which owns its own scaffold chrome.
  final bool embedded;

  @override
  State<SearchPage> createState() => _SearchPageState();
}

class _SearchPageState extends State<SearchPage> {
  final TextEditingController _query = TextEditingController();
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<List<ClinicProvider>>? _result;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  void dispose() {
    _query.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final result = await AppScope.of(context).marketplace
          .providers(search: _query.text);
      if (!mounted) {
        return;
      }
      setState(() {
        _result = result;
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
    final body = Column(
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.md,
          ),
          child: TextField(
            controller: _query,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _load(),
            onChanged: (_) => _load(),
            decoration: InputDecoration(
              hintText: l10n.t('home.searchHint'),
              prefixIcon: const Icon(Icons.search_rounded, size: 20),
              suffixIcon: _query.text.isEmpty
                  ? null
                  : IconButton(
                      icon: const Icon(Icons.close_rounded, size: 18),
                      onPressed: () {
                        _query.clear();
                        _load();
                      },
                    ),
            ),
          ),
        ),
        if (_result?.isStale ?? false) const CachedBanner(),
        Expanded(child: _buildBody(l10n)),
      ],
    );

    if (widget.embedded) {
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
                  0,
                ),
                child: Text(
                  l10n.t('clinics.title'),
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
              ),
              Expanded(child: body),
            ],
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('clinics.title'))),
      body: SafeArea(child: body),
    );
  }

  Widget _buildBody(L10n l10n) {
    if (_loading) {
      return const LoadingView();
    }
    if (_error != null) {
      return ErrorView(error: _error!, onRetry: _load);
    }
    final clinics = _result?.value ?? const <ClinicProvider>[];
    if (clinics.isEmpty) {
      return EmptyView(
        title: _query.text.trim().isEmpty
            ? l10n.t('clinics.empty')
            : l10n.t('clinics.noResults'),
        body: l10n.t('clinics.emptyBody'),
        icon: Icons.local_hospital_outlined,
      );
    }
    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        0,
        AppSpacing.lg,
        AppSpacing.xxxl,
      ),
      itemCount: clinics.length,
      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
      itemBuilder: (BuildContext context, int index) {
        final clinic = clinics[index];
        return Material(
          color: Colors.transparent,
          child: InkWell(
            borderRadius: BorderRadius.circular(AppRadius.card),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => ClinicPage(
                  providerId: clinic.id,
                  providerName: clinic.displayName,
                ),
              ),
            ),
            child: Container(
              padding: const EdgeInsets.all(AppSpacing.lg),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadius.card),
                border: Border.all(color: AppColors.border),
              ),
              child: Row(
                children: <Widget>[
                  InitialsAvatar(initials: clinic.initials, size: 44),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          clinic.displayName,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          clinic.providerType,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const Icon(
                    Icons.chevron_right_rounded,
                    color: AppColors.subtle,
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
