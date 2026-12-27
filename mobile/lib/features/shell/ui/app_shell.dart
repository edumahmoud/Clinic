import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/layout/insets.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/ui/medical_record_tab.dart';
import '../../appointments/ui/my_bookings_page.dart';
import '../../departments/ui/departments_page.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../home/ui/center_home.dart';
import '../../home/ui/home_page.dart';
import '../../marketplace/ui/branches_page.dart';
import '../../marketplace/ui/search_page.dart';
import '../../profile/ui/account_page.dart';

/// One destination in the bar.
class _Destination {
  const _Destination({
    required this.icon,
    required this.selectedIcon,
    required this.label,
  });

  final IconData icon;
  final IconData selectedIcon;
  final String label;
}

/// The patient's tabs.
///
/// A centre build has five: departments, doctors, home, appointments, account.
/// The marketplace build keeps its own five. Every tab looks the same; the only
/// thing that moves is the pill under the open one.
class AppShell extends StatefulWidget {
  const AppShell({this.initialIndex, super.key});

  /// Omitted, a centre build opens on home.
  final int? initialIndex;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late int _index = widget.initialIndex ?? (AppConfig.isSingleProvider ? 2 : 0);

  /// When the last back press on home happened, for the two-press exit.
  DateTime? _lastBack;

  /// The pages move under the finger: a sideways drag anywhere the page itself
  /// owns turns to the next tab, and a tap on the bar animates the same way.
  /// The tabs the patient has opened. A tab is built the first time it is
  /// reached and kept from then on, so coming back to it finds the scroll
  /// position and the loaded list where they were, while a tab nobody has
  /// opened is never built and never asks the API for anything.
  final Set<int> _opened = <int>{};

  void _select(int index) {
    if (index == _index) {
      // A tap on the tab you are already on is not a movement.
      return;
    }
    HapticFeedback.selectionClick();
    setState(() => _index = index);
  }

  /// A sideways drag ends: the page turns to the next tab in that direction,
  /// in one step.
  ///
  /// The tabs in between are not dragged through, built or loaded on the way:
  /// a patient swiping from home to their account passes the appointments tab
  /// without that tab waking up and asking the API for a list they never
  /// looked at. A drag that starts on a horizontal row belongs to that row and
  /// never reaches this, and a slow drag under the threshold is a scroll that
  /// ended, not a page turn.
  void _onSwipeEnd(DragEndDetails details, int pageCount) {
    final double velocity = details.primaryVelocity ?? 0;
    if (velocity.abs() < 160) {
      return;
    }
    // A right-to-left swipe goes forward in a left-to-right screen and back in
    // an Arabic one: the direction the finger travels is the direction the
    // pages would have moved.
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
    final bool forward = rtl ? velocity > 0 : velocity < 0;
    final int next = _index + (forward ? 1 : -1);
    if (next < 0 || next >= pageCount) {
      return;
    }
    _select(next);
  }

