import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/data/appointment_view.dart';
import '../../appointments/models/appointment.dart';
import '../../auth/ui/brand_mark.dart';
import '../../booking/ui/service_doctors_page.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../departments/ui/departments_page.dart';
import '../../marketplace/data/service_category.dart';
import '../../marketplace/models/marketplace.dart';
import 'home_page.dart';

const TextStyle _sectionTitle = TextStyle(
  fontSize: 14,
  fontWeight: FontWeight.w600,
  color: AppColors.text,
);

/// The first screen after signing in, for a build that belongs to one centre.
///
/// Six things, in the order a patient needs them: who I am and where, my next
/// appointment (or the way to book one), the doctors, what the centre sells and
/// for how much, and where the branch is.
class CenterHome extends StatefulWidget {
  const CenterHome({this.onOpenDoctors, this.onOpenBookings, super.key});

  final VoidCallback? onOpenDoctors;
  final VoidCallback? onOpenBookings;

  @override
  State<CenterHome> createState() => _CenterHomeState();
}

class _CenterHomeState extends State<CenterHome> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  ClinicProvider? _provider;
  Cached<ClinicCatalogue>? _catalogue;
  AppointmentView? _next;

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
    final scope = AppScope.of(context);
    final id = AppConfig.centerProviderId.trim();
    try {
      final clinics = await scope.marketplace.providers();
      final match = clinics.value
          .where((ClinicProvider p) => p.id == id)
          .toList();
      final catalogue = await scope.marketplace.catalogue(id);

      AppointmentView? next;
      final upcoming = await scope.appointments.list();
      if (upcoming.value.isNotEmpty) {
        final Appointment first = upcoming.value.first;
        next = await AppointmentPresenter(scope.marketplace).resolve(first);
      }

      if (!mounted) {
        return;
      }
      setState(() {
        _provider = match.isEmpty ? null : match.first;
        _catalogue = catalogue;
        _next = next;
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
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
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
                  const Icon(
                    Icons.storefront_outlined,
                    size: 40,
                    color: AppColors.subtle,
                  ),
                  const SizedBox(height: AppSpacing.md),
                  Text(
                    l10n.t('single.notAvailable'),
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      fontSize: 14,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  OutlinedButton(
                    onPressed: _load,
                    child: Text(l10n.t('common.retry')),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    final catalogue = _catalogue?.value;
    final doctors = catalogue == null
        ? const <CenterDoctor>[]
        : groupDoctors(catalogue, locale);
    final services = <ProviderService>[
      if (catalogue != null)
        for (final ProviderService service in catalogue.services)
          if (catalogue.offerings.any(
            (Offering o) => o.serviceId == service.id,
          ))
            service,
    ];
    final branches = <String, _Branch>{};
    for (final Offering offering
        in catalogue?.offerings ?? const <Offering>[]) {
      final name = (offering.branchName ?? '').trim();
      if (name.isEmpty) {
        continue;
      }
      branches.putIfAbsent(name, () => _Branch(name: name)).add(offering);
    }

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(
              AppSpacing.lg,
              AppSpacing.lg,
              AppSpacing.lg,
              AppSpacing.xxxl,
            ),
            children: <Widget>[
              _Header(name: _patientName()),
              const SizedBox(height: AppSpacing.md),
              Row(
                children: <Widget>[
                  const Icon(
                    Icons.storefront_outlined,
                    size: 16,
                    color: AppColors.primary,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      provider.displayName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: AppColors.primary,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.xl),
              Text(l10n.t('home.nextAppointment'), style: _sectionTitle),
              const SizedBox(height: AppSpacing.sm),
              if (_next == null)
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: widget.onOpenDoctors,
                    child: Text(l10n.t('home.bookNow')),
                  ),
                )
              else
                NextAppointmentCard(
                  view: _next,
                  onOpen: widget.onOpenBookings,
                  actionLabel: l10n.t('home.details'),
                ),
              if (doctors.isNotEmpty) ...<Widget>[
                const SizedBox(height: AppSpacing.xl),
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        l10n.t('home.quickDoctors'),
                        style: _sectionTitle,
                      ),
                    ),
                    TextButton(
                      onPressed: widget.onOpenDoctors,
                      child: Text(l10n.t('home.viewAll')),
                    ),
                  ],
                ),
                SizedBox(
                  height: 134,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: doctors.length,
                    separatorBuilder: (_, __) =>
                        const SizedBox(width: AppSpacing.sm),
                    itemBuilder: (BuildContext context, int index) {
                      final doctor = doctors[index];
                      return _DoctorChip(
                        doctor: doctor,
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => DoctorPage(
                              doctor: doctor,
                              providerName: provider.displayName,
                              catalogue: catalogue!,
                            ),
                          ),
                        ),
                      );
                    },
                  ),
                ),
              ],
              if (services.isNotEmpty) ...<Widget>[
                const SizedBox(height: AppSpacing.xl),
                Text(l10n.t('doctors.services'), style: _sectionTitle),
                const SizedBox(height: AppSpacing.sm),
                _CategoryChips(
                  categories: <String>[
                    for (final String category in serviceCategories)
                      if (services.any(
                        (ProviderService s) => categoryOf(s) == category,
                      ))
                        category,
                  ],
                  selected: null,
                  // A department circle is a shortcut to that department's
                  // doctors, the same screen the departments tab opens. "All"
                  // goes to the whole list of doctors.
                  onSelect: (String? category) {
                    if (category == null) {
                      widget.onOpenDoctors?.call();
                      return;
                    }
                    Navigator.of(context).push(
                      MaterialPageRoute<void>(
                        builder: (_) => DepartmentDoctorsPage(
                          providerId: provider.id,
                          providerName: provider.displayName,
                          category: category,
                          catalogue: catalogue,
                        ),
                      ),
                    );
                  },
                ),
                const SizedBox(height: AppSpacing.sm),
                GridView.count(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  crossAxisCount: 2,
                  mainAxisSpacing: AppSpacing.sm,
                  crossAxisSpacing: AppSpacing.sm,
                  // A fixed height keeps one service a card, not a stretched
                  // banner across the whole row.
                  mainAxisExtent: 66,
                  children: <Widget>[
                    for (final ProviderService service in services)
                      _ServiceTile(
                          name: service.name(locale),
                          price: _lowestPrice(catalogue!, service),
                          currency: _currency(catalogue, service),
                          onTap: () {
                            final forService = catalogue.offerings
                                .where(
                                  (Offering o) => o.serviceId == service.id,
                                )
                                .toList(growable: false);
                            if (forService.isEmpty) {
                              return;
                            }
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => ServiceDoctorsPage(
                                  serviceName: service.name(locale),
                                  providerName: provider.displayName,
                                  offerings: forService,
                                ),
                              ),
                            );
                          },
                        ),
                  ],
                ),
              ],
              if (branches.isNotEmpty) ...<Widget>[
                const SizedBox(height: AppSpacing.xl),
                Text(l10n.t('home.branch'), style: _sectionTitle),
                const SizedBox(height: AppSpacing.sm),
                for (final _Branch branch in branches.values)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                    child: _BranchCard(branch: branch),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  String _patientName() {
    final user = AppScope.of(context).session.user;
    return user == null ? '' : user.name;
  }

  Offering? _cheapestOffering(
    ClinicCatalogue catalogue,
    ProviderService service,
  ) {
    final matching = catalogue.offerings
        .where((Offering offering) => offering.serviceId == service.id)
        .toList();
    if (matching.isEmpty) {
      return null;
    }
    matching.sort(
      (Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor),
    );
    return matching.first;
  }

  int _lowestPrice(ClinicCatalogue catalogue, ProviderService service) =>
      _cheapestOffering(catalogue, service)?.priceMinor ?? 0;

  String _currency(ClinicCatalogue catalogue, ProviderService service) =>
      _cheapestOffering(catalogue, service)?.currency ?? 'EGP';
}

