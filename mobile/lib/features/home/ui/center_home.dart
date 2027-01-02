import 'dart:ui' show lerpDouble;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/media.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/category_placeholder.dart';
import '../../../core/widgets/specialty_art.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../../appointments/data/appointment_view.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../booking/ui/slot_picker_page.dart';
import '../../appointments/models/appointment.dart';
import 'queue_strip.dart';
import '../../auth/ui/brand_mark.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/models/banner.dart';
import '../../marketplace/data/provider_specialty.dart';
import '../../departments/ui/departments_page.dart';
import '../../marketplace/data/service_category.dart';
import '../../marketplace/models/branch.dart';
import '../../marketplace/models/marketplace.dart';
import '../../marketplace/ui/branch_page.dart';
import '../../marketplace/ui/branches_page.dart';
import 'home_page.dart';

/// The air around a section's title, the same above it and below it, and the
/// same for every section: a title that sat closer to the cards under it than
/// to the card above read as if it belonged to the row below.
const double _sectionGap = AppSpacing.md;

/// A section's own line: its name, and the way to the whole list at the far end
/// of the same line - the left end on an Arabic screen. One widget for every
/// section, so no section keeps a «عرض الكل» at its foot while another carries
/// it up in its header.
class _SectionHeader extends StatelessWidget {
  const _SectionHeader({required this.title, this.onViewAll, super.key});

  final String title;
  final VoidCallback? onViewAll;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Row(
      children: <Widget>[
        Expanded(child: Text(title, style: _sectionTitle)),
        if (onViewAll != null)
          TextButton(
            onPressed: onViewAll,
            style: TextButton.styleFrom(
              // The header is a line of text, not a bar: the link sits on the
              // same baseline as the title.
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
              // The link's box is the title's own line: a taller button would
              // push the cards away from the title while the card above kept
              // its own gap.
              minimumSize: const Size(0, 20),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              visualDensity: VisualDensity.compact,
            ),
            child: Text(l10n.t('home.viewAll')),
          ),
      ],
    );
  }
}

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

