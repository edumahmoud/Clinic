import 'dart:ui' show lerpDouble;

import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/media.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/widgets/service_thumb.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../../auth/models/user.dart';
import '../../booking/ui/day_cards.dart';
import '../../booking/ui/slot_picker_page.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/models/marketplace.dart';

/// One doctor of the centre, as the catalogue describes them: the services they
/// give, where, and for how much.
class CenterDoctor {
  const CenterDoctor({
    required this.id,
    required this.name,
    required this.offerings,
    required this.serviceNames,
    this.specialty,
    this.photoUrl,
    this.gender,
    this.cardColor,
  });

  final String id;
  final String name;
  final List<Offering> offerings;
  final List<String> serviceNames;

  /// Null until the API sends them (Q-01); the screens fall back to the work
  /// the doctor does and to a circle of initials.
  final String? specialty;
  final String? photoUrl;
  final String? gender;

  /// The colour the centre gave this doctor's card, or null when it gave none.
  final String? cardColor;

  String get initials => initialsOf(name);

  /// What sits under the name: the doctor's own specialty, and nothing when the
  /// API has not sent one. The services they give are not a specialty, and the
  /// card no longer borrows one of them.
  String get subtitle => (specialty ?? '').trim();

  /// The branches this doctor works at, as the centre names them, once each
  /// and in the order the catalogue lists them.
  List<String> get branchNames {
    final List<String> names = <String>[];
    for (final Offering offering in offerings) {
      final String name = (offering.branchName ?? '').trim();
      if (name.isNotEmpty && !names.contains(name)) {
        names.add(name);
      }
    }
    return names;
  }

  int get lowestPrice => offerings.isEmpty
      ? 0
      : offerings
            .map((Offering offering) => offering.priceMinor)
            .reduce((int a, int b) => a < b ? a : b);

  String get currency => offerings.isEmpty ? 'EGP' : offerings.first.currency;
}

/// Groups a centre's catalogue into its doctors. The API names a doctor on
/// every offering they give, so the offering list is the doctor list.
List<CenterDoctor> groupDoctors(ClinicCatalogue catalogue, String locale) {
  final Map<String, List<Offering>> byDoctor = <String, List<Offering>>{};
  for (final Offering offering in distinctOfferings(catalogue.offerings)) {
    final id = offering.doctorProfileId;
    if (id.isEmpty) {
      continue;
    }
    byDoctor.putIfAbsent(id, () => <Offering>[]).add(offering);
  }

  final doctors = <CenterDoctor>[];
  for (final MapEntry<String, List<Offering>> entry in byDoctor.entries) {
    final offerings = entry.value;
    final names = <String>{
      for (final Offering offering in offerings)
        catalogue.serviceFor(offering)?.name(locale) ?? '',
    }..removeWhere((String name) => name.isEmpty);
    final name = offerings.first.doctorName ?? '';
    if (name.isEmpty) {
      continue;
    }
    doctors.add(
      CenterDoctor(
        id: entry.key,
        name: name,
        offerings: offerings,
        serviceNames: names.toList(growable: false),
        specialty: _first(offerings, (Offering o) => o.doctorSpecialty),
        photoUrl: _first(offerings, (Offering o) => o.doctorPhotoUrl),
        gender: _first(offerings, (Offering o) => o.doctorGender),
        cardColor: _first(offerings, (Offering o) => o.doctorCardColor),
      ),
    );
  }
  return List<CenterDoctor>.unmodifiable(doctors);
}

String? _first(List<Offering> offerings, String? Function(Offering) read) {
  for (final offering in offerings) {
    final value = read(offering);
    if (value != null && value.isNotEmpty) {
      return value;
    }
  }
  return null;
}

/// The doctors of the centre this build belongs to.
///
/// The API describes a doctor through what they offer — a name on each offering
/// — so this screen groups the catalogue by doctor instead of inventing a doctor
/// endpoint. The speciality is still open in the API (Q-01); until it exists the
/// line under each name is the work they do.
class DoctorsPage extends StatefulWidget {
  const DoctorsPage({required this.providerId, this.providerName, super.key});

  final String providerId;

  /// The centre's name, for the booking screen. A one-centre build already
  /// carries it, so it can be left out.
  final String? providerName;

  @override
  State<DoctorsPage> createState() => _DoctorsPageState();
}

