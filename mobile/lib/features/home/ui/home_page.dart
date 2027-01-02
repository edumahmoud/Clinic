import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/branding.dart';
import '../../../core/format.dart';
import '../../../core/clock.dart';
import '../../../core/countdown.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/initials_avatar.dart';
import '../../../core/widgets/state_views.dart';
import '../../appointments/data/appointment_view.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../auth/models/user.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../../core/refresh.dart';
import '../../marketplace/models/marketplace.dart';
import '../../marketplace/ui/clinic_page.dart';
import '../../marketplace/ui/search_page.dart';
import '../../profile/ui/notifications_page.dart';

/// Where a patient lands: who they are, what is next, and which clinics exist.
class HomePage extends StatefulWidget {
  const HomePage({super.key});

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> with AutoRefresh<HomePage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  AppointmentView? _next;
  List<ClinicProvider> _clinics = const <ClinicProvider>[];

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
    final scope = AppScope.of(context);
    try {
      final upcoming = await scope.appointments.list();
      final clinics = await scope.marketplace.providers();
      final presenter = AppointmentPresenter(
        scope.marketplace,
        Localizations.localeOf(context).languageCode,
      );
      AppointmentView? next;
      if (upcoming.value.isNotEmpty) {
        final Appointment first = upcoming.value.first;
        next = await presenter.resolve(first);
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _next = next;
        _clinics = clinics.value.take(4).toList(growable: false);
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
    final user = AppScope.of(context).session.user;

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
              _Header(user: user),
              const SizedBox(height: AppSpacing.lg),
              _SearchField(
                hint: l10n.t('home.searchHint'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(builder: (_) => const SearchPage()),
                ),
              ),
              const SizedBox(height: AppSpacing.xl),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: AppSpacing.xxl),
                  child: Center(
                    child: CircularProgressIndicator(strokeWidth: 2.4),
                  ),
                )
              else if (_error != null)
                ErrorView(error: _error!, onRetry: _load)
              else ...<Widget>[
                NextAppointmentCard(
                  view: _next,
                  onOpen: _next == null
                      ? () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => const SearchPage(),
                          ),
                        )
                      : () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => BookingDetailsPage(
                              appointmentId: _next!.appointment.id,
                            ),
                          ),
                        ),
                ),
                const SizedBox(height: AppSpacing.xl),
                _SectionHeader(
                  title: l10n.t('home.clinicsNearYou'),
                  action: l10n.t('home.viewAll'),
                  onAction: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(builder: (_) => const SearchPage()),
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                if (_clinics.isEmpty)
                  EmptyView(
                    title: l10n.t('clinics.empty'),
                    body: l10n.t('clinics.emptyBody'),
                    icon: Icons.local_hospital_outlined,
                  )
                else
                  ..._clinics.map(
                    (clinic) => Padding(
                      padding: const EdgeInsets.only(bottom: AppSpacing.md),
                      child: _ClinicRow(
                        clinic: clinic,
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => ClinicPage(
                              providerId: clinic.id,
                              providerName: clinic.displayName,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.user});

  final User? user;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final name = user?.name ?? '';
    return Row(
      children: <Widget>[
        PhotoAvatar(
          initials: name.isEmpty ? '?' : initialsOf(name),
          photoUrl: user?.photoUrl,
          size: 44,
        ),
        const SizedBox(width: AppSpacing.md),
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
                  fontWeight: FontWeight.w600,
                  color: AppColors.text,
                ),
              ),
            ],
          ),
        ),
        IconButton(
          onPressed: () => Navigator.of(context).push(
            MaterialPageRoute<void>(builder: (_) => const NotificationsPage()),
          ),
          icon: const Icon(Icons.notifications_none_rounded),
          color: AppColors.text,
        ),
      ],
    );
  }
}

class _SearchField extends StatelessWidget {
  const _SearchField({required this.hint, required this.onTap});