class _CenterHomeState extends State<CenterHome>
    with AutoRefresh<CenterHome> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  ClinicProvider? _provider;
  Cached<ClinicCatalogue>? _catalogue;
  List<ServiceCategory> _departments = const <ServiceCategory>[];

  /// The centre's own branches, as the branches route returns them: the rows
  /// the console shows, whether or not anything is sold at them yet.
  List<Branch> _branches = const <Branch>[];

  /// The centre's specialties, which is what the row under the doctors shows.
  List<ProviderSpecialty> _specialties = const <ProviderSpecialty>[];

  /// Every upcoming visit, nearest first. The home shows them as a row of
  /// cards the patient can swipe through; one visit is a single card.
  List<AppointmentView> _upcoming = const <AppointmentView>[];

  /// The centre's banners, and whether its manager has the section switched on.
  /// Empty or switched off and the home draws no banner block at all.
  HomeBanners _banners = const HomeBanners.none();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  /// A banner's tap: the doctor it names, the service it names, or nothing at
  /// all. An id the catalogue no longer carries is a tap that does nothing,
  /// not a page that opens empty.
  void _openBanner(HomeBanner banner) {
    final ClinicCatalogue? catalogue = _catalogue?.value;
    final ClinicProvider? provider = _provider;
    if (catalogue == null || provider == null) {
      return;
    }
    final String locale = Localizations.localeOf(context).languageCode;
    if (banner.opensDoctor) {
      final String id = (banner.targetId ?? '').trim();
      for (final CenterDoctor doctor in groupDoctors(catalogue, locale)) {
        if (doctor.id != id) {
          continue;
        }
        Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => DoctorPage(
              doctor: doctor,
              providerName: provider.displayName,
              catalogue: catalogue,
            ),
          ),
        );
        return;
      }
      return;
    }
    if (banner.opensOffering) {
      final String id = (banner.targetId ?? '').trim();
      for (final Offering offering in catalogue.offerings) {
        if (offering.id != id) {
          continue;
        }
        Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => SlotPickerPage(
              offering: offering,
              providerName: provider.displayName,
              serviceName:
                  catalogue.serviceFor(offering)?.name(locale) ?? '',
            ),
          ),
        );
        return;
      }
    }
  }

  /// The appointment on the card, opened on its own page; coming back reloads
  /// the home, because the visit may have been moved or cancelled from there.
  Future<void> _openNext(AppointmentView view) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => BookingDetailsPage(appointmentId: view.appointment.id),
      ),
    );
    if (mounted) {
      await _load();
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
    final scope = AppScope.of(context);
    final id = AppConfig.centerProviderId.trim();
    try {
      // The centre's name, its catalogue and the patient's next visit do not
      // depend on each other, so they are asked for at once: the home opens on
      // one round trip instead of three in a row.
      final List<Object> answers = await Future.wait<Object>(<Future<Object>>[
        scope.marketplace.providers(),
        scope.marketplace.catalogue(id),
        scope.appointments.list(),
        // The departments are their own request, and their failure is not the
        // page's: the row falls back to the services the catalogue carries.
        scope.marketplace
            .categories(id)
            .catchError((Object _) => const <ServiceCategory>[]),
        // The specialties are the row the patient sees: the centre's own
        // words for what it treats, with how many doctors are reachable in
        // each. Its failure is not the page's either.
        scope.marketplace
            .specialties(id)
            .catchError((Object _) => const <ProviderSpecialty>[]),
        // The branches are the centre's own rows, not a view of its offers: a
        // branch it has added and priced nothing at yet is still a branch, and
        // the console lists it. Its failure is not the page's either.
        scope.marketplace
            .branches(id)
            .catchError((Object _) => const <Branch>[]),
        // The banners are the console's: a centre whose API does not answer the
        // route yet, or whose manager switched the section off, gets none - and
        // the home looks exactly as it did before banners existed.
        scope.marketplace
            .banners(id)
            .catchError((Object _) => const HomeBanners.none()),
      ]);
      final clinics = answers[0] as Cached<List<ClinicProvider>>;
      final catalogue = answers[1] as Cached<ClinicCatalogue>;
      final upcoming = answers[2] as Cached<List<Appointment>>;
      final departments = answers[3] as List<ServiceCategory>;
      final specialties = answers[4] as List<ProviderSpecialty>;
      final branches = answers[5] as List<Branch>;
      final banners = answers[6] as HomeBanners;
      final match = clinics.value
          .where((ClinicProvider p) => p.id == id)
          .toList();

      // Nearest first, whatever order the API answered in, and each with the
      // names the patient recognises.
      final List<Appointment> sorted = <Appointment>[...upcoming.value]
        ..sort(
          (Appointment a, Appointment b) => a.startsAt.compareTo(b.startsAt),
        );
      final AppointmentPresenter presenter = AppointmentPresenter(
        scope.marketplace,
        Localizations.localeOf(context).languageCode,
      );
      final List<AppointmentView> views = <AppointmentView>[
        for (final Appointment visit in sorted.take(5))
          await presenter.resolve(visit),
      ];

      if (!mounted) {
        return;
      }
      setState(() {
        _provider = match.isEmpty ? null : match.first;
        _catalogue = catalogue;
        _departments = departments;
        _specialties = specialties;
        _branches = branches;
        _banners = banners;
        _upcoming = views;
        _error = match.isEmpty ? StateError('provider_missing') : null;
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

    // A banner with no picture is not a banner: it is skipped rather than drawn
    // as an empty frame, and a centre whose banners all lack one has no section
    // at all.
    final List<HomeBanner> banners = <HomeBanner>[
      for (final HomeBanner banner in _banners.banners)
        if ((mediaUrl(banner.imageUrl) ?? '').isNotEmpty) banner,
    ];
    final services = <ProviderService>[
      if (catalogue != null)
        for (final ProviderService service in catalogue.services)
          if (catalogue.offerings.any(
            (Offering o) => o.serviceId == service.id,
          ))
            service,
    ];
    // Every specialty the centre named, including one no doctor is attached to
    // yet: the centre adds its specialties first and its doctors after, and a
    // row that stays hidden until somebody is affiliated reads as a lost row.
    // The number under each disc is the length of the list its tap opens, not
    // the platform's affiliation count: a doctor whose offering is retired is
    // not a doctor the patient can reach.
    final specialties = specialtiesWithLiveCounts(
      _specialties,
      catalogue,
      locale,
    );
    // The categories the services themselves name, which is the last fallback
    // and often empty: a service with no category used to leave the row blank
    // under a title that promised one.
    final serviceCategories = <String>[
      for (final String category
          in catalogue == null ? const <String>[] : categoriesOf(catalogue))
        if (services.any((ProviderService s) => categoryOf(s) == category))
          category,
    ];
    final branches = <String, _Branch>{};
    for (final Branch row in _branches) {
      final String name = row.name.trim();
      if (name.isEmpty) {
        continue;
      }
      branches.putIfAbsent(name, () => _Branch(name: name)).fill(row);
    }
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
          child: CustomScrollView(
            slivers: <Widget>[
              _HomeHeaderSliver(name: _patientName()),
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(
                  0,
                  AppSpacing.lg,
                  0,
                  // Room under the last card so the bar never sits on it, and no
                  // more: the page ends at the card, not in a band of white.
                  AppSpacing.xxxl,
                ),
                sliver: SliverList(
                  delegate: SliverChildListDelegate(_padded(<Widget>[
                    const SizedBox.shrink(),
                    // No heading over the card, and no gap of its own either: it
                    // says «موعدك القادم» in its own header line, and the header's
                    // own margin is the only space between the two.
                    if (_upcoming.isEmpty)
                      NextAppointmentCard(
                        view: null,
                        onOpen: widget.onOpenDoctors,
                      )
                    else if (_upcoming.length == 1)
                      // One visit: the card it has always been, with nothing
                      // to swipe and no indicator under it.
                      NextAppointmentCard(
                        view: _upcoming.first,
                        // «التفاصيل» on this card is about *this* visit, so it
                        // opens that visit. Sending the patient to the bookings
                        // list and leaving him to find the same card again was
                        // the card promising one thing and doing another.
                        onOpen: () => _openNext(_upcoming.first),
                        actionLabel: l10n.t('home.details'),
                      )
                    else
                      _NextAppointmentRow(
                        views: _upcoming,
                        onOpen: _openNext,
                        actionLabel: l10n.t('home.details'),
                      ),
                    // Once the patient is in the building, the card is followed by
                    // the one thing he wants to know: his place, and how long. It
                    // asks again every minute and takes itself away when the visit
                    // is over - the visit stays in his history either way.
                    if (_upcoming.isNotEmpty &&
                        (_upcoming.first.appointment.status == 'checked_in' ||
                            _upcoming.first.appointment.status == 'in_progress'))
                      QueueStrip(
                        load: () => AppScope.of(context)
                            .appointments
                            .queue(_upcoming.first.appointment.id),
                      ),
                    // The centre's own pictures, directly above the doctors:
                    // nothing at all when it has none.
                    if (_banners.enabled && banners.isNotEmpty) ...<Widget>[
                      const SizedBox(height: _sectionGap),
                      _BannersRow(banners: banners, onOpen: _openBanner),
                    ],
                    if (doctors.isNotEmpty) ...<Widget>[
                      const SizedBox(height: _sectionGap),
                      _SectionHeader(
                        title: l10n.t('home.quickDoctors'),
                        onViewAll: widget.onOpenDoctors,
                      ),
                      const SizedBox(height: _sectionGap),
                      // One doctor wears the same tile the lists use, in the first
                      // column of the grid, so the row reads as a grid with one card
                      // in it rather than a card floating in an empty band.
                      if (doctors.length == 1)
                        // The same end margin the row carries, so the one card keeps clear
                        // of the glass instead of touching the frame.
                        Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: AppSpacing.sm,
                          ),
                          child: DoctorGrid(
                          cards: <Widget>[
                            DoctorCard(
                              doctor: doctors.first,
                              cardColor: doctors.first.cardColor,
                              onTap: () => Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => DoctorPage(
                                    doctor: doctors.first,
                                    providerName: provider.displayName,
                                    catalogue: catalogue!,
                                  ),
                                ),
                              ),
                            ),
                          ],
                          ),
                        )
                      else
                        // The row takes the height of its tallest card instead of a
                        // number: the card is its picture plus its own two lines, and
                        // a fixed height left an empty band under the shorter names.
                        _DoctorsRow(
                          doctors: doctors,
                          onOpen: (CenterDoctor doctor) {
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => DoctorPage(
                                  doctor: doctor,
                                  providerName: provider.displayName,
                                  catalogue: catalogue!,
                                ),
                              ),
                            );
                          },
                        ),
                    ],
                    if (specialties.isNotEmpty ||
                        _departments.isNotEmpty ||
                        serviceCategories.isNotEmpty) ...<Widget>[
                      const SizedBox(height: _sectionGap),
                      Text(l10n.t('departments.title'), style: _sectionTitle),
                      const SizedBox(height: _sectionGap),
                      // The specialties the API names, in the centre's own order.
                      // A centre whose API does not answer with them yet falls back
                      // to the departments the catalogue carries, and then to the
                      // categories its services name. When all three are empty the
                      // whole section goes: a title over white space is worse than
                      // no section.
                      if (specialties.isNotEmpty)
                        _SpecialtyRow(
                          specialties: specialties,
                          onSelect: (ProviderSpecialty specialty) {
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => DepartmentDoctorsPage(
                                  providerId: provider.id,
                                  providerName: provider.displayName,
                                  category: specialty.name,
                                  categoryName: specialty.name,
                                  catalogue: catalogue,
                                ),
                              ),
                            );
                          },
                        )
                      else if (_departments.isNotEmpty)
                        _DepartmentRow(
                          departments: _departments,
                          onSelect: (ServiceCategory department) {
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => DepartmentDoctorsPage(
                                  providerId: provider.id,
                                  providerName: provider.displayName,
                                  category: department.name,
                                  categoryName: department.name,
                                  catalogue: catalogue,
                                ),
                              ),
                            );
                          },
                        )
                      else
                        _CategoryChips(
                          categories: serviceCategories,
                          selected: null,
                          // A department circle is a shortcut to that department's
                          // doctors, the same screen the departments tab opens.
                          onSelect: (String? category) {
                            if (category == null) {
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
                    ],
                    if (services.isNotEmpty) ...<Widget>[
                      const SizedBox(height: _sectionGap),
                      Text(l10n.t('home.services'), style: _sectionTitle),
                      const SizedBox(height: _sectionGap),
                      // The services as the discs the specialties row uses: a round
                      // picture, the name under it, the price with it. It sits under
                      // «التخصصات» so the page reads as one family of circles.
                      _ServiceDiscsRow(
                        services: services,
                        locale: locale,
                        // A service opens the doctors who give it, never the whole
                        // centre: the catalogue names the service on every offering,
                        // so the answer is already on this screen.
                        onOpen: (ProviderService service) {
                          Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => OfferingDoctorsPage(
                                providerId: provider.id,
                                serviceId: service.id,
                                serviceName: service.name(locale),
                                providerName: provider.displayName,
                                catalogue: catalogue,
                              ),
                            ),
                          );
                        },
                      ),
                    ],
                    if (branches.isNotEmpty) ...<Widget>[
                      const SizedBox(height: _sectionGap),
                      _SectionHeader(
                        key: const Key('home-header-branches'),
                        title: l10n.t('home.branch'),
                        onViewAll: branches.length > 1
                            ? () => Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) =>
                                      BranchesPage(providerId: provider.id),
                                ),
                              )
                            : null,
                      ),
                      const SizedBox(height: _sectionGap),
                      for (final _Branch branch in branches.values)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                          child: _BranchCard(
                            branch: branch,
                            onTap: () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => BranchPage(
                                  providerName: provider.displayName,
                                  name: branch.name,
                                  address: branch.address,
                                  phone: branch.phone,
                                  hours: branch.hours,
                                  week: branch.week,
                                  days: branch.days,
                                ),
                              ),
                            ),
                          ),
                        ),
                    ],
                  ])),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Every child of the page keeps its white gutter; the doctors row is the one
  /// child that goes edge to edge, so the cards run to the glass and dissolve
  /// into the white that is drawn over them.
  List<Widget> _padded(List<Widget> children) {
    return <Widget>[
      for (final Widget child in children)
        // The three rows of cards and discs carry their own margin - the fade's own
        // width - so they are not padded twice and their first item lines up with the
        // doctors row's first card.
        if (child is _DoctorsRow ||
            child is _SpecialtyRow ||
            child is _ServiceDiscsRow)
          child
        else
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
            child: child,
          ),
    ];
  }

  String _patientName() {
    final user = AppScope.of(context).session.user;
    return user == null ? '' : user.name;
  }
}