class _DoctorsPageState extends State<DoctorsPage>
    with SingleTickerProviderStateMixin, AutoRefresh<DoctorsPage> {
  /// The list comes in rather than appearing: a short fade with a small rise,
  /// played every time the screen is shown, including the way back from a
  /// doctor's own page.
  late final AnimationController _entrance = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 260),
  );
  late final Animation<double> _fade = CurvedAnimation(
    parent: _entrance,
    curve: Curves.easeOut,
  );
  late final Animation<Offset> _rise = Tween<Offset>(
    begin: const Offset(0, 0.035),
    end: Offset.zero,
  ).animate(_fade);

  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

  /// What the patient typed in the search box: a name, or the work a doctor
  /// does, so "تقويم" finds the orthodontist too.
  final TextEditingController _query = TextEditingController();

  /// The branch the patient is looking at, or null for all of them. The search
  /// keeps working inside the branch, not instead of it.
  String? _branch;

  @override
  void initState() {
    super.initState();
    _query.addListener(() => setState(() {}));
    _entrance.forward();
  }

  /// Back from a doctor's page: the list is shown again, so it comes in again,
  /// and what the doctor's page did (a booking) is read again quietly.
  @override
  void didPopNext() {
    super.didPopNext();
    if (mounted) {
      _entrance.forward(from: 0);
    }
  }

  @override
  void dispose() {
    _entrance.dispose();
    _query.dispose();
    super.dispose();
  }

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

  List<CenterDoctor> _search(List<CenterDoctor> doctors) {
    final text = _query.text.trim().toLowerCase();
    if (text.isEmpty) {
      return doctors;
    }
    return doctors
        .where(
          (CenterDoctor doctor) =>
              doctor.name.toLowerCase().contains(text) ||
              doctor.subtitle.toLowerCase().contains(text) ||
              doctor.serviceNames.any(
                (String name) => name.toLowerCase().contains(text),
              ),
        )
        .toList(growable: false);
  }

  /// The doctors that are left after the search box and the branch together.
  List<CenterDoctor> _shown(List<CenterDoctor> doctors) {
    final List<CenterDoctor> searched = _search(doctors);
    if (_branch == null) {
      return searched;
    }
    return searched
        .where((CenterDoctor doctor) => doctor.branchNames.contains(_branch))
        .toList(growable: false);
  }

  /// Every branch the centre's doctors work at, once each.
  List<String> _branchNames(List<CenterDoctor> doctors) {
    final List<String> names = <String>[];
    for (final CenterDoctor doctor in doctors) {
      for (final String name in doctor.branchNames) {
        if (!names.contains(name)) {
          names.add(name);
        }
      }
    }
    return names;
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final catalogue = _catalogue?.value;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('doctors.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView()
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : catalogue == null || catalogue.offerings.isEmpty
            ? EmptyView(
                title: l10n.t('doctors.empty'),
                body: l10n.t('clinics.emptyBody'),
                icon: Icons.groups_outlined,
              )
            : Builder(
                builder: (BuildContext context) {
                  final all = groupDoctors(catalogue, locale);
                  final branches = _branchNames(all);
                  final found = _shown(all);
                  return FadeTransition(
                    opacity: _fade,
                    child: SlideTransition(
                      position: _rise,
                      child: RefreshIndicator(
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
                        _SearchBox(controller: _query),
                        if (branches.isNotEmpty) ...<Widget>[
                          const SizedBox(height: AppSpacing.sm),
                          _BranchChips(
                            branches: branches,
                            chosen: _branch,
                            onPick: (String? name) =>
                                setState(() => _branch = name),
                          ),
                        ],
                        const SizedBox(height: AppSpacing.md),
                        if (found.isEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpacing.xxl),
                            child: EmptyView(
                              title: l10n.t('doctors.searchEmpty'),
                              body: l10n.t('clinics.emptyBody'),
                              icon: Icons.search_off_rounded,
                            ),
                          ),
                        if (found.isNotEmpty)
                          DoctorGrid(
                            cards: <Widget>[
                              for (final CenterDoctor doctor in found)
                                DoctorCard(
                                  doctor: doctor,
                                  cardColor: doctor.cardColor,
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute<void>(
                                      builder: (_) => DoctorPage(
                                        doctor: doctor,
                                        providerName:
                                            widget.providerName ??
                                            AppConfig.brandName,
                                        catalogue: catalogue,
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
                },
              ),
      ),
    );
  }
}

/// A card colour from the API (`#RRGGBB`, or bare hex) as a Color.
Color? parseCardColor(String? value) {
  final text = (value ?? '').trim().replaceFirst('#', '');
  if (text.length != 6) {
    return null;
  }
  final int? rgb = int.tryParse(text, radix: 16);
  return rgb == null ? null : Color(0xFF000000 | rgb);
}

/// The palette a doctor's card is drawn from when the centre chose no colour.
const List<Color> kDoctorCardPalette = <Color>[
  AppColors.teal,
  AppColors.peach,
  AppColors.lime,
  AppColors.coralLight,
];

/// A doctor's colour: the one the centre chose, or one from the palette picked
/// by their id — the same doctor gets the same colour on every build.
Color doctorCardColor(String? chosen, String id) {
  final parsed = parseCardColor(chosen);
  if (parsed != null) {
    return parsed;
  }
  final seed = id.isEmpty
      ? 0
      : id.codeUnits.fold<int>(0, (int sum, int unit) => sum + unit);
  return kDoctorCardPalette[seed % kDoctorCardPalette.length];
}

/// The card's face: the doctor's colour at 14%, light enough for dark ink.
Color doctorTint(String? chosen, String id) =>
    doctorCardColor(chosen, id).withValues(alpha: 0.14);

/// The same colour as a hairline edge.
Color doctorTintBorder(String? chosen, String id) =>
    doctorCardColor(chosen, id).withValues(alpha: 0.35);

/// A doctor, as every list shows them: their face, big and ringed in their own
/// colour, over a wash of that colour, and their name under it.
///
/// Nothing else. The work is the same work on every card here, and the details
/// a patient needs before booking are one tap away on the doctor's own page.
/// The face on a doctor's card: a square as wide as the card. A fixed height
/// rather than a ratio, because the card is measured by its content in every
/// list it appears in and a ratio cannot answer that question.
const double kDoctorCardFaceHeight = 172;


class DoctorCard extends StatefulWidget {
  const DoctorCard({
    required this.doctor,
    required this.onTap,
    this.cardColor,
    this.width,
    super.key,
  });

  final CenterDoctor doctor;
  final VoidCallback onTap;

  /// The centre's colour for this doctor's card. Null wears the palette's
  /// colour for this id.
  final String? cardColor;


  /// A fixed width for the card in a row; the lists let it fill the row.
  final double? width;

  @override
  State<DoctorCard> createState() => _DoctorCardState();
}

class _DoctorCardState extends State<DoctorCard> {
  bool _pressed = false;

  @override
  Widget build(BuildContext context) {
    final doctor = widget.doctor;
    final Color accent = doctorCardColor(widget.cardColor, doctor.id);

    // The face fills the top of the card: the patient picks a doctor by the
    // face first, and a small circle in the middle of a wide tile spent the
    // card on empty tint. It is a square block, so every card in a row is the
    // same height and the name lines up across the row.
    // The face is drawn at a fixed size and scaled to the card's width, so a
    // card in a two-column grid and the same card on a row are one widget: the
    // grid measures the cards for equal heights, and a box that asks for the
    // width it will be given cannot answer that question.
    // The API's own photograph wins; with none, the card wears the doctor's
    // initials on the palette's colour for them, which reads as a person
    // rather than as a block of colour.
    final Color tint = DoctorAvatar.tintFor(doctor.id);
    final Widget faceChild = mediaUrl(doctor.photoUrl) == null
        ? SizedBox(
            width: 200,
            height: 200,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: AlignmentDirectional.topStart,
                  end: AlignmentDirectional.bottomEnd,
                  colors: <Color>[tint, tint.withValues(alpha: 0.62)],
                ),
              ),
              child: Center(
                child: Text(
                  initialsOf(doctor.name),
                  style: const TextStyle(
                    fontSize: 46,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 1.5,
                    color: Colors.white,
                  ),
                ),
              ),
            ),
          )
        : DoctorAvatar(
            name: doctor.name,
            id: doctor.id,
            gender: doctor.gender,
            photoUrl: doctor.photoUrl,
            size: 200,
            circle: false,
            // A tall photograph keeps the head instead of losing it.
            alignment: Alignment.topCenter,
          );

    final Widget face = SizedBox(
      // One height for the face on every card: the card is its own content, so
      // a face that sized itself from the width left an empty band under the
      // name wherever the row was measured taller than the picture.
      height: kDoctorCardFaceHeight,
      width: double.infinity,
      child: ClipRect(
        child: FittedBox(fit: BoxFit.cover, child: faceChild),
      ),
    );

    return AnimatedScale(
      // Pressed, the card gives a little under the finger.
      scale: _pressed ? 0.97 : 1,
      duration: const Duration(milliseconds: 110),
      curve: Curves.easeOut,
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.tile),
          // A neutral shadow only. A shadow in the card's own colour made a halo
          // around the tile and the whole card read as faded.
          boxShadow: AppElevation.card,
        ),
        child: Material(
          // The doctor's colour as the face of the tile, strong enough to read
          // as a colour and light enough for the dark ink on top of it.
          color: accent.withValues(alpha: 0.16),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppRadius.tile),
            // A hairline edge in the same colour, so the card has a boundary
            // instead of fading into the page.
            side: BorderSide(color: accent.withValues(alpha: 0.45)),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: widget.onTap,
            onHighlightChanged: (bool down) {
              if (_pressed != down) {
                setState(() => _pressed = down);
              }
            },
            child: SizedBox(
              width: widget.width,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  face,
                  Padding(
                    padding: const EdgeInsets.fromLTRB(
                      AppSpacing.md,
                      AppSpacing.md,
                      AppSpacing.md,
                      AppSpacing.md,
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: <Widget>[
                        Text(
                          doctor.name,
                          textAlign: TextAlign.center,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w700,
                            height: 1.25,
                            color: AppColors.text,
                          ),
                        ),
                        if (_specialtyLine(doctor).isNotEmpty) ...<Widget>[
                          const SizedBox(height: 2),
                          Text(
                            _specialtyLine(doctor),
                            textAlign: TextAlign.center,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 11.5,
                              height: 1.3,
                              color: AppColors.muted,
                            ),
                          ),
                        ],
                        // Where the doctor works, so a patient reading two
                        // branches knows which card is which without opening it.
                        if (doctor.branchNames.isNotEmpty) ...<Widget>[
                          const SizedBox(height: 2),
                          Text(
                            doctor.branchNames.join(' · '),
                            textAlign: TextAlign.center,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 10.5,
                              height: 1.3,
                              color: AppColors.mutedStrong,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The line under the name: the speciality the centre wrote on the doctor's
/// record, printed as it was written.
///
/// A fixed list of words used to be hidden here - «أسنان», «طب أسنان» and the
/// English spellings - on the theory that every doctor in a centre is a dentist.
/// That is the centre's own description of its own doctor, and a dentist who is
/// described as «أسنان» had a blank line under his name for it. The word is
/// shown; a doctor with no speciality on record has an empty line.
String _specialtyLine(CenterDoctor doctor) => (doctor.specialty ?? '').trim();

/// The doctor cards in two columns, so a card keeps the shape of a tile
/// instead of stretching into a full-width band.
class DoctorGrid extends StatelessWidget {
  const DoctorGrid({
    required this.cards,
    this.spacing = AppSpacing.md,
    super.key,
  });

  final List<Widget> cards;
  final double spacing;

  @override
  Widget build(BuildContext context) {
    // One doctor alone in a two-column list would leave a wide empty band
    // beside the tile, so it takes the middle of the row instead.
    if (cards.length == 1) {
      return LayoutBuilder(
        builder: (BuildContext context, BoxConstraints constraints) {
          final double half = (constraints.maxWidth - spacing) / 2;
          // The tile keeps the width of a grid column and sits in the first
          // one: a card centred on its own read as a mistake, and a full-width
          // band reads as a different kind of thing.
          return Align(
            alignment: AlignmentDirectional.centerStart,
            child: SizedBox(
              width: half,
              child: DoctorCardEntrance(index: 0, child: cards.first),
            ),
          );
        },
      );
    }

    final List<Widget> rows = <Widget>[];
    for (int i = 0; i < cards.length; i += 2) {
      final bool hasSecond = i + 1 < cards.length;
      rows.add(
        // Both cards in a row take the height of the taller one, so the row
        // reads as one band even when one name wraps and the other does not.
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Expanded(child: DoctorCardEntrance(index: i, child: cards[i])),
              SizedBox(width: spacing),
              Expanded(
                child: hasSecond
                    ? DoctorCardEntrance(index: i + 1, child: cards[i + 1])
                    : const SizedBox.shrink(),
              ),
            ],
          ),
        ),
      );
      rows.add(SizedBox(height: spacing));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: rows,
    );
  }
}

/// A card's first appearance: it rises the last few points and fades in, a
/// little after the card before it, so a list of doctors arrives as a list
/// instead of all at once.
///
/// One animation per card, and none after it: the card never moves again on
/// its own, only under the finger.
class DoctorCardEntrance extends StatelessWidget {
  const DoctorCardEntrance({required this.index, required this.child, super.key});

  final int index;
  final Widget child;

  static const Duration _fade = Duration(milliseconds: 220);
  static const int _stepMs = 45;

  @override
  Widget build(BuildContext context) {
    final int delay = _stepMs * (index.clamp(0, 8));
    final int total = _fade.inMilliseconds + delay;
    return TweenAnimationBuilder<double>(
      tween: Tween<double>(begin: 0, end: 1),
      duration: Duration(milliseconds: total),
      // The card holds still for its turn, then arrives: the curve carries the
      // delay instead of a timer, so nothing is left running behind it.
      curve: Interval(delay / total, 1, curve: Curves.easeOutCubic),
      builder: (BuildContext context, double t, Widget? child) => Opacity(
        opacity: t,
        child: Transform.translate(offset: Offset(0, (1 - t) * 10), child: child),
      ),
      child: child,
    );
  }
}

/// The doctor's page header: the face large in the middle of the page with the
/// name under it, shrinking into a small circle at the header's leading edge
/// with the name beside it as the page scrolls, and pinned once it is there.
///
/// The leading edge is the right in Arabic and the left in English, so the face
/// moves to the side the eye starts from without a second layout.
class DoctorPageHeader extends StatelessWidget {
  const DoctorPageHeader({required this.doctor, super.key});

  final CenterDoctor doctor;

  /// How tall the header is at rest, under the status bar.
  static const double expandedHeight = 212;

  static const double _faceBig = 116;
  static const double _faceSmall = 40;
  static const double _nameBig = 20;
  static const double _nameSmall = 15.5;

  /// The column the back button keeps at the leading edge.
  static const double _lead = 56;

  @override
  Widget build(BuildContext context) {
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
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
          final double total = constraints.maxHeight;
          final double rest = expandedHeight + status;
          final double shrunk = status + kToolbarHeight;
          final double span = rest - shrunk;
          // Nothing to animate over on a screen too short to shrink: the header
          // starts where it would have ended.
          final double t = span <= 0
              ? 1
              : ((rest - total) / span).clamp(0.0, 1.0);

          final double face = lerpDouble(_faceBig, _faceSmall, t)!;
          final double width = constraints.maxWidth;

          // The face's centre, measured from the leading edge: the page's
          // middle at rest, the small circle beside the back button once the
          // header is pinned.
          final double faceLead = lerpDouble(
            width / 2,
            _lead + _faceSmall / 2,
            t,
          )!;
          final double faceTop = lerpDouble(
            status + 18,
            status + (kToolbarHeight - _faceSmall) / 2,
            t,
          )!;

          // The name: centred under the face at rest, beside it once pinned.
          final double nameLead = lerpDouble(0, _lead + _faceSmall + 10, t)!;
          final double nameWidth = lerpDouble(
            width,
            width - (_lead + _faceSmall + 10) - AppSpacing.lg,
            t,
          )!;
          final double nameTop = lerpDouble(
            status + 18 + _faceBig + 10,
            status + (kToolbarHeight - 30) / 2,
            t,
          )!;

          return Stack(
            children: <Widget>[
              if ((doctor.photoUrl ?? '').isNotEmpty)
                Positioned(
                  left: rtl ? width - faceLead - face / 2 : faceLead - face / 2,
                  top: faceTop,
                  width: face,
                  height: face,
                  child: DoctorAvatar(
                    name: doctor.name,
                    id: doctor.id,
                    gender: doctor.gender,
                    photoUrl: doctor.photoUrl,
                    size: face,
                  ),
                ),
              Positioned(
                left: rtl ? width - nameLead - nameWidth : nameLead,
                top: nameTop,
                width: nameWidth,
                height: 30,
                child: Align(
                  alignment: Alignment.lerp(
                    Alignment.center,
                    AlignmentDirectional.centerStart.resolve(
                      Directionality.of(context),
                    ),
                    t,
                  )!,
                  child: Text(
                    doctor.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: lerpDouble(_nameBig, _nameSmall, t),
                      fontWeight: FontWeight.w700,
                      height: 1.2,
                      color: AppColors.text,
                    ),
                  ),
                ),
              ),
              Positioned(
                left: rtl ? width - _lead : 0,
                top: status + (kToolbarHeight - 48) / 2,
                width: _lead,
                height: 48,
                child: const BackButton(color: AppColors.text),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// One doctor's page: the days they have free, and the services they give.
///
/// The availability endpoint answers per offering, so the strip at the top is
/// the first service's calendar; choosing a day there opens that service's
/// times with the day already picked.
class DoctorPage extends StatefulWidget {
  const DoctorPage({
    required this.doctor,
    required this.providerName,
    required this.catalogue,
    super.key,
  });

  final CenterDoctor doctor;
  final String providerName;
  final ClinicCatalogue catalogue;


  @override
  State<DoctorPage> createState() => _DoctorPageState();
}

class _DoctorPageState extends State<DoctorPage> {
  bool _started = false;
  bool _loading = false;
  Object? _error;

  /// The doctor's week, branch by branch: each with the service that speaks
  /// for it there and that branch's calendar. The page shows one of them - the
  /// branch the patient is looking at - and the days under it are that
  /// branch's days only.
  List<_BranchWeek> _weeks = const <_BranchWeek>[];

  /// Whether any branch answered at all: a doctor with nothing free anywhere is
  /// a page that says so, not a page that failed to load.
  bool _answered = false;
  int _chosen = 0;

  _BranchWeek? get _week =>
      _weeks.isEmpty ? null : _weeks[_chosen.clamp(0, _weeks.length - 1)];

  Availability? get _availability => _week?.availability;
  Offering? get _calendarOffering => _week?.offering;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _loadCalendar();
    }
  }

  /// A branch's identity on an offering: its id when the API sends one, its
  /// name otherwise. Two offerings in one branch answer the same key.
  static String _branchKey(Offering offering) =>
      (offering.branchId ?? offering.branchName ?? '').trim();

  Future<void> _loadCalendar() async {
    final offerings = distinctOfferings(widget.doctor.offerings);
    if (offerings.isEmpty) {
      return;
    }

    // One week per branch. The API answers availability per offering and an
    // offering belongs to one branch, so the branches come from the offerings
    // and each is asked on its own.
    final Map<String, List<Offering>> byBranch = <String, List<Offering>>{};
    for (final Offering offering in offerings) {
      final String key = _branchKey(offering);
      byBranch.putIfAbsent(key, () => <Offering>[]).add(offering);
    }

    setState(() {
      _loading = true;
      _error = null;
    });
    _answered = false;

    final List<_BranchWeek?> answers = await Future.wait(
      <Future<_BranchWeek?>>[
        for (final List<Offering> branch in byBranch.values)
          _readBranch(branch),
      ],
    );
    if (!mounted) {
      return;
    }
    final List<_BranchWeek> found =
        answers.whereType<_BranchWeek>().toList(growable: false);

    setState(() {
      _weeks = found;
      // The branch with something free is the one the page opens on; the
      // patient changes it with the chips under the name.
      final int free = found.indexWhere(
        (_BranchWeek week) => week.days.isNotEmpty,
      );
      _chosen = free >= 0 ? free : 0;
      _error = found.isEmpty && !_answered ? StateError('availability') : null;
      _loading = false;
    });
  }

  /// One branch's week. The cheapest service there speaks for the branch; when
  /// it has nothing free the next one does. The services are asked at once.
  Future<_BranchWeek?> _readBranch(List<Offering> offerings) async {
    final sorted = <Offering>[...offerings]
      ..sort((Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor));
    final List<Offering> asked = sorted.take(3).toList(growable: false);
    final List<Availability?> answers = await Future.wait(
      <Future<Availability?>>[
        for (final Offering offering in asked)
          AppScope.of(context).marketplace
              .availability(offering.id)
              .then<Availability?>((Availability value) => value)
              .catchError((Object _) => null),
      ],
    );

    Availability? chosen;
    Offering? chosenOffering;
    Availability? published;
    Offering? publishedOffering;
    bool sawAnswer = false;
    for (int i = 0; i < asked.length; i++) {
      final Availability? answer = answers[i];
      if (answer == null) {
        continue;
      }
      sawAnswer = true;
      // A branch where the doctor published no week is not a branch of his page at
      // all: it has no times because he is not there, not because the day is full.
      if (!answer.hasSchedule) {
        continue;
      }
      published ??= answer;
      publishedOffering ??= asked[i];
      if (chosen == null && _openDays(answer).isNotEmpty) {
        chosen = answer;
        chosenOffering = asked[i];
      }
    }
    if (sawAnswer) {
      _answered = true;
    }

    // The branch with something free is the one the page opens on. A branch whose
    // week is published and full is still his branch, and the page says it is full
    // rather than hiding it - and a branch he never published in is not offered.
    final Availability? answer = chosen ?? published;
    if (answer == null) {
      return null;
    }
    final Offering offering = chosenOffering ?? publishedOffering ?? asked.first;
    final String name = (offering.branchName ?? '').trim().isNotEmpty
        ? offering.branchName!.trim()
        : (answer.branchName ?? '').trim();
    return _BranchWeek(name: name, offering: offering, availability: answer);
  }

  List<String> _openDays(Availability availability) {
    final grouped = <String, List<Slot>>{};
    final now = DateTime.now();
    for (final Slot slot in availability.slots) {
      if (!slot.startsAt.isAfter(now)) {
        continue;
      }
      final day = slot.startsAt;
      final key =
          '${day.year}-${day.month.toString().padLeft(2, '0')}-'
          '${day.day.toString().padLeft(2, '0')}';
      grouped.putIfAbsent(key, () => <Slot>[]).add(slot);
    }
    return daysWithSlots(grouped);
  }

  Map<String, List<Slot>> _byDay() {
    final grouped = <String, List<Slot>>{};
    final now = DateTime.now();
    for (final Slot slot in _availability?.slots ?? const <Slot>[]) {
      if (!slot.startsAt.isAfter(now)) {
        continue;
      }
      final day = slot.startsAt;
      final key =
          '${day.year}-${day.month.toString().padLeft(2, '0')}-'
          '${day.day.toString().padLeft(2, '0')}';
      grouped.putIfAbsent(key, () => <Slot>[]).add(slot);
    }
    return grouped;
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final doctor = widget.doctor;
    final grouped = _byDay();
    final today = DateTime.now();
    final openDays = daysWithSlots(grouped);

    // The branch the patient is looking at decides the services. A service the
    // doctor gives at another branch is not one they can book here, so it does
    // not sit on this page while that branch is chosen; a doctor in one branch
    // has no branch to choose and keeps the whole list.
    final List<Offering> allServices = distinctOfferings(doctor.offerings);
    final bool branchChosen = _weeks.length > 1 && _calendarOffering != null;
    final String chosenBranch =
        branchChosen ? _branchKey(_calendarOffering!) : '';
    final List<Offering> servicesHere = branchChosen
        ? allServices
              .where(
                (Offering offering) =>
                    offering.active && _branchKey(offering) == chosenBranch,
              )
              .toList(growable: false)
        : allServices;
    // A branch with nothing of this doctor's: no days to offer and no service
    // to book. The page says so once instead of drawing two empty sections.
    final bool nothingHere = branchChosen && servicesHere.isEmpty;

    return Scaffold(
      body: CustomScrollView(
        slivers: <Widget>[
          // The face and the name ride the header: large in the middle of the
          // page at rest, small at the leading edge once the page is scrolled,
          // so the patient keeps the doctor in front of them the whole way.
          DoctorPageHeader(doctor: doctor),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(
              AppSpacing.lg,
              AppSpacing.lg,
              AppSpacing.lg,
              AppSpacing.xxxl,
            ),
            sliver: SliverList(
              delegate: SliverChildListDelegate(<Widget>[
                // The branches under the name: the days below are the chosen
                // branch's days, and changing it changes the days.
                if (_weeks.length > 1) ...<Widget>[
                  _WeekChips(
                    names: <String>[for (final _BranchWeek w in _weeks) w.name],
                    chosen: _chosen,
                    onPick: (int index) => setState(() => _chosen = index),
                  ),
                  const SizedBox(height: AppSpacing.md),
                ],
                if (nothingHere)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                    child: Text(
                      l10n.t('doctors.noServicesHere'),
                      style: const TextStyle(
                        fontSize: 13,
                        color: AppColors.muted,
                      ),
                    ),
                  ),
                if (!nothingHere)
                  Text(l10n.t('booking.freeDays'), style: _sectionTitle),
            if (!nothingHere) const SizedBox(height: AppSpacing.sm),
            if (nothingHere)
              const SizedBox.shrink()
            else if (_loading)
              const SizedBox(height: 66, child: LoadingView(rows: 1))
            else if (_error != null)
              _InlineError(
                message: l10n.t('common.somethingWrong'),
                onRetry: _loadCalendar,
              )
            else if (openDays.isEmpty)
              Text(
                l10n.t('booking.noFreeTime'),
                style: const TextStyle(fontSize: 13, color: AppColors.muted),
              )
            else
              // The days the doctor is actually free on, as cards: the same rule
              // as the booking screen, so no day is a card with nothing behind
              // it, and no card is cut off at the edge of the screen.
              DayCards(
                days: openDays,
                grouped: grouped,
                selectedDay: null,
                today: today,
                locale: locale,
                l10n: l10n,
                cardHeight: DayCards.defaultCardHeight,
                onPick: (String key) => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => SlotPickerPage(
                      offering: _calendarOffering!,
                      providerName: widget.providerName,
                      serviceName:
                          widget.catalogue
                              .serviceFor(_calendarOffering!)
                              ?.name(locale) ??
                          l10n.t('clinics.offering'),
                      initialDay: key,
                    ),
                  ),
                ),
              ),
            if (!nothingHere) const SizedBox(height: AppSpacing.xl),
            if (!nothingHere)
              Text(l10n.t('doctors.services'), style: _sectionTitle),
            if (!nothingHere) const SizedBox(height: AppSpacing.sm),
            ...servicesHere.map((Offering offering) {
              final service = widget.catalogue.serviceFor(offering);
              final serviceName =
                  service?.name(locale) ?? l10n.t('clinics.offering');
              return Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.md),
                child: Container(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(AppRadius.card),
                    border: Border.all(color: AppColors.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          ServiceThumb(photoUrl: offering.servicePhotoUrl ?? service?.photoUrl),
                          const SizedBox(width: AppSpacing.md),
                          Expanded(
                            child: Text(
                              serviceName,
                              style: const TextStyle(
                                fontSize: 15,
                                fontWeight: FontWeight.w600,
                                color: AppColors.text,
                              ),
                            ),
                          ),
                          Text(
                            !offering.priceKnown
                                ? l10n.t('booking.priceLater')
                                : offering.priceMinor == 0
                                ? l10n.t('booking.free')
                                : formatMoney(
                                    offering.priceMinor,
                                    offering.currency,
                                    locale,
                                  ),
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              color: AppColors.primary,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      Text(
                        <String>[
                          if (offering.branchName != null) offering.branchName!,
                          l10n.t('clinics.minutes', <String, Object?>{
                            'count': offering.durationMinutes,
                          }),
                        ].join(' · '),
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppColors.muted,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.md),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton(
                          onPressed: () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => SlotPickerPage(
                                offering: offering,
                                providerName: widget.providerName,
                                serviceName: serviceName,
                              ),
                            ),
                          ),
                          child: Text(l10n.t('home.bookNow')),
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }),
              ]),
            ),
          ),
        ],
      ),
    );
  }
}

const TextStyle _sectionTitle = TextStyle(
  fontSize: 14,
  fontWeight: FontWeight.w600,
  color: AppColors.text,
);

/// One line where the calendar should be, when it could not be read: the screen
/// says so and offers the retry, instead of an empty week that reads as a fully
/// booked doctor.
class _InlineError extends StatelessWidget {
  const _InlineError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Row(
      children: <Widget>[
        const Icon(Icons.error_outline, size: 16, color: AppColors.muted),
        const SizedBox(width: AppSpacing.xs),
        Expanded(
          child: Text(
            message,
            style: const TextStyle(fontSize: 13, color: AppColors.muted),
          ),
        ),
        TextButton(onPressed: onRetry, child: Text(l10n.t('common.retry'))),
      ],
    );
  }
}

/// The centre's branches as a row of pills under the search box: all of them,
/// then one per branch. Picking one keeps only the doctors who work there.
class _BranchChips extends StatelessWidget {
  const _BranchChips({
    required this.branches,
    required this.chosen,
    required this.onPick,
  });

  final List<String> branches;
  final String? chosen;
  final ValueChanged<String?> onPick;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return SizedBox(
      height: 36,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.zero,
        children: <Widget>[
          _BranchPill(
            label: l10n.t('doctors.allBranches'),
            selected: chosen == null,
            onTap: () => onPick(null),
          ),
          for (final String name in branches) ...<Widget>[
            const SizedBox(width: 6),
            _BranchPill(
              label: name,
              selected: chosen == name,
              onTap: () => onPick(name),
            ),
          ],
        ],
      ),
    );
  }
}