  /// The doctors, one tap from the home page's «عرض الكل»: they are a page of
  /// their own now, not a tab, because the bar's second tab is the branches.
  void _openDoctors(String providerId) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => DoctorsPage(
          providerId: providerId,
          providerName: AppConfig.brandName,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final single = AppConfig.isSingleProvider;
    final providerId = AppConfig.centerProviderId.trim();

    final pages = single
        ? <Widget>[
            DepartmentsPage(
              providerId: providerId,
              providerName: AppConfig.brandName,
            ),
            BranchesPage(providerId: providerId),
            CenterHome(
              onOpenDoctors: () => _openDoctors(providerId),
              onOpenBookings: () => _select(3),
            ),
            const MyBookingsPage(),
            const AccountPage(),
          ]
        : <Widget>[
            const HomePage(),
            const SearchPage(embedded: true),
            const MyBookingsPage(),
            const MedicalRecordTab(),
            const AccountPage(),
          ];

    final destinations = single
        ? <_Destination>[
            _Destination(
              icon: Icons.grid_view_outlined,
              selectedIcon: Icons.grid_view_rounded,
              label: l10n.t('nav.departments'),
            ),
            _Destination(
              icon: Icons.place_outlined,
              selectedIcon: Icons.place_rounded,
              label: l10n.t('nav.branches'),
            ),
            _Destination(
              icon: Icons.home_outlined,
              selectedIcon: Icons.home_rounded,
              label: l10n.t('nav.home'),
            ),
            _Destination(
              icon: Icons.calendar_month_outlined,
              selectedIcon: Icons.calendar_month_rounded,
              label: l10n.t('nav.appointments'),
            ),
            _Destination(
              icon: Icons.person_outline_rounded,
              selectedIcon: Icons.person_rounded,
              label: l10n.t('nav.account'),
            ),
          ]
        : <_Destination>[
            _Destination(
              icon: Icons.home_outlined,
              selectedIcon: Icons.home_rounded,
              label: l10n.t('nav.home'),
            ),
            _Destination(
              icon: Icons.search_rounded,
              selectedIcon: Icons.search_rounded,
              label: l10n.t('nav.search'),
            ),
            _Destination(
              icon: Icons.calendar_month_outlined,
              selectedIcon: Icons.calendar_month_rounded,
              label: l10n.t('nav.bookings'),
            ),
            _Destination(
              icon: Icons.description_outlined,
              selectedIcon: Icons.description_rounded,
              label: l10n.t('nav.record'),
            ),
            _Destination(
              icon: Icons.person_outline_rounded,
              selectedIcon: Icons.person_rounded,
              label: l10n.t('nav.account'),
            ),
          ];

    final index = _index.clamp(0, pages.length - 1);
    _opened.add(index);
    final reduceMotion = MediaQuery.maybeDisableAnimationsOf(context) ?? false;

    final homeIndex = single ? 2 : 0;

    return PopScope(
      // Back is a step inside the app. Only the home tab lets it leave, and only
      // on the second press within two and a half seconds.
      canPop: false,
      onPopInvokedWithResult: (bool didPop, Object? result) {
        if (didPop) {
          return;
        }
        if (index != homeIndex) {
          _select(homeIndex);
          return;
        }
        final now = DateTime.now();
        if (_lastBack != null &&
            now.difference(_lastBack!) < const Duration(milliseconds: 2500)) {
          SystemNavigator.pop();
          return;
        }
        _lastBack = now;
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text(l10n.t('shell.pressAgainToExit')),
              duration: const Duration(milliseconds: 2000),
              behavior: SnackBarBehavior.floating,
            ),
          );
      },
      child: Scaffold(
        // The tabs sit side by side, so a sideways drag turns the page. The
        // gesture arena sorts the rest: a drag that starts on a horizontal row
        // belongs to that row, and a vertical drag belongs to the page's own
        // list, so neither is stolen by the page turn.
        body: GestureDetector(
          // The gesture is the page turn itself: the pages never move under
          // the finger, so nothing between the two tabs is ever shown.
          onHorizontalDragEnd: (DragEndDetails details) =>
              _onSwipeEnd(details, pages.length),
          // No transition is drawn on the pages themselves: a fade would have
          // to rebuild the tree it wraps, and rebuilding is what threw away
          // the scroll position the patient left behind.
          child: IndexedStack(
            index: index,
            children: <Widget>[
              for (int i = 0; i < pages.length; i++)
                if (_opened.contains(i))
                  _KeepAlive(child: pages[i])
                else
                  const SizedBox.shrink(),
            ],
          ),
        ),
        bottomNavigationBar: _BottomBar(
          key: const Key('bottom-bar'),
          index: index,
          destinations: destinations,
          onSelect: _select,
          reduceMotion: reduceMotion,
        ),
      ),
    );
  }
}

/// The bar itself: a pale pill slides under the open tab, its icon grows a
/// little, and everything else stays quiet and grey.
class _BottomBar extends StatelessWidget {
  const _BottomBar({
    super.key,
    required this.index,
    required this.destinations,
    required this.onSelect,
    required this.reduceMotion,
  });

  final int index;
  final List<_Destination> destinations;
  final ValueChanged<int> onSelect;
  final bool reduceMotion;

  static const double _height = 68;

  /// One size for every label in the bar, taken from the longest one: a label
  /// that shrinks on its own would make its tab read smaller than the others.
  /// Without this, English lost the tail of "My appointments".
  static double _labelScale(
    BuildContext context,
    List<_Destination> destinations,
    double itemWidth,
    TextStyle style,
  ) {
    final TextDirection direction = Directionality.of(context);
    final TextScaler scaler = MediaQuery.textScalerOf(context);
    final double room = itemWidth - 6;
    double scale = 1;
    // Measured with the label's own font and with the weight the chosen tab
    // uses, because the chosen one is the widest: an estimate from a style the
    // label never wears cut the last word off in English.
    final TextStyle measured = style.copyWith(fontWeight: FontWeight.w600);
    for (final _Destination destination in destinations) {
      final TextPainter painter = TextPainter(
        text: TextSpan(text: destination.label, style: measured),
        textDirection: direction,
        textScaler: scaler,
        maxLines: 1,
      )..layout();
      if (painter.width > room && painter.width > 0) {
        final double fit = room / painter.width;
        if (fit < scale) {
          scale = fit;
        }
      }
    }
    return scale.clamp(0.7, 1.0);
  }