class _Header extends StatelessWidget {
  const _Header({required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Row(
      children: <Widget>[
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                l10n.t('home.welcome'),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
              const SizedBox(height: 2),
              Text(
                name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w700,
                  color: AppColors.text,
                ),
              ),
            ],
          ),
        ),
        const BrandMark(size: 40),
      ],
    );
  }
}

class _DoctorChip extends StatelessWidget {
  const _DoctorChip({required this.doctor, required this.onTap});

  final CenterDoctor doctor;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          width: 148,
          padding: const EdgeInsets.all(AppSpacing.md),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              DoctorAvatar(
                name: doctor.name,
                id: doctor.id,
                gender: doctor.gender,
                photoUrl: doctor.photoUrl,
                size: 40,
              ),
              const SizedBox(height: AppSpacing.sm),
              Text(
                doctor.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppColors.text,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                doctor.subtitle,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 11, color: AppColors.muted),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ServiceTile extends StatelessWidget {
  const _ServiceTile({
    required this.name,
    required this.price,
    required this.currency,
    required this.onTap,
  });

  final String name;
  final int price;
  final String currency;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Material(
      color: AppColors.surfaceAlt,
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.center,
            children: <Widget>[
              Text(
                name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppColors.text,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                price == 0
                    ? l10n.t('booking.free')
                    : l10n.t('doctors.fromPrice', <String, Object?>{
                        'price': formatMoney(price, currency, locale),
                      }),
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppColors.primary,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// One branch of the centre, with only the facts the API actually sent.
class _Branch {
  _Branch({required this.name});

  final String name;
  final Set<String> services = <String>{};

  String? address;
  String? phone;
  String? hours;
  double? lat;
  double? lng;

  void add(Offering offering) {
    services.add(offering.serviceId);
    address ??= _clean(offering.branchAddress);
    phone ??= _clean(offering.branchPhone);
    hours ??= _clean(offering.branchOpeningHours);
    lat ??= offering.branchLat;
    lng ??= offering.branchLng;
  }

  static String? _clean(String? value) {
    final text = (value ?? '').trim();
    return text.isEmpty ? null : text;
  }
}

class _BranchCard extends StatelessWidget {
  const _BranchCard({required this.branch});

  final _Branch branch;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    final details = branch.address != null || branch.hours != null;
    final count = branch.services.length == 1
        ? l10n.t('home.branchServiceOne')
        : l10n.t('home.branchServices', <String, Object?>{
            'count': branch.services.length,
          });

    // Nothing but a name: one line, the way a shop lists its second branch.
    if (!details) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 2),
        child: Row(
          children: <Widget>[
            const Icon(Icons.place_outlined, size: 16, color: AppColors.muted),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                branch.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppColors.text,
                ),
              ),
            ),
            const SizedBox(width: 8),
            Text(
              count,
              style: const TextStyle(fontSize: 11.5, color: AppColors.muted),
            ),
          ],
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: AppColors.primarySoft,
                  borderRadius: BorderRadius.circular(AppRadius.field),
                ),
                child: const Icon(
                  Icons.place_outlined,
                  size: 20,
                  color: AppColors.primary,
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      branch.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w600,
                        color: AppColors.text,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      count,
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (branch.address != null) ...<Widget>[
            const SizedBox(height: AppSpacing.md),
            Text(
              branch.address!,
              style: const TextStyle(fontSize: 13, color: AppColors.text),
            ),
          ],
          if (branch.hours != null) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            Row(
              children: <Widget>[
                const Icon(
                  Icons.schedule_outlined,
                  size: 15,
                  color: AppColors.muted,
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    branch.hours!,
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppColors.muted,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// The centre's categories: a row of round pictures with the name written
/// under each one, "all" first.
///
/// The picture carries no text on it: a name across a face hides the face. The
/// name is a caption under the circle, in the same ink as the rest of the page.
class _CategoryChips extends StatelessWidget {
  const _CategoryChips({
    required this.categories,
    required this.selected,
    required this.onSelect,
  });

  final List<String> categories;
  final String? selected;
  final ValueChanged<String?> onSelect;

  static const double _size = 76;
  static const double _captionGap = 6;
  static const double _captionHeight = 22;

  /// A category's own picture, and a plain green disc for anything the API
  /// sends that is not one of the centre's seven.
  Widget _disc(String? category) {
    final image = categoryImage(category);
    return ClipOval(
      child: SizedBox(
        width: _size,
        height: _size,
        child: image == null
            ? const ColoredBox(color: AppColors.primary)
            : Image.asset(
                image,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) =>
                    const ColoredBox(color: AppColors.primary),
              ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final entries = <MapEntry<String?, String>>[
      MapEntry<String?, String>(null, l10n.t('home.all')),
      for (final String category in categories)
        MapEntry<String?, String>(category, l10n.t('cat.$category')),
    ];

    return SizedBox(
      height: _size + _captionGap + _captionHeight,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.zero,
        itemCount: entries.length,
        separatorBuilder: (_, __) => const SizedBox(width: AppSpacing.md),
        itemBuilder: (BuildContext context, int index) {
          final entry = entries[index];
          final active = entry.key == selected;
          return GestureDetector(
            onTap: () => onSelect(entry.key),
            child: SizedBox(
              width: _size,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  AnimatedScale(
                    scale: active ? 1.04 : 1,
                    duration: const Duration(milliseconds: 200),
                    curve: Curves.easeOutCubic,
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 200),
                      curve: Curves.easeOutCubic,
                      width: _size,
                      height: _size,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: active
                              ? AppColors.primary
                              : Colors.transparent,
                          width: active ? 2.5 : 1,
                        ),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.all(2.5),
                        child: _disc(entry.key),
                      ),
                    ),
                  ),
                  const SizedBox(height: _captionGap),
                  SizedBox(
                    height: _captionHeight,
                    child: Center(
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          entry.value,
                          maxLines: 1,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 12,
                            height: 1.2,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF1F2A33),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