  final String hint;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.pill),
      child: Container(
        height: 48,
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
        decoration: BoxDecoration(
          color: AppColors.surfaceAlt,
          borderRadius: BorderRadius.circular(AppRadius.pill),
          border: Border.all(color: AppColors.border),
        ),
        child: Row(
          children: <Widget>[
            const Icon(Icons.search_rounded, size: 20, color: AppColors.muted),
            const SizedBox(width: AppSpacing.sm),
            Expanded(
              child: Text(
                hint,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 13, color: AppColors.subtle),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The card the home screen and the centre home share.
/// One height for the appointment slot, whether it holds a booking or an
/// invitation: the page never changes height when one comes or goes.
const double kNextAppointmentCardHeight = 162;

/// The space between the name block and the date line.
///
/// The card keeps its height; this is where its spare height goes. Above the
/// date the room reads as breathing, and the date and the button land with a
/// normal inset under them instead of sitting on a band of empty coral.
const double kNextAppointmentDateLead = AppSpacing.lg + 16;

/// The doctor's face on the next-appointment card: twice the circle it used to
/// be, hanging over the card's top edge.
const double kNextAppointmentFace = 96;

/// How much of that face sits above the card's edge: a quarter of it, so the
/// face still breaks the card's line while the card itself comes up close under
/// the header instead of floating below it.
const double kNextAppointmentFaceOverhang = 28;

/// The drop the card's own header line takes when a face hangs on the edge, so
/// «موعدك القادم» clears the picture instead of touching it. The face hangs
/// mostly outside the card now, so the line needs no drop of its own.
const double kNextAppointmentHeaderDrop = 0;

class NextAppointmentCard extends StatefulWidget {
  const NextAppointmentCard({
    required this.view,
    this.onOpen,
    this.actionLabel,
    this.headerLabel,
    this.swipeProgress,
    this.scrollPosition,
    super.key,
  });

  final AppointmentView? view;
  final VoidCallback? onOpen;

  /// What the card's header line says. The first visit in the row is the next
  /// one; the ones after it say «لاحقاً».
  final String? headerLabel;

  /// How far this card is from the middle of its row: 0 in the middle, 1 a
  /// whole page away. It drives the face exactly the way the page's scroll
  /// does, so a card sliding out of the row shrinks like a card being scrolled
  /// up - the same curve, the same range, one number.
  final double? swipeProgress;

  /// The page's own scroll, when the card sits inside something that scrolls
  /// sideways too (the row): the nearest scrollable there is the row itself,
  /// and the face must keep following the page, not the swipe.
  final ScrollPosition? scrollPosition;

  /// What the button inside the card says. A centre home opens the details; a
  /// marketplace home offers the reschedule it has always offered.
  final String? actionLabel;

  @override
  State<NextAppointmentCard> createState() => _NextAppointmentCardState();
}

class _NextAppointmentCardState extends State<NextAppointmentCard> {
  final GlobalKey _cardKey = GlobalKey();

  /// The picture itself: a test holds it to the header's line and to the
  /// button's, at every scroll position.
  final GlobalKey _faceKey = GlobalKey();

  ScrollPosition? _position;

  /// The card's distance from the top of the scroll view's content. It does not
  /// change as the page moves, so it is read once and the face's size is
  /// worked out from the scroll offset itself, in the same frame the page
  /// moves. Measuring the card after the frame left it one frame behind, and a
  /// frame was enough for the picture to jump while the page scrolled quickly.
  double? _contentTop;

  /// How far the card sits below the pinned header when the page is at its
  /// top. The picture's shrink is spread over exactly that distance, so it is
  /// at its full size until the card starts coming up to the header.
  double? _restGap;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final ScrollPosition? position =
        widget.scrollPosition ?? Scrollable.maybeOf(context)?.position;
    if (!identical(position, _position)) {
      _position?.removeListener(_onScroll);
      _position = position?..addListener(_onScroll);
    }
    _measure();
  }

  @override
  void didUpdateWidget(NextAppointmentCard oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!identical(oldWidget.view, widget.view)) {
      _contentTop = null;
    }
    _measure();
  }

  @override
  void dispose() {
    _position?.removeListener(_onScroll);
    super.dispose();
  }

  void _onScroll() {
    // The offset has already changed when this runs, and the frame that shows
    // it has not been built yet: a rebuild here paints the face where the
    // scroll has just put the card, never where it was a frame ago.
    if (mounted) {
      setState(() {});
    }
  }

  /// Where the card sits in the scroll view's content, read once the page has
  /// been laid out. Only the offset is kept, so nothing here is ever a frame
  /// behind the scroll.
  void _measure() {
    if (_measuring) {
      return;
    }
    _measuring = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _measuring = false;
      if (!mounted) {
        return;
      }
      final RenderObject? card = _cardKey.currentContext?.findRenderObject();
      final ScrollPosition? position = _position;
      if (card is! RenderBox || !card.hasSize || position == null) {
        return;
      }
      final double cardTop = card.localToGlobal(Offset.zero).dy;
      final double contentTop = cardTop + position.pixels;
      final double headerBottom =
          MediaQuery.paddingOf(context).top + kToolbarHeight;
      final double restGap = (contentTop - headerBottom).clamp(1.0, 400.0);
      if ((contentTop - (_contentTop ?? -1e9)).abs() > 0.01 ||
          (restGap - (_restGap ?? -1e9)).abs() > 0.01) {
        setState(() {
          _contentTop = contentTop;
          _restGap = restGap;
        });
      }
    });
  }

  bool _measuring = false;

  /// The doctor's face in its white ring, at [size].
  Widget _ringedFace(double size, AppointmentView view) => Container(
    key: _faceKey,
    padding: const EdgeInsets.all(2),
    decoration: const BoxDecoration(
      color: Colors.white,
      shape: BoxShape.circle,
    ),
    child: DoctorAvatar(
      name: view.doctorName ?? '',
      id: view.doctorId,
      gender: view.doctorGender,
      photoUrl: view.doctorPhotoUrl,
      size: size,
    ),
  );

  @override
  Widget build(BuildContext context) {
    final AppointmentView? view = widget.view;
    final VoidCallback? onOpen = widget.onOpen;
    final String? actionLabel = widget.actionLabel;
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    if (view == null) {
      // The same slot, the same height as the card it replaces, so nothing on
      // the page moves when a booking appears or goes. A calm tint, never the
      // coral: this is an invitation, not an appointment.
      return Container(
        width: double.infinity,
        constraints: const BoxConstraints(
          minHeight: kNextAppointmentCardHeight,
        ),
        padding: const EdgeInsets.all(AppSpacing.lg),
        decoration: BoxDecoration(
          color: AppColors.primarySoft,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppColors.border),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.max,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              children: <Widget>[
                Container(
                  width: 42,
                  height: 42,
                  decoration: const BoxDecoration(
                    color: Colors.white,
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
                    Icons.calendar_month_rounded,
                    size: 21,
                    color: AppColors.primary,
                  ),
                ),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: Text(
                    l10n.t('home.noUpcoming'),
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                      color: AppColors.text,
                    ),
                  ),
                ),
              ],
            ),
            SizedBox(
              height: 46,
              child: FilledButton(
                onPressed: onOpen,
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.inkSafe(AppColors.primary),
                  foregroundColor: Colors.white,
                  shape: const StadiumBorder(),
                ),
                child: Text(
                  l10n.t('home.bookNow'),
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ),
          ],
        ),
      );
    }

    final appointment = view.appointment;
    // How long until the visit, on the same rule the bookings list uses: a
    // booking that was called off or has already happened says nothing.
    final String? countdown = appointment.isLive
        ? countdownLabel(appointment.startsAt, appNow(), l10n)
        : null;
    // What the card calls the visit: the doctor, or the service when the
    // doctor is not named. Under it, the specialty and the service itself - a
    // visit with no service attached simply has none of it, and says nothing.
    final String doctorName = (view.doctorName ?? '').trim();
    final String service = (view.serviceName ?? '').trim();
    final String specialty = (view.doctorSpecialty ?? '').trim();
    final String title = doctorName.isNotEmpty
        ? doctorName
        : (service.isNotEmpty ? service : l10n.t('appointments.details'));
    final String subtitle = <String>[
      specialty,
      doctorName.isEmpty ? '' : service,
    ].where((String part) => part.isNotEmpty).join(' · ');
    // The card carries the doctor's own photo when there is one, and nothing
    // drawn when there is not: a placeholder at this size crowds the time.
    final hasFace = (view.doctorPhotoUrl ?? '').isNotEmpty;
    final Widget card = Container(
      // A floor, not a height: the card keeps the size it has always had, so
      // the page does not jump when a booking appears, and a long name makes
      // it taller instead of pushing its last line out.
      constraints: BoxConstraints(
        minHeight:
            kNextAppointmentCardHeight +
            (hasFace ? kNextAppointmentHeaderDrop : 0),
      ),
      padding: EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.lg + (hasFace ? kNextAppointmentHeaderDrop : 0),
        AppSpacing.lg,
        AppSpacing.lg,
      ),
      decoration: BoxDecoration(
        // The centre's own colour, not one baked into the build. Every word on
        // it is white, so a pale brand is drawn in its own deep shade instead of
        // making the card unreadable.
        color: AppColors.inkSafe(AppColors.primary),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Row(
            children: <Widget>[
              const Icon(
                Icons.event_note_rounded,
                size: 16,
                color: Color(0xEBFFFFFF),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  widget.headerLabel ?? l10n.t('home.nextAppointment'),
                  style: const TextStyle(
                    fontSize: 12,
                    color: Color(0xEBFFFFFF),
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              if (countdown != null) ...<Widget>[
                const SizedBox(width: AppSpacing.sm),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 8,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    // The centre's second colour, worn by the chip that counts
                    // down. The ink on it is chosen from the colour itself: a
                    // pale second colour takes dark ink, not white.
                    color: AppColors.inkSafe(Branding.current.secondaryAccent),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    countdown,
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      color: AppColors.inkOn(
                        AppColors.inkSafe(Branding.current.secondaryAccent),
                      ),
                    ),
                  ),
                ),
              ],
              // Room for the face that hangs over this corner: the picture is
              // drawn on the card's edge, so the header's own line stops
              // before it instead of running under it.
              if (hasFace)
                SizedBox(width: kNextAppointmentFace + AppSpacing.sm),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          Text(
            title,
            // A name wraps to a second line and then stops: the card grows by
            // that line, and a name longer than two lines is shortened rather
            // than allowed to push the date off the card.
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w700,
              color: Colors.white,
            ),
          ),
          // One line under the name: the doctor's own specialty, and what the
          // visit is for - the service the centre booked, in the centre's own
          // words. It shares the line the specialty already had, so the card
          // says more without growing. The centre's name is not a line about a
          // person, and the patient is already in that centre: it stays in the
          // page's header.
          if (subtitle.isNotEmpty) ...<Widget>[
            const SizedBox(height: 2),
            Text(
              subtitle,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: Color(0xEBFFFFFF),
              ),
            ),
          ],
          const SizedBox(height: kNextAppointmentDateLead),
          Row(
            children: <Widget>[
              const Icon(Icons.schedule_rounded, size: 16, color: Colors.white),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Text(
                    formatDayTime(appointment.startsAt, locale),
                    maxLines: 1,
                    // White, like every other word on this surface.
                    style: const TextStyle(
                      fontSize: 13.5,
                      fontWeight: FontWeight.w600,
                      color: Colors.white,
                    ),
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              // The action shares the date's row, at the card's own end:
              // the left in Arabic, the right in English.
              TextButton(
                onPressed: onOpen,
                style: TextButton.styleFrom(
                  backgroundColor: Colors.white,
                  foregroundColor: AppColors.inkSafe(AppColors.primary),
                  padding: const EdgeInsets.symmetric(
                    horizontal: AppSpacing.md,
                    vertical: AppSpacing.xs,
                  ),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                // The button opens the visit: that is what the caller wires it to on
                // every screen that draws this card. Its word has to be the action, so
                // the fallback is the visit, not the change that lives inside it.
                child: Text(actionLabel ?? l10n.t('home.details')),
              ),
            ],
          ),
          // The reference, on the card the patient opens the app to: it is what the
          // desk asks for at the door and what the call centre reads back, and a card
          // without it sends them to another screen to find it.
          if ((appointment.bookingReference ?? '').trim().isNotEmpty) ...<Widget>[
            const SizedBox(height: 6),
            Text(
              '${l10n.t('booking.reference')}: '
              '${appointment.bookingReference!.trim()}',
              style: const TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: Color(0xEBFFFFFF),
              ),
            ),
          ],
        ],
      ),
    );

    if (!hasFace) {
      return KeyedSubtree(key: _cardKey, child: card);
    }

    // The face hangs on the card's top edge, half outside it: the patient
    // meets the doctor's face at the size a face is read at, and the words
    // stay inside the card where the coral carries them.
    // The face keeps its full size while the card is clear of the header, and
    // comes down to six tenths as the card goes under it, sliding with it so
    // no part of the picture is ever hidden behind the header. Both move with
    // the scroll position itself, so the change is continuous, not a step.
    final double? contentTop = _contentTop;
    final ScrollPosition? position = _position;
    final double headerBottom =
        MediaQuery.paddingOf(context).top + kToolbarHeight;
    // Where the pinned header's bottom edge falls on the card: the card's own
    // place in the content, less how far the page has scrolled, is where the
    // card is now.
    final double line = (contentTop == null || position == null)
        ? double.negativeInfinity
        : headerBottom - (contentTop - position.pixels);
    // The picture starts closing in when the card is one face away from the
    // header, and is at six tenths of its size by the time the card is under
    // it. From there it travels with the card and goes under the header with
    // the rest of the page, like any other content.
    final double reach = _restGap ?? kNextAppointmentFace;
    final double close = line.isFinite
        ? ((line + reach) / reach).clamp(0.0, 1.0)
        : 0.0;
    // The scroll and the swipe are the same motion to the face: the row's
    // distance is added to the page's scroll, so a card half-way out of the
    // row is drawn exactly as a card half-way up the page. One number for the
    // size and the overhang both, never a second effect stacked on the first.
    final double swipe = (widget.swipeProgress ?? 0).clamp(0.0, 1.0);
    final double fold = (close + swipe).clamp(0.0, 1.0);
    final double face = kNextAppointmentFace * (1 - 0.4 * fold);
    // At the end of the shrink the picture is the size the card carries it at,
    // and it sits inside the card's own edge, not over it: from there it is
    // part of the card and goes under the header with the rest of the page.
    final double faceTop = -kNextAppointmentFaceOverhang * (1 - fold);

    return Padding(
      key: _cardKey,
      padding: const EdgeInsets.only(top: kNextAppointmentFaceOverhang),
      child: Stack(
        clipBehavior: Clip.none,
        children: <Widget>[
          card,
          PositionedDirectional(
            top: faceTop,
            end: AppSpacing.lg,
            child: _ringedFace(face, view),
          ),
        ],
      ),
    );
  }
}

class _SectionHeader extends StatelessWidget {
  const _SectionHeader({required this.title, this.action, this.onAction});

  final String title;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: <Widget>[
        Expanded(
          child: Text(
            title,
            style: const TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w600,
              color: AppColors.text,
            ),
          ),
        ),
        if (action != null)
          TextButton(onPressed: onAction, child: Text(action!)),
      ],
    );
  }
}

class _ClinicRow extends StatelessWidget {
  const _ClinicRow({required this.clinic, required this.onTap});

  final ClinicProvider clinic;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
            children: <Widget>[
              InitialsAvatar(initials: clinic.initials, size: 40),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      clinic.displayName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: AppColors.text,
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
              const Icon(Icons.chevron_right_rounded, color: AppColors.subtle),
            ],
          ),
        ),
      ),
    );
  }
}