  @override
  Widget build(BuildContext context) {
    final duration = reduceMotion
        ? Duration.zero
        : const Duration(milliseconds: 260);
    final count = destinations.length;

    // The device's own bottom inset is added to the bar, not taken out of it: the bar
    // used to be a fixed 68 pixels with the inset subtracted inside it, so on a phone with
    // three navigation buttons the icons were clipped at the top edge and the labels sat
    // under the system buttons. The content keeps its full height and the inset is space
    // below it - and its height comes from the phone, so three buttons and a gesture
    // handle are each given their own room instead of one number standing for both.
    final double inset = context.insets.bottom;

    return SizedBox(
      height: _height + inset,
      child: Stack(
        children: <Widget>[
          const Positioned(
            left: 0,
            right: 0,
            top: 0,
            bottom: 0,
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: AppColors.background,
                border: Border(top: BorderSide(color: AppColors.border)),
              ),
            ),
          ),
          Positioned(
            left: 0,
            right: 0,
            top: 0,
            bottom: 0,
            child: Padding(
              padding: EdgeInsets.only(bottom: inset),
              child: SizedBox(
                height: _height,
                child: LayoutBuilder(
                  builder: (BuildContext context, BoxConstraints constraints) {
                    final double itemWidth =
                        constraints.maxWidth / (count == 0 ? 1 : count);
                    final TextStyle labelStyle =
                        (Theme.of(context).textTheme.labelSmall ??
                                const TextStyle())
                            .copyWith(
                              fontSize: _TabButton._labelSize,
                              height: 1.1,
                            );
                    final double labelScale = _labelScale(
                      context,
                      destinations,
                      itemWidth,
                      labelStyle,
                    );
                    return Row(
                      children: <Widget>[
                        for (int i = 0; i < count; i++)
                          Expanded(
                            child: _TabButton(
                              destination: destinations[i],
                              active: i == index,
                              duration: duration,
                              labelScale: labelScale,
                              onTap: () => onSelect(i),
                            ),
                          ),
                      ],
                    );
                  },
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _TabButton extends StatelessWidget {
  const _TabButton({
    required this.destination,
    required this.active,
    required this.duration,
    required this.labelScale,
    required this.onTap,
  });

  final _Destination destination;
  final bool active;
  final Duration duration;

  /// The size the bar worked out for its labels, so a longer word in another
  /// language shrinks to fit instead of losing its tail.
  final double labelScale;
  final VoidCallback onTap;

  static const Color _idle = Color(0xFF8A9AA5);
  static const double _labelSize = 10.5;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: active,
      label: destination.label,
      child: InkWell(
        onTap: onTap,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: <Widget>[
            // The chosen tab lifts its icon seven pixels, in the centre's
            // colour, and settles back down when it is no longer chosen.
            TweenAnimationBuilder<double>(
              tween: Tween<double>(begin: 0, end: active ? 1 : 0),
              duration: active
                  ? const Duration(milliseconds: 240)
                  : const Duration(milliseconds: 200),
              curve: active ? Curves.easeOutBack : Curves.easeOutCubic,
              builder: (BuildContext context, double t, Widget? child) {
                return Transform.translate(
                  offset: Offset(0, -7 * t),
                  child: child,
                );
              },
              child: Icon(
                active ? destination.selectedIcon : destination.icon,
                size: 22,
                color: active ? AppColors.primary : _idle,
              ),
            ),
            const SizedBox(height: 3),
            AnimatedDefaultTextStyle(
              duration: const Duration(milliseconds: 200),
              // The theme's own style, so the Arabic face is the one the rest of
              // the app uses.
              style:
                  (Theme.of(context).textTheme.labelSmall ?? const TextStyle())
                      .copyWith(
                        fontSize: _labelSize * labelScale,
                        height: 1.1,
                        fontWeight: active ? FontWeight.w600 : FontWeight.w500,
                        color: active ? AppColors.primary : _idle,
                      ),
              // The label is given the tab's whole width and is scaled down to
              // it, never cut: a word that does not fit shrinks by the same
              // amount as every other label, and the bar's height never moves
              // because the line's box is fixed.
              child: SizedBox(
                height: 14,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    destination.label,
                    maxLines: 1,
                    softWrap: false,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Keeps a tab's state while another tab is on screen: a half-typed form, a
/// scroll position, a loaded list all survive the page being out of view.
class _KeepAlive extends StatefulWidget {
  const _KeepAlive({required this.child});

  final Widget child;

  @override
  State<_KeepAlive> createState() => _KeepAliveState();
}

class _KeepAliveState extends State<_KeepAlive>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return widget.child;
  }
}
