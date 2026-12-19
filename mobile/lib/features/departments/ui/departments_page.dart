import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/data/service_category.dart';
import '../../marketplace/models/marketplace.dart';

/// How many doctors give a service in each of the centre's departments.
///
/// A doctor counts once per department however many services they give there,
/// which is what a person reading the card expects.
Map<String, int> departmentDoctorCounts(ClinicCatalogue catalogue) {
  final Map<String, Set<String>> byCategory = <String, Set<String>>{};
  for (final Offering offering in catalogue.offerings) {
    final ProviderService? service = catalogue.serviceFor(offering);
    if (service == null || offering.doctorProfileId.isEmpty) {
      continue;
    }
    byCategory
        .putIfAbsent(categoryOf(service), () => <String>{})
        .add(offering.doctorProfileId);
  }
  return <String, int>{
    for (final MapEntry<String, Set<String>> entry in byCategory.entries)
      entry.key: entry.value.length,
  };
}

/// The departments the centre actually has, in the client's order: the seven
/// categories that at least one service falls under.
List<String> departmentsOf(ClinicCatalogue catalogue) {
  final counts = departmentDoctorCounts(catalogue);
  return <String>[
    for (final String category in serviceCategories)
      if ((counts[category] ?? 0) > 0) category,
  ];
}

/// Everyone who gives a service that belongs to [category].
///
/// A department the API named carries its own [name]: those services are found
/// by the name the centre typed, and the slug is only the fallback for a
/// department the app grouped itself.
List<CenterDoctor> doctorsInCategory(
  ClinicCatalogue catalogue,
  String locale,
  String category, {
  String? name,
}) {
  final String wanted = (name ?? '').trim().toLowerCase();
  bool matches(ProviderService service) {
    if (wanted.isEmpty) {
      return categoryOf(service) == category;
    }
    return service.nameAr.toLowerCase().contains(wanted) ||
        service.nameEn.toLowerCase().contains(wanted);
  }

  final ids = <String>{
    for (final Offering offering in catalogue.offerings)
      if (catalogue.serviceFor(offering) != null &&
          matches(catalogue.serviceFor(offering)!) &&
          offering.doctorProfileId.isNotEmpty)
        offering.doctorProfileId,
  };
  return groupDoctors(catalogue, locale)
      .where((CenterDoctor doctor) => ids.contains(doctor.id))
      .toList(growable: false);
}

/// "٣ أطباء", "طبيب واحد", "مفيش أطباء" — Arabic counts its nouns by number.
String doctorCountLabel(L10n l10n, int count) {
  if (count <= 0) {
    return l10n.t('departments.countNone');
  }
  if (count == 1) {
    return l10n.t('departments.countOne');
  }
  if (count == 2) {
    return l10n.t('departments.countTwo');
  }
  final String key = count <= 10
      ? 'departments.countMany'
      : 'departments.countOther';
  return l10n.t(key, <String, Object?>{'count': '$count'});
}

/// The centre's departments as cards: the department's own picture, its name,
/// and how many doctors work in it. Tapping one opens its doctors.
class DepartmentsPage extends StatefulWidget {
  const DepartmentsPage({
    required this.providerId,
    this.providerName,
    super.key,
  });

  final String providerId;
  final String? providerName;

  @override
  State<DepartmentsPage> createState() => _DepartmentsPageState();
}