class _BranchPill extends StatelessWidget {
  const _BranchPill({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primary : AppColors.background,
      borderRadius: BorderRadius.circular(AppRadius.pill),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.pill),
            border: Border.all(
              color: selected ? AppColors.primary : AppColors.border,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 11.5,
              fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
              color: selected ? Colors.white : AppColors.text,
            ),
          ),
        ),
      ),
    );
  }
}

/// The search box above the doctors: type a name, or the work they do.
class _SearchBox extends StatelessWidget {
  const _SearchBox({required this.controller});

  final TextEditingController controller;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return TextField(
      key: const Key('doctors-search'),
      controller: controller,
      textInputAction: TextInputAction.search,
      style: const TextStyle(fontSize: 14, color: AppColors.text),
      decoration: InputDecoration(
        hintText: l10n.t('doctors.searchHint'),
        prefixIcon: const Icon(Icons.search_rounded, size: 20),
        isDense: true,
        filled: true,
        fillColor: AppColors.surfaceAlt,
        contentPadding: const EdgeInsets.symmetric(vertical: 12),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(AppRadius.pill),
          borderSide: BorderSide.none,
        ),
      ),
    );
  }
}

/// One branch's week on the doctor's page: the place, the service that speaks
/// for it there, and the calendar the days are drawn from.
class _BranchWeek {
  const _BranchWeek({
    required this.name,
    required this.offering,
    required this.availability,
  });