/// The home's header: the greeting and the patient's name on one side, the
/// centre's lockup on the other.
///
/// It stays on screen when the page scrolls and shrinks as it goes: the lockup
/// takes 87% of the bar's height (84 on the expanded header, 49 pinned), the name
/// comes down from 17 to 14.5, and the greeting line
/// steps out of the way once there is no room for it. The patient asked for it
/// to stay put rather than leave the screen, so it is pinned, never gone.
class _HomeHeaderSliver extends StatelessWidget {
  const _HomeHeaderSliver({required this.name});

  final String name;

  static const double expandedHeight = 96;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final double status = MediaQuery.paddingOf(context).top;

    return SliverAppBar(
      pinned: true,
      primary: true,
      expandedHeight: expandedHeight,
      backgroundColor: AppColors.background,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0,
      automaticallyImplyLeading: false,
      flexibleSpace: LayoutBuilder(
        builder: (BuildContext context, BoxConstraints constraints) {
          final double rest = expandedHeight + status;
          final double shrunk = status + kToolbarHeight;
          final double span = rest - shrunk;
          final double t = span <= 0
              ? 1
              : ((rest - constraints.maxHeight) / span).clamp(0.0, 1.0);

          final double barHeight = constraints.maxHeight - status;
          // The lockup's share of the bar, not a number of its own: the same
          // proportion holds when the header is expanded and when it is pinned, so
          // the mark grows with the room the header already has instead of being a
          // stamp that reads small on one phone and crowds the name on another.
          final double mark = barHeight * 0.87;
          final double nameSize = lerpDouble(17, 14.5, t)!;
          // The greeting is the first thing to go: a pinned bar has room for
          // the name and the lockup, not for three lines of text.
          final double greeting = (1 - t * 2.4).clamp(0.0, 1.0);
          // The greeting sits above the name, so the name's own line is below the
          // middle of the bar: the lockup drops by that half-line to sit level with
          // it, and comes back to the middle when the bar pins and the greeting
          // steps out. A number of its own, not a nudge: it follows the line the
          // name is drawn on.
          final double markShift = 10 * greeting;

          return Container(
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                begin: AlignmentDirectional.topStart,
                end: AlignmentDirectional.bottomEnd,
                colors: <Color>[Color(0x5588D5C9), Color(0x00FFFFFF)],
              ),
            ),
            child: Stack(
              children: <Widget>[
                Positioned.fill(
                  top: status,
                  child: Padding(
                    padding: EdgeInsetsDirectional.only(
                      start: AppSpacing.lg,
                      end: mark + AppSpacing.lg * 2,
                    ),
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          if (greeting > 0.01)
                            Opacity(
                              opacity: greeting,
                              child: Text(
                                l10n.t('home.welcome'),
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: AppColors.muted,
                                ),
                              ),
                            ),
                          if (greeting > 0.01) const SizedBox(height: 2),
                          Text(
                            name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: nameSize,
                              fontWeight: FontWeight.w700,
                              color: AppColors.text,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                // The brand's own lockup, the same file the auth screens carry:
                // no plate, no recolouring, both words, only its height is ours.
                PositionedDirectional(
                  end: AppSpacing.lg,
                  top: status + (barHeight - mark) / 2 + markShift,
                  width: mark,
                  height: mark,
                  child: BrandMark(size: mark, bare: true),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _DoctorChip extends StatelessWidget {
  const _DoctorChip({required this.doctor, required this.onTap});

  final CenterDoctor doctor;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    // The same card the doctor lists use, so a doctor looks the same wherever
    // the patient meets them.
    return DoctorCard(
      doctor: doctor,
      cardColor: doctor.cardColor,
      width: 172,
      onTap: onTap,
    );
  }
}


/// The doctors, as a wheel: one card in the middle, the next ones showing a
/// slice of their edge, and every swipe settling with a card dead centre.
///
/// The card itself does not change - same width, same height, same face. What
/// moves is the arrangement: the card nearest the middle is full size and full
/// strength, the ones either side step back a little and fade a little, and the
/// row stops where a card is centred instead of wherever the finger left it.
/// The cards worth building for the part of the row on screen: the ones the
/// viewport holds, plus one either side so a card is already laid out when it
/// slides in. Everything outside it is a spacer, so a centre with forty doctors
/// costs the same as a centre with four.
@visibleForTesting
(int, int) doctorsWheelWindow({
  required double offset,
  required double viewportWidth,
  required int count,
  double cardWidth = 172,
  double gap = 20,
}) {
  if (count <= 0) {
    return (0, -1);
  }
  final double step = cardWidth + gap;
  final int first = ((offset - cardWidth) / step).floor();
  final int last = ((offset + viewportWidth + cardWidth) / step).ceil();
  return (first.clamp(0, count - 1), last.clamp(0, count - 1));
}

/// The doctors, as a plain horizontal row: full-size cards, the page's own
/// gutter at both edges, and the finger does the scrolling. No turn, no scale
/// step, no shadow, no fade, and no settle of its own - the row moves the way
/// a row moves.
///
/// Only the cards the viewport can reach are built, so a centre with forty
/// doctors costs the same as a centre with four.
/// The white margin that dissolves a full-bleed row into the page.
///
/// Only on a side where the row actually continues: a row that fits, or the
/// beginning of a row, keeps its first card whole. Fading the edge the row
/// starts at washed out the first card and read as a broken card, not as air.
/// The white margin that dissolves a full-bleed row into the page.
///
/// One implementation for every row on this page: the same width, the same
/// gradient, drawn over the same end margin. The doctor row, the specialties and
/// the services all end the way the page begins, so the three read as one screen
/// rather than a shadowed row among flat ones.
class _RowEdgeFade extends StatelessWidget {
  const _RowEdgeFade({required this.rtl, required this.child});

  final bool rtl;
  final Widget child;

  /// The fade's width, and the end margin each row keeps so a card or a disc
  /// comes out from under the white instead of touching the glass.
  static const double edge = 24;

  @override
  Widget build(BuildContext context) {
    return ShaderMask(
      shaderCallback: (Rect bounds) => LinearGradient(
        begin: rtl ? Alignment.centerRight : Alignment.centerLeft,
        end: rtl ? Alignment.centerLeft : Alignment.centerRight,
        colors: const <Color>[
          Color(0x00FFFFFF),
          Color(0xFFFFFFFF),
          Color(0xFFFFFFFF),
          Color(0x00FFFFFF),
        ],
        stops: <double>[0, edge / bounds.width, 1 - edge / bounds.width, 1],
      ).createShader(bounds),
      blendMode: BlendMode.dstIn,
      child: child,
    );
  }
}

class _DoctorsRow extends StatefulWidget {
  const _DoctorsRow({required this.doctors, required this.onOpen});

  final List<CenterDoctor> doctors;
  final ValueChanged<CenterDoctor> onOpen;

  @override
  State<_DoctorsRow> createState() => _DoctorsRowState();
}

class _DoctorsRowState extends State<_DoctorsRow> {
  /// The card's own width, and the air between two cards: enough to separate
  /// them, tight enough that the row reads as one run of cards.
  static const double _cardWidth = 172;
  static const double _gap = 20;

  final ScrollController _controller = ScrollController();
  double _offset = 0;

  @override
  void initState() {
    super.initState();
    _controller.addListener(_onScroll);
  }

  @override
  void dispose() {
    _controller.removeListener(_onScroll);
    _controller.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (mounted) {
      setState(() => _offset = _controller.offset);
    }
  }

  @override
  Widget build(BuildContext context) {
    // The row is full-bleed, and the page's white is drawn over its ends: a
    // card meets the glass and dissolves into the white there instead of being
    // cut by a hard line.
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final double width = constraints.maxWidth;
        // The gradient is built while the row paints, where the reading
        // direction is not in scope: it is read here, in the build.
        final bool rtl = Directionality.of(context) == TextDirection.rtl;
        return _RowEdgeFade(rtl: rtl, child: _row(width));
      },
    );
  }

  Widget _row(double width) {
    final (int firstBuilt, int lastBuilt) = doctorsWheelWindow(
      offset: _offset,
      viewportWidth: width,
      count: widget.doctors.length,
      cardWidth: _cardWidth,
      gap: _gap,
    );
    return SingleChildScrollView(
      controller: _controller,
      scrollDirection: Axis.horizontal,
      // The row starts inset like every other block on the screen: a horizontal list
      // that begins at the frame slices its first card in half, and the peek at the end
      // is only worth having when the card is whole.
      // The row's end margin is the fade's own width, so a card at the end of its
      // travel sits clear of the glass and comes out from under the white edge.
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xxl),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            for (int i = 0; i < widget.doctors.length; i++) ...<Widget>[
              if (i > 0) const SizedBox(width: _gap),
              if (i < firstBuilt || i > lastBuilt)
                const SizedBox(width: _cardWidth)
              else
                _DoctorChip(
                  doctor: widget.doctors[i],
                  onTap: () => widget.onOpen(widget.doctors[i]),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

class _Branch {
  _Branch({required this.name});

  final String name;
  final Set<String> services = <String>{};

  String? address;
  String? phone;
  String? hours;
  Map<String, String>? week;
  Map<String, BranchDay>? days;
  double? lat;
  double? lng;

  void add(Offering offering) {
    services.add(offering.serviceId);
    address ??= _clean(offering.branchAddress);
    phone ??= _clean(offering.branchPhone);
    hours ??= _clean(offering.branchOpeningHours);
    week ??= offering.branchHours;
    days ??= offering.branchDays;
    lat ??= offering.branchLat;
    lng ??= offering.branchLng;
  }

  /// The branch's own row, which is where the address, the phone and the pin
  /// come from when nothing is sold there yet: the offers only ever repeated
  /// what this row says, so a branch without one is a branch with no card.
  void fill(Branch row) {
    address ??= _clean(row.address);
    phone ??= _clean(row.phone);
    week ??= row.openingHours;
    lat ??= row.latitude;
    lng ??= row.longitude;
  }

  static String? _clean(String? value) {
    final text = (value ?? '').trim();
    return text.isEmpty ? null : text;
  }
}

class _BranchCard extends StatelessWidget {
  const _BranchCard({required this.branch, required this.onTap});

  final _Branch branch;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    // A branch nothing is sold at yet has no count to print: «0 خدمة» reads as
    // a fault, and the card is the branch's name, its address and its phone.
    final String? count = branch.services.isEmpty
        ? null
        : branch.services.length == 1
        ? l10n.t('home.branchServiceOne')
        : l10n.t('home.branchServices', <String, Object?>{
            'count': branch.services.length,
          });

    return GestureDetector(
      onTap: onTap,
      behavior: HitTestBehavior.opaque,
      child: Container(
        padding: const EdgeInsets.all(AppSpacing.lg),
        decoration: BoxDecoration(
          color: AppColors.background,
          borderRadius: BorderRadius.circular(AppRadius.card),
          border: Border.all(color: AppColors.border),
          boxShadow: AppElevation.card,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Row(
              children: <Widget>[
                Container(
                  width: 38,
                  height: 38,
                  decoration: const BoxDecoration(
                    color: Color(0x66FAC372),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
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
                      if (count != null) ...<Widget>[
                        const SizedBox(height: 2),
                        Text(
                          count,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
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
                      formatWindow(
                        branch.hours!,
                        Localizations.localeOf(context).languageCode,
                      ),
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                  ),
                ],
              ),
            ],
            if (branch.lat != null && branch.lng != null) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              // The phone's own maps app opens on the branch. The clipboard
              // version left the patient to paste a link somewhere themselves.
              TextButton.icon(
                onPressed: () => openDirections(
                  branch.lat!,
                  branch.lng!,
                  label: branch.name,
                ),
                icon: const Icon(Icons.directions_outlined, size: 18),
                label: Text(l10n.t('home.directions')),
                style: TextButton.styleFrom(
                  // A 12.5px label in a 48px tap target left a blank band under the card's
                  // last line, which reads as an empty row inside the card. The target stays
                  // tall enough to hit and the box stops padding it out.
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  minimumSize: const Size(0, 28),
                  visualDensity: VisualDensity.compact,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  foregroundColor: AppColors.primary,
                  textStyle: const TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// The centre's own departments: a round tile per department with a fixed icon
/// for its name, the name under it, and how many services it holds.
///
/// The API sends no picture for a department, so the icon stands in for it and
/// the row reads the same as the one built from services.
/// The specialties as one row of circles: the same shape the departments row
/// had, carrying the centre's own specialty names and how many doctors work in
/// each.
/// The discs: centred when they fit the page, scrolling under the edge treatment
/// when they do not.
///
/// A row of four discs on a wide phone leaves white at the end of the line and reads
/// as a row pushed to one side; the same row on a narrow phone has to scroll. Both
/// are the same row, so the width decides which one is drawn - and when nothing is
/// hidden there is nothing to fade.
class _DiscsRow extends StatelessWidget {
  const _DiscsRow({required this.children, required this.contentWidth});

  final List<Widget> children;
  final double contentWidth;

  @override
  Widget build(BuildContext context) {
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) {
        final bool fits = contentWidth + _RowEdgeFade.edge * 2 <= box.maxWidth;
        if (fits) {
          return Padding(
            padding: const EdgeInsets.symmetric(horizontal: _RowEdgeFade.edge),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: children,
            ),
          );
        }
        return _RowEdgeFade(
          rtl: rtl,
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: _RowEdgeFade.edge),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: children,
            ),
          ),
        );
      },
    );
  }
}

class _SpecialtyRow extends StatelessWidget {
  const _SpecialtyRow({required this.specialties, required this.onSelect});

  final List<ProviderSpecialty> specialties;
  final ValueChanged<ProviderSpecialty> onSelect;

  static const double _size = 76;
  static const double _captionGap = 6;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final List<Widget> discs = <Widget>[
          for (int i = 0; i < specialties.length; i++) ...<Widget>[
            if (i > 0) const SizedBox(width: AppSpacing.md),
            SizedBox(
              width: _size,
              child: InkWell(
                onTap: () => onSelect(specialties[i]),
                borderRadius: BorderRadius.circular(AppRadius.card),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    // The disc carries the same lift as the doctor card beside it:
                    // one elevation on the screen, not a shadowed row and a flat one.
                    Container(
                      decoration: const BoxDecoration(
                        shape: BoxShape.circle,
                        boxShadow: AppElevation.card,
                      ),
                      child: ClipOval(
                        child: SizedBox(
                          width: _size,
                          height: _size,
                          child: _specialtyArt(specialties[i].photoUrl),
                        ),
                      ),
                    ),
                    const SizedBox(height: _captionGap),
                    Text(
                      specialties[i].name,
                      textAlign: TextAlign.center,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.text,
                      ),
                    ),
                    Text(
                      doctorCountLabel(l10n, specialties[i].doctorsCount),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 11,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
    ];

    return _DiscsRow(
      children: discs,
      contentWidth:
          specialties.length * _size +
          (specialties.length - 1).clamp(0, 999) * AppSpacing.md,
    );
  }

  /// The centre's own picture for the specialty when it set one, else the
  /// client's, and its icon on the palette when there is neither.
  ///
  /// The centre's picture is what its manager chose on the console, so it comes
  /// first: the bundled art is a default, not a decision.
  /// The centre's own picture for the specialty when it set one, and the
  /// neutral plate when it set none: the app keeps no picture of a specialty,
  /// because it cannot know which specialties a centre has.
  Widget _specialtyArt(String? photoUrl) =>
      SpecialtyArt(photoUrl: photoUrl, size: _size, iconSize: 28);
}

/// The centre's services, as the same discs the specialties row draws.
///
/// A round picture of the service, its name under it and the price beside the
/// name: one shape for everything the centre offers, so a patient reads the two
/// rows the same way. A service with no photograph keeps the disc and shows the
/// icon of the work it is.
class _ServiceDiscsRow extends StatelessWidget {
  const _ServiceDiscsRow({
    required this.services,
    required this.locale,
    required this.onOpen,
  });

  final List<ProviderService> services;
  final String locale;
  final ValueChanged<ProviderService> onOpen;

  @override
  Widget build(BuildContext context) {
    // One disc per service: a service sold at two branches is one service.
    final Map<String, ProviderService> byId = <String, ProviderService>{
      for (final ProviderService service in services) service.id: service,
    };

    final List<Widget> discs = <Widget>[
          for (int i = 0; i < byId.length; i++) ...<Widget>[
            if (i > 0) const SizedBox(width: AppSpacing.md),
            _ServiceDisc(
              service: byId.values.elementAt(i),
              locale: locale,
              onTap: () => onOpen(byId.values.elementAt(i)),
            ),
          ],
    ];

    return _DiscsRow(
      children: discs,
      contentWidth:
          byId.length * _ServiceDisc._size +
          (byId.length - 1).clamp(0, 999) * AppSpacing.md,
    );
  }
}

class _ServiceDisc extends StatelessWidget {
  const _ServiceDisc({
    required this.service,
    required this.locale,
    required this.onTap,
  });

  final ProviderService service;
  final String locale;
  final VoidCallback onTap;

  static const double _size = 76;

  @override
  Widget build(BuildContext context) {
    final String name = service.name(locale);

    return SizedBox(
      width: _size,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Container(
              decoration: const BoxDecoration(
                shape: BoxShape.circle,
                boxShadow: AppElevation.card,
              ),
              child: ClipOval(
                child: SizedBox(
                  width: _size,
                  height: _size,
                  child: _art(name),
                ),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              name,
              textAlign: TextAlign.center,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: AppColors.text,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The service's own picture, and the neutral plate when the centre set none
  /// or the picture does not arrive.
  Widget _art(String name) {
    final String? url = mediaUrl(service.photoUrl);
    if (url == null) {
      return _fallback();
    }
    return Image.network(
      url,
      fit: BoxFit.cover,
      errorBuilder: (_, __, ___) => _fallback(),
      loadingBuilder:
          (
            BuildContext context,
            Widget child,
            ImageChunkEvent? progress,
          ) => progress == null ? child : _fallback(),
    );
  }

  Widget _fallback() => const CategoryPlaceholder(size: 76, iconSize: 28);
}

class _DepartmentRow extends StatelessWidget {
  const _DepartmentRow({required this.departments, required this.onSelect});

  final List<ServiceCategory> departments;
  final ValueChanged<ServiceCategory> onSelect;

  static const double _size = 76;
  static const double _captionGap = 6;

  /// Room for the name on two lines and the count under it. The name wraps
  /// instead of shrinking to a speck: a department the centre named "أسنان
  /// أطفال" is read, not guessed.
  static const double _captionHeight = 42;

  /// The department's picture: the app's own photograph for the category its
  /// name falls in, and a fixed icon when the name is one the app cannot place
  /// or the picture is missing. The API sends no image of its own.
  /// The neutral plate: a service department carries no picture of its own in
  /// the API, and the app draws none from a list of its own.
  Widget _disc(ServiceCategory department) =>
      const CategoryPlaceholder(size: 76, iconSize: 30);

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return SizedBox(
      height: _size + 8 + _captionGap + _captionHeight,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        // Same inset as the other rows: the frame must not cut a card.
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
        itemCount: departments.length,
        separatorBuilder: (_, __) => const SizedBox(width: AppSpacing.md),
        itemBuilder: (BuildContext context, int index) {
          final ServiceCategory department = departments[index];
          return GestureDetector(
            onTap: () => onSelect(department),
            child: SizedBox(
              width: _size,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  Container(
                    width: _size + 8,
                    height: _size + 8,
                    decoration: const BoxDecoration(
                      shape: BoxShape.circle,
                      color: Color(0x3388D5C9),
                    ),
                    child: Center(
                      child: SizedBox(
                        width: _size,
                        height: _size,
                        child: _disc(department),
                      ),
                    ),
                  ),
                  const SizedBox(height: _captionGap),
                  SizedBox(
                    height: _captionHeight,
                    child: Column(
                      children: <Widget>[
                        Text(
                          department.name,
                          maxLines: 2,
                          textAlign: TextAlign.center,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 11.5,
                            height: 1.15,
                            fontWeight: FontWeight.w600,
                            color: AppColors.text,
                          ),
                        ),
                        const SizedBox(height: 1),
                        FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Text(
                            department.servicesCount == 1
                                ? l10n.t('departments.servicesOne')
                                : l10n.t(
                                    'departments.servicesCount',
                                    <String, Object?>{
                                      'count': department.servicesCount,
                                    },
                                  ),
                            maxLines: 1,
                            style: const TextStyle(
                              fontSize: 10,
                              height: 1.2,
                              color: AppColors.muted,
                            ),
                          ),
                        ),
                      ],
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
  Widget _disc(String? category) =>
      const CategoryPlaceholder(size: _size, iconSize: 30);

  @override
  Widget build(BuildContext context) {
    // Only real departments: an "all" disc that opens the doctors list was a
    // green circle with nothing behind it.
    final entries = <MapEntry<String?, String>>[
      for (final String category in categories)
        MapEntry<String?, String>(category, category),
    ];

    return SizedBox(
      // The disc, its teal halo, and the name under it.
      height: _size + 8 + _captionGap + _captionHeight,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        // Same inset as the other rows: the frame must not cut a card.
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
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
                  // One disc of exactly 76 for every category; the chosen
                  // one wears a ring drawn on top, so nothing changes size.
                  Container(
                    width: _size + 8,
                    height: _size + 8,
                    decoration: const BoxDecoration(
                      shape: BoxShape.circle,
                      color: Color(0x3388D5C9),
                    ),
                    child: Center(
                      child: SizedBox(
                        width: _size,
                        height: _size,
                        child: Stack(
                          children: <Widget>[
                            Positioned.fill(child: _disc(entry.key)),
                            Positioned.fill(
                              child: IgnorePointer(
                                child: AnimatedContainer(
                                  duration: const Duration(milliseconds: 200),
                                  curve: Curves.easeOutCubic,
                                  decoration: BoxDecoration(
                                    shape: BoxShape.circle,
                                    border: Border.all(
                                      color: active
                                          ? AppColors.primary
                                          : Colors.transparent,
                                      width: 2.5,
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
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

/// The upcoming visits as one horizontal row of cards.
///
/// One card per page, a swipe either way with the page snapping into place, and
/// a row of dots under it saying how many there are and which one is showing.
/// The nearest visit is the first page, because the list arrives sorted.
class _NextAppointmentRow extends StatefulWidget {
  const _NextAppointmentRow({
    required this.views,
    required this.onOpen,
    required this.actionLabel,
  });

  final List<AppointmentView> views;
  final void Function(AppointmentView view) onOpen;
  final String actionLabel;

  /// «موعدك القادم» for the visit that is next, «لاحقاً» for the rest.
  ///
  /// The next one is read from the data - the earliest visit that is still
  /// coming - not from the card's position in the row. When the first visit
  /// ends or passes, the one behind it is the next by the same rule, and the
  /// labels follow without anything being rebuilt by hand.
  String labelFor(BuildContext context, AppointmentView view) {
    final L10n l10n = L10n.of(context);
    return view.appointment.id == nextId
        ? l10n.t('home.nextAppointment')
        : l10n.t('home.later');
  }

  /// The id of the next visit, worked out from the list itself.
  String get nextId {
    if (views.isEmpty) {
      return '';
    }
    final DateTime now = DateTime.now();
    AppointmentView? next;
    for (final AppointmentView view in views) {
      final Appointment visit = view.appointment;
      // A visit that is over, cancelled or refused is not the next one, even
      // if it is still the first row the API sent.
      if (!visit.isLive || !visit.endsAt.isAfter(now)) {
        continue;
      }
      if (next == null || visit.startsAt.isBefore(next.appointment.startsAt)) {
        next = view;
      }
    }
    return next?.appointment.id ?? '';
  }

  @override
  State<_NextAppointmentRow> createState() => _NextAppointmentRowState();
}

class _NextAppointmentRowState extends State<_NextAppointmentRow> {
  /// A whole page per card: the card keeps the width it has on its own, and
  /// the gap between two cards comes from the page's inset, not from making
  /// the card smaller.
  final PageController _pages = PageController();
  int _page = 0;

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // The page's scroll, read above the row: inside it the nearest scrollable
    // is the row itself, and the face follows the page, not the swipe.
    final ScrollPosition? pageScroll = Scrollable.maybeOf(context)?.position;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        Stack(
          children: <Widget>[
            // The tallest card sets the height of the row, measured with the
            // cards themselves laid out invisibly: a page that needs one more
            // line for a name must not make the row jump when it is swiped to.
            Opacity(
              opacity: 0,
              child: IgnorePointer(
                child: ExcludeSemantics(
                  // A Stack, not a Column: the cards are laid on top of each
                  // other so the row is as tall as the tallest card, not as
                  // tall as all of them added up.
                  child: Stack(
                    children: <Widget>[
                      for (final AppointmentView view in widget.views)
                        NextAppointmentCard(
                          view: view,
                          actionLabel: widget.actionLabel,
                          headerLabel: widget.labelFor(context, view),
                          scrollPosition: pageScroll,
                        ),
                    ],
                  ),
                ),
              ),
            ),
            Positioned.fill(
              child: AnimatedBuilder(
                animation: _pages,
                builder: (BuildContext context, Widget? _) {
                  // How far the row sits between two pages: each card gets its
                  // own distance from the middle, and the face folds by it the
                  // same way the page's scroll folds it.
                  final double at =
                      (_pages.hasClients ? _pages.page : null) ??
                      _page.toDouble();
                  return PageView.builder(
                    controller: _pages,
                    itemCount: widget.views.length,
                    onPageChanged: (int page) => setState(() => _page = page),
                    itemBuilder: (BuildContext context, int index) {
                      final AppointmentView view = widget.views[index];
                      final double swipe = (at - index).abs().clamp(0.0, 1.0);
                      return Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: AppSpacing.xs,
                        ),
                        child: Align(
                          alignment: Alignment.topCenter,
                          child: NextAppointmentCard(
                            view: view,
                            actionLabel: widget.actionLabel,
                            headerLabel: widget.labelFor(context, view),
                            swipeProgress: swipe,
                            scrollPosition: pageScroll,
                            onOpen: () => widget.onOpen(view),
                          ),
                        ),
                      );
                    },
                  );
                },
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        Row(
          key: const Key('next-appointment-dots'),
          mainAxisAlignment: MainAxisAlignment.center,
          children: <Widget>[
            for (int i = 0; i < widget.views.length; i++)
              AnimatedContainer(
                duration: const Duration(milliseconds: 220),
                curve: Curves.easeOut,
                margin: const EdgeInsets.symmetric(horizontal: 3),
                height: 6,
                width: i == _page ? 18 : 6,
                decoration: BoxDecoration(
                  color: i == _page ? AppColors.primary : AppColors.border,
                  borderRadius: BorderRadius.circular(3),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

/// The centre's banners: the pictures themselves, one at a time, filling the
/// page's own width. No card, no frame, no shadow and no stand-in circle - a
/// banner is a picture the centre drew, and the row is a window onto it.
/// The block is only built when the centre has banners with pictures and its
/// manager left the section on.
class _BannersRow extends StatefulWidget {
  const _BannersRow({required this.banners, required this.onOpen});

  final List<HomeBanner> banners;
  final ValueChanged<HomeBanner> onOpen;

  @override
  State<_BannersRow> createState() => _BannersRowState();
}

class _BannersRowState extends State<_BannersRow> {
  /// One picture per page: a banner fills the row, it does not sit inside it.
  final PageController _pages = PageController();
  int _page = 0;

  /// The shape the centre draws for: eight wide to three high. Fixed, so a
  /// picture that has not arrived yet takes the room it will take.
  static const double _aspect = 8 / 3;

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      key: const Key('home-banners'),
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        AspectRatio(
          aspectRatio: _aspect,
          child: PageView.builder(
            controller: _pages,
            itemCount: widget.banners.length,
            onPageChanged: (int page) => setState(() => _page = page),
            itemBuilder: (BuildContext context, int index) {
              final HomeBanner banner = widget.banners[index];
              return _BannerPicture(
                banner: banner,
                onTap: banner.opensDoctor || banner.opensOffering
                    ? () => widget.onOpen(banner)
                    : null,
              );
            },
          ),
        ),
        if (widget.banners.length > 1) ...<Widget>[
          const SizedBox(height: AppSpacing.sm),
          Row(
            key: const Key('home-banner-dots'),
            mainAxisAlignment: MainAxisAlignment.center,
            children: <Widget>[
              for (int i = 0; i < widget.banners.length; i++)
                AnimatedContainer(
                  duration: const Duration(milliseconds: 220),
                  curve: Curves.easeOut,
                  margin: const EdgeInsets.symmetric(horizontal: 3),
                  height: 6,
                  width: i == _page ? 18 : 6,
                  decoration: BoxDecoration(
                    color: i == _page ? AppColors.primary : AppColors.border,
                    borderRadius: BorderRadius.circular(3),
                  ),
                ),
            ],
          ),
        ],
      ],
    );
  }
}

/// One banner's picture, cornered like the rest of the page and cropped to fill
/// it. While it travels it is a plain patch of the page's own grey, the same
/// size and the same corners: no icon, no circle, nothing that reads as a
/// broken picture.
class _BannerPicture extends StatelessWidget {
  const _BannerPicture({required this.banner, required this.onTap});

  final HomeBanner banner;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final String url = mediaUrl(banner.imageUrl) ?? '';
    return Semantics(
      button: onTap != null,
      label: banner.title.isEmpty ? null : banner.title,
      child: GestureDetector(
        onTap: onTap,
        behavior: HitTestBehavior.opaque,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: Image.network(
            url,
            fit: BoxFit.cover,
            width: double.infinity,
            height: double.infinity,
            loadingBuilder:
                (
                  BuildContext context,
                  Widget child,
                  ImageChunkEvent? progress,
                ) => progress == null
                ? child
                : const ColoredBox(color: AppColors.surfaceAlt),
            errorBuilder: (BuildContext _, Object __, StackTrace? ___) =>
                const ColoredBox(color: AppColors.surfaceAlt),
          ),
        ),
      ),
    );
  }
}