class _DepartmentsPageState extends State<DepartmentsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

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
      final catalogue = await AppScope.of(context).marketplace
          .catalogue(widget.providerId);
      if (!mounted) {
        return;
      }
      setState(() {
        _catalogue = catalogue;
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

  void _open(String category, ClinicCatalogue catalogue) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => DepartmentDoctorsPage(
          providerId: widget.providerId,
          providerName: widget.providerName,
          category: category,
          catalogue: catalogue,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final catalogue = _catalogue?.value;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('departments.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : catalogue == null || departmentsOf(catalogue).isEmpty
            ? EmptyView(
                title: l10n.t('departments.empty'),
                body: l10n.t('clinics.emptyBody'),
                icon: Icons.grid_view_rounded,
              )
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxxl,
                  ),
                  children: <Widget>[
                    if (_catalogue?.isStale ?? false) const CachedBanner(),
                    Text(
                      l10n.t('departments.subtitle'),
                      style: const TextStyle(
                        fontSize: 13,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    GridView.count(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      crossAxisCount: 2,
                      mainAxisSpacing: AppSpacing.md,
                      crossAxisSpacing: AppSpacing.md,
                      mainAxisExtent: 196,
                      children: <Widget>[
                        for (final String category in departmentsOf(catalogue))
                          _DepartmentCard(
                            category: category,
                            doctors:
                                departmentDoctorCounts(catalogue)[category] ??
                                0,
                            onTap: () => _open(category, catalogue),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
      ),
    );
  }
}

class _DepartmentCard extends StatelessWidget {
  const _DepartmentCard({
    required this.category,
    required this.doctors,
    required this.onTap,
  });

  final String category;
  final int doctors;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final image = categoryImage(category);

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          decoration: BoxDecoration(
            color: AppColors.background,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          clipBehavior: Clip.antiAlias,
          child: Padding(
            padding: const EdgeInsets.symmetric(
              horizontal: AppSpacing.sm,
              vertical: AppSpacing.md,
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: <Widget>[
                // A round picture, and the name under it: the same shape as the
                // strip on the home page, only bigger.
                ClipOval(
                  child: SizedBox(
                    width: 96,
                    height: 96,
                    child: image == null
                        ? const ColoredBox(color: AppColors.primary)
                        : Image.asset(
                            image,
                            fit: BoxFit.cover,
                            errorBuilder: (_, __, ___) =>
                                const ColoredBox(color: AppColors.primary),
                          ),
                  ),
                ),
                const SizedBox(height: 8),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    l10n.t(categoryLabelKey(category)),
                    maxLines: 1,
                    style: const TextStyle(
                      fontSize: 14,
                      height: 1.2,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFF1F2A33),
                    ),
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  doctorCountLabel(l10n, doctors),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 12, color: AppColors.muted),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// One department's doctors. Same card as the doctors tab, so a doctor looks
/// the same wherever you meet them.
class DepartmentDoctorsPage extends StatefulWidget {
  const DepartmentDoctorsPage({
    required this.providerId,
    required this.category,
    this.categoryName,
    this.providerName,
    this.catalogue,
    super.key,
  });

  final String providerId;
  final String category;

  /// The department's name as the API sent it. Given one, the screen is titled
  /// with it and finds the department's services by that name.
  final String? categoryName;
  final String? providerName;

  /// The catalogue the previous screen already loaded. Given one, this screen
  /// opens filled instead of loading the same thing again.
  final ClinicCatalogue? catalogue;

  @override
  State<DepartmentDoctorsPage> createState() => _DepartmentDoctorsPageState();
}

class _DepartmentDoctorsPageState extends State<DepartmentDoctorsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

  @override
  void initState() {
    super.initState();
    if (widget.catalogue != null) {
      _catalogue = Cached<ClinicCatalogue>(widget.catalogue!);
      _loading = false;
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      if (widget.catalogue == null) {
        _load();
      }
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final catalogue = await AppScope.of(context).marketplace
          .catalogue(widget.providerId);
      if (!mounted) {
        return;
      }
      setState(() {
        _catalogue = catalogue;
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
    final catalogue = _catalogue?.value;
    final doctors = catalogue == null
        ? const <CenterDoctor>[]
        : doctorsInCategory(
            catalogue,
            locale,
            widget.category,
            name: widget.categoryName,
          );

    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.categoryName ?? l10n.t(categoryLabelKey(widget.category)),
        ),
      ),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : doctors.isEmpty
            ? EmptyView(
                title: l10n.t('doctors.empty'),
                body: l10n.t('departments.emptyBody'),
                icon: Icons.groups_outlined,
              )
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.md,
                    AppSpacing.lg,
                    AppSpacing.xxxl,
                  ),
                  children: <Widget>[
                    if (_catalogue?.isStale ?? false) const CachedBanner(),
                    DoctorGrid(
                      cards: <Widget>[
                        for (final CenterDoctor doctor in doctors)
                          DoctorCard(
                            doctor: doctor,
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => DoctorPage(
                                  doctor: doctor,
                                  providerName:
                                      widget.providerName ??
                                      AppConfig.brandName,
                                  catalogue: catalogue!,
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
      ),
    );
  }
}