  final String name;
  final Offering offering;
  final Availability availability;

  List<Slot> get slots => availability.slots;

  /// The days this branch has something free on, in order.
  List<String> get days {
    final Map<String, List<Slot>> grouped = <String, List<Slot>>{};
    final DateTime now = DateTime.now();
    for (final Slot slot in slots) {
      if (!slot.startsAt.isAfter(now)) {
        continue;
      }
      final DateTime day = slot.startsAt;
      final String key =
          '${day.year}-${day.month.toString().padLeft(2, '0')}-'
          '${day.day.toString().padLeft(2, '0')}';
      grouped.putIfAbsent(key, () => <Slot>[]).add(slot);
    }
    return daysWithSlots(grouped);
  }
}

/// The doctor's branches as pills under the name: the days below are the
/// chosen branch's days, never a mix of two places.
class _WeekChips extends StatelessWidget {
  const _WeekChips({
    required this.names,
    required this.chosen,
    required this.onPick,
  });

  final List<String> names;
  final int chosen;
  final ValueChanged<int> onPick;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 34,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.zero,
        children: <Widget>[
          for (int i = 0; i < names.length; i++) ...<Widget>[
            if (i > 0) const SizedBox(width: 6),
            _WeekPill(
              label: names[i],
              selected: i == chosen,
              onTap: () => onPick(i),
            ),
          ],
        ],
      ),
    );
  }
}

class _WeekPill extends StatelessWidget {
  const _WeekPill({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primary : AppColors.background,
      borderRadius: BorderRadius.circular(AppRadius.pill),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.pill),
            border: Border.all(
              color: selected ? AppColors.primary : AppColors.border,
            ),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 11.5,
              fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
              color: selected ? Colors.white : AppColors.text,
            ),
          ),
        ),
      ),
    );
  }
}
