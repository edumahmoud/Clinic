import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/widgets/service_thumb.dart';
import '../../../core/widgets/state_views.dart';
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

  /// What sits under the name: the speciality when there is one, otherwise the
  /// services they give.
  String get subtitle =>
      (specialty ?? '').isNotEmpty ? specialty! : serviceNames.join(' · ');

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

class _DoctorsPageState extends State<DoctorsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  Cached<ClinicCatalogue>? _catalogue;

  /// What the patient typed in the search box: a name, or the work a doctor
  /// does, so "تقويم" finds the orthodontist too.
  final TextEditingController _query = TextEditingController();

  @override
  void initState() {
    super.initState();
    _query.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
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
                  final found = _search(all);
                  return RefreshIndicator(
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
/// The face on a doctor's card. A fixed height rather than a ratio: the card
/// is measured by its content in every list it appears in, and a ratio cannot
/// answer that question.
const double kDoctorCardFaceHeight = 130;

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
    final Widget face = SizedBox(
      // One height for the face on every card, a little shorter than the card
      // is wide: the card is its own content, so a face that sized itself from
      // the width left an empty band under the name wherever the row was
      // measured taller than the picture.
      height: kDoctorCardFaceHeight,
      width: double.infinity,
      child: ClipRect(
        child: FittedBox(
          fit: BoxFit.cover,
          child: DoctorAvatar(
            name: doctor.name,
            id: doctor.id,
            gender: doctor.gender,
            photoUrl: doctor.photoUrl,
            size: 200,
            circle: false,
            // A tall photograph keeps the head instead of losing it.
            alignment: Alignment.topCenter,
          ),
        ),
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
          boxShadow: <BoxShadow>[
            // A neutral shadow only. A shadow in the card's own colour made a
            // halo around the tile and the whole card read as faded.
            BoxShadow(
              color: const Color(0x141F2A33),
              blurRadius: 14,
              spreadRadius: -2,
              offset: const Offset(0, 6),
            ),
          ],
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
                        if (_workLine(doctor).isNotEmpty) ...<Widget>[
                          const SizedBox(height: 2),
                          Text(
                            _workLine(doctor),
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

/// The line under the name: the work the doctor gives, and the speciality only
/// when there is no work to name. A centre's every doctor is a dentist, so the
/// word "أسنان" on each card says nothing the page has not said already.
String _workLine(CenterDoctor doctor) {
  // Every doctor in a centre is a dentist: the word on its own is not work, so
  // it never takes the line under the name.
  const Set<String> generic = <String>{
    'أسنان',
    'اسنان',
    'الأسنان',
    'طب أسنان',
    'أسنان عام',
    'dentist',
    'dentistry',
    'dental',
  };
  final List<String> work = doctor.serviceNames
      .map((String name) => name.trim())
      .where((String name) => name.isNotEmpty && !generic.contains(name.toLowerCase()))
      .toList(growable: false);
  if (work.isNotEmpty) {
    return work.join(' · ');
  }
  final String specialty = (doctor.specialty ?? '').trim();
  return generic.contains(specialty.toLowerCase()) ? '' : specialty;
}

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
            child: SizedBox(width: half, child: cards.first),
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
              Expanded(child: cards[i]),
              SizedBox(width: spacing),
              Expanded(
                child: hasSecond ? cards[i + 1] : const SizedBox.shrink(),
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
  Availability? _availability;
  Offering? _calendarOffering;
  Object? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _loadCalendar();
    }
  }

  Future<void> _loadCalendar() async {
    final offerings = distinctOfferings(widget.doctor.offerings);
    if (offerings.isEmpty) {
      return;
    }
    final sorted = <Offering>[...offerings]
      ..sort((Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor));
    setState(() {
      _loading = true;
      _error = null;
    });

    // The API answers per offering, so the strip is one offering's calendar.
    // The cheapest speaks first; when it has nothing free the next one does,
    // rather than showing an empty week under a heading that promises free
    // days. The three are asked at once: one round trip instead of three in a
    // row, and the cheapest with a free day is the one shown.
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
    if (!mounted) {
      return;
    }

    Availability? first;
    Availability? chosen;
    Offering? chosenOffering;
    for (int i = 0; i < asked.length; i++) {
      final Availability? answer = answers[i];
      if (answer == null) {
        continue;
      }
      first ??= answer;
      if (chosen == null && _openDays(answer).isNotEmpty) {
        chosen = answer;
        chosenOffering = asked[i];
      }
    }

    setState(() {
      _availability = chosen ?? first;
      _calendarOffering = chosenOffering ?? asked.first;
      // Nothing came back at all: the screen says so instead of pretending the
      // doctor is fully booked.
      _error = first == null ? StateError('availability') : null;
      _loading = false;
    });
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

    return Scaffold(
      appBar: AppBar(title: Text(doctor.name)),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            // No name and no centre's name above the calendar: the name is in
            // the app bar, and the centre is on the logo the patient came
            // through. The face stays, because it is the one thing the bar
            // cannot carry.
            if ((doctor.photoUrl ?? '').isNotEmpty) ...<Widget>[
              Center(
                child: DoctorAvatar(
                  name: doctor.name,
                  id: doctor.id,
                  gender: doctor.gender,
                  photoUrl: doctor.photoUrl,
                  size: 72,
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
            ],
            Text(l10n.t('booking.freeDays'), style: _sectionTitle),
            const SizedBox(height: AppSpacing.sm),
            if (_loading)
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
            const SizedBox(height: AppSpacing.xl),
            Text(l10n.t('doctors.services'), style: _sectionTitle),
            const SizedBox(height: AppSpacing.sm),
            ...distinctOfferings(doctor.offerings).map((Offering offering) {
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
                          ServiceThumb(
                            photoUrl:
                                offering.servicePhotoUrl ?? service?.photoUrl,
                            serviceName: serviceName,
                          ),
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
                            offering.priceMinor == 0
                                ? l10n.t('booking.free')
                                : formatMoney(
                                    offering.priceMinor,
                                    offering.currency,
                                    locale,
                                  ),
                            style: const TextStyle(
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
          ],
        ),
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
