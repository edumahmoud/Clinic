import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/specialty_art.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/data/provider_specialty.dart';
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
    final String category = categoryOfOffering(catalogue, offering);
    if (category.isEmpty) {
      continue;
    }
    byCategory
        .putIfAbsent(category, () => <String>{})
        .add(offering.doctorProfileId);
  }
  return <String, int>{
    for (final MapEntry<String, Set<String>> entry in byCategory.entries)
      entry.key: entry.value.length,
  };
}

/// The departments the centre actually has, in the order the API lists them,
/// keeping only the ones a doctor is reachable in.
List<String> departmentsOf(ClinicCatalogue catalogue) {
  final counts = departmentDoctorCounts(catalogue);
  return <String>[
    for (final String category in categoriesOf(catalogue))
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
  String category,
) {
  final ids = <String>{
    for (final Offering offering in catalogue.offerings)
      if (categoryOfOffering(catalogue, offering) == category &&
          offering.doctorProfileId.isNotEmpty)
        offering.doctorProfileId,
  };
  // A specialty row names the doctor's own specialty rather than one of their
  // services, so a doctor whose specialty the API sends is reachable from that
  // specialty even when none of their services carry its name.
  final String wanted = category.trim().toLowerCase();
  return groupDoctors(catalogue, locale)
      .where(
        (CenterDoctor doctor) =>
            ids.contains(doctor.id) ||
            (wanted.isNotEmpty &&
                (doctor.specialty ?? '').trim().toLowerCase() == wanted),
      )
      .toList(growable: false);
}

/// Everyone who gives one service.
///
/// The catalogue names the service on every offering, so this is the same
/// question the department screen asks - and it is answered from the catalogue
/// the previous screen already loaded, without a second request. A service
/// nobody is assigned to answers with nobody, never with every doctor in the
/// centre: a list of everybody is the one answer that looks right and is wrong.
List<CenterDoctor> doctorsForService(
  ClinicCatalogue catalogue,
  String locale,
  String serviceId,
) {
  final String wanted = serviceId.trim();

  if (wanted.isEmpty) {
    return const <CenterDoctor>[];
  }

  return groupDoctors(catalogue, locale)
      .where(
        (CenterDoctor doctor) => doctor.offerings.any(
          (Offering offering) => offering.serviceId == wanted,
        ),
      )
      .toList(growable: false);
}

/// The centre's specialties with the number of doctors each one actually opens.
///
/// The platform counts a specialty's doctors from the doctors' affiliations, which
/// counts a doctor whose only offering on the specialty is retired: the disc said
/// «طبيبان» and the tap opened one. The number printed here is the length of the
/// list the tap opens - the same catalogue, the same filter - so a disc can never
/// promise more doctors than it can show. A specialty with nobody reachable keeps
/// its row and says so, because the centre added it before it added its doctors.
List<ProviderSpecialty> specialtiesWithLiveCounts(
  List<ProviderSpecialty> specialties,
  ClinicCatalogue? catalogue,
  String locale,
) {
  if (catalogue == null) {
    return specialties;
  }

  return <ProviderSpecialty>[
    for (final ProviderSpecialty specialty in specialties)
      ProviderSpecialty(
        id: specialty.id,
        name: specialty.name,
        sortOrder: specialty.sortOrder,
        photoUrl: specialty.photoUrl,
        doctorsCount: doctorsInCategory(catalogue, locale, specialty.name).length,
      ),
  ];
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

class _DepartmentsPageState extends State<DepartmentsPage>
    with AutoRefresh<DepartmentsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

  /// The departments the API names, from the same route the home reads. The
  /// tab used to work them out from the offerings alone, so a catalogue whose
  /// offerings the app could not place left the tab empty while the home, on
  /// the very same centre, showed seven departments.
  List<ServiceCategory> _departments = const <ServiceCategory>[];

  /// The specialties the API names, which is what this tab is now: a row per
  /// specialty with its own count, and the ones nobody works in left out.
  List<ProviderSpecialty> _specialties = const <ProviderSpecialty>[];

  /// The departments route failed. The tab says so, and falls back to the
  /// departments the catalogue names rather than showing nothing.
  bool _categoriesFailed = false;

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

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    final repository = AppScope.of(context).marketplace;
    // Three reads, fired together. Asked one after another, a route that never
    // answers held the tab on its four skeleton cards while the other two
    // waited their turn behind it; together, the tab settles in one wait.
    //
    // The specialties route is the tab's own data. A centre whose categories
    // route answers nothing falls back to the departments its offerings name,
    // so the tab is never empty on a centre that has doctors.
    List<ProviderSpecialty>? specialties;
    List<ServiceCategory>? categories;
    Cached<ClinicCatalogue>? catalogue;
    Object? failure;
    await Future.wait<void>(<Future<void>>[
      () async {
        try {
          specialties = await repository.specialties(
            widget.providerId,
            strict: true,
          );
        } catch (error) {
          failure ??= error;
        }
      }(),
      () async {
        try {
          categories = await repository.categories(
            widget.providerId,
            strict: true,
          );
        } catch (error) {
          failure ??= error;
        }
      }(),
      () async {
        try {
          catalogue = await repository.catalogue(widget.providerId);
        } catch (error) {
          failure ??= error;
        }
      }(),
    ]);
    if (!mounted) {
      return;
    }
    // Nothing answered at all: that is a failure, and the screen says so with
    // the API's own reason and a retry. One answer is enough to draw the tab,
    // and the note under it says which part could not be refreshed.
    final bool answered =
        specialties != null || categories != null || catalogue != null;
    if (quiet && !answered) {
      // A quiet refresh that heard nothing leaves the tab as it is.
      return;
    }
    setState(() {
      _specialties = specialties ?? const <ProviderSpecialty>[];
      _departments = categories ?? const <ServiceCategory>[];
      _categoriesFailed = specialties == null && categories == null;
      _catalogue = catalogue;
      _error = answered ? null : failure;
      _loading = false;
    });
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
    final counts = catalogue == null
        ? const <String, int>{}
        : departmentDoctorCounts(catalogue);
    // The API's own departments; a centre whose categories route answers
    // nothing falls back to the departments its offerings name, so the tab
    // still shows what the home shows.
    // Every specialty the centre named, including the ones no doctor is
    // attached to yet: the centre adds its specialties first and its doctors
    // after, and a row that stays hidden until somebody is affiliated reads as
    // "I added it and the app lost it". The card says how many doctors it has,
    // and the specialty's own page says the same when the answer is none.
    final List<ProviderSpecialty> specialties = _specialties;
    final List<_Department> departments = specialties.isNotEmpty
        ? <_Department>[
            for (final ProviderSpecialty row in specialties)
              _Department(
                name: row.name,
                doctors: row.doctorsCount,
                services: 0,
                photoUrl: row.photoUrl,
              ),
          ]
        : _departments.isNotEmpty
        ? <_Department>[
            for (final ServiceCategory department in _departments)
              _Department(
                name: department.name,
                doctors: counts[department.name] ?? 0,
                services: department.servicesCount,
              ),
          ]
        : <_Department>[
            for (final String name in catalogue == null
                ? const <String>[]
                : departmentsOf(catalogue))
              _Department(name: name, doctors: counts[name] ?? 0, services: 0),
          ];

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('departments.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : departments.isEmpty
            ? EmptyView(
                title: l10n.t('departments.empty'),
                // A tab that says "no departments yet" when the request failed
                // is a lie the patient cannot tell from the truth. This says
                // what happened, and offers the retry.
                body: _categoriesFailed ||
                        _catalogue == null ||
                        (_catalogue?.isStale ?? false)
                    ? l10n.t('departments.emptyFailed')
                    : l10n.t('departments.noneBody'),
                icon: Icons.grid_view_rounded,
                // A centre that has added nothing yet has nothing to retry:
                // the button belongs to the failure, not to the emptiness.
                actionLabel: _categoriesFailed ||
                        _catalogue == null ||
                        (_catalogue?.isStale ?? false)
                    ? l10n.t('common.retry')
                    : null,
                onAction: _categoriesFailed ||
                        _catalogue == null ||
                        (_catalogue?.isStale ?? false)
                    ? _load
                    : null,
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
                    if (_categoriesFailed)
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                        child: Text(
                          l10n.t('departments.staleNote'),
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.caution,
                          ),
                        ),
                      ),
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
                        for (final _Department department in departments)
                          _DepartmentCard(
                            category: department.name,
                            doctors: department.doctors,
                            services: department.services,
                            photoUrl: department.photoUrl,
                            // A failed catalogue read no longer empties the tab, so
                            // the card opens only when there is a catalogue to open.
                            onTap: () {
                              final ClinicCatalogue? known = catalogue;

                              if (known != null) {
                                _open(department.name, known);
                              }
                            },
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

/// One department on the tab: the name the centre gave it, the doctors the
/// catalogue can place in it, and the count the API sent for it.
class _Department {
  const _Department({
    required this.name,
    required this.doctors,
    required this.services,
    this.photoUrl,
  });

  final String name;
  final int doctors;
  final int services;

  /// The picture the centre set for this department, when the row is one of its
  /// own specialties: null for a department the catalogue names by itself.
  final String? photoUrl;
}

class _DepartmentCard extends StatelessWidget {
  const _DepartmentCard({
    required this.category,
    required this.doctors,
    required this.services,
    required this.onTap,
    this.photoUrl,
  });

  final String category;
  final int doctors;
  final int services;
  final String? photoUrl;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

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
                  child: SpecialtyArt(
                    photoUrl: photoUrl,
                    size: 96,
                    iconSize: 36,
                  ),
                ),
                const SizedBox(height: 8),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    category,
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
                  // The doctors the catalogue can place; otherwise the count
                  // the API itself sent for the department.
                  // A specialty's row counts doctors even when the count is
                  // zero; a service department's row counts services.
                  services > 0
                      ? l10n.t('departments.servicesCount', <String, Object?>{
                          'count': services,
                        })
                      : doctorCountLabel(l10n, doctors),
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

class _DepartmentDoctorsPageState extends State<DepartmentDoctorsPage>
    with AutoRefresh<DepartmentDoctorsPage> {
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

  @override
  Future<void> refreshQuietly() => _load(quiet: true);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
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
    final locale = Localizations.localeOf(context).languageCode;
    final catalogue = _catalogue?.value;
    final doctors = catalogue == null
        ? const <CenterDoctor>[]
        : doctorsInCategory(catalogue, locale, widget.category);

    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.categoryName ?? widget.category,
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

/// One service's doctors.
///
/// The screen a service disc on the home opens: the doctors the centre assigned
/// that service to, drawn with the same card as the doctors tab so a doctor
/// looks the same wherever a patient meets them. A service with nobody assigned
/// says so, in the patient's own words, instead of showing every doctor in the
/// centre.
class OfferingDoctorsPage extends StatefulWidget {
  const OfferingDoctorsPage({
    required this.providerId,
    required this.serviceId,
    required this.serviceName,
    this.providerName,
    this.catalogue,
    super.key,
  });

  final String providerId;

  /// The service the patient tapped, as the catalogue names it.
  final String serviceId;

  /// Its name, for the title: the patient came here from the disc that carried it.
  final String serviceName;

  final String? providerName;

  /// The catalogue the previous screen already loaded. Given one, this screen
  /// opens filled instead of loading the same thing again.
  final ClinicCatalogue? catalogue;

  @override
  State<OfferingDoctorsPage> createState() => _OfferingDoctorsPageState();
}

class _OfferingDoctorsPageState extends State<OfferingDoctorsPage> {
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
        : doctorsForService(catalogue, locale, widget.serviceId);

    return Scaffold(
      appBar: AppBar(title: Text(widget.serviceName)),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : doctors.isEmpty
            ? EmptyView(
                title: l10n.t('services.noDoctors'),
                body: l10n.t('services.noDoctorsBody'),
                icon: Icons.medical_services_outlined,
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
