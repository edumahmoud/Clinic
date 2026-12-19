import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/ui/medical_record_tab.dart';
import '../../appointments/ui/my_bookings_page.dart';
import '../../departments/ui/departments_page.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../home/ui/center_home.dart';
import '../../home/ui/home_page.dart';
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
  late int _previous = _index;

  static const Duration _motion = Duration(milliseconds: 260);

  void _select(int index) {
    if (index == _index) {
      // A tap on the tab you are already on is not a movement.
      return;
    }
    HapticFeedback.selectionClick();
    setState(() {
      _previous = _index;
      _index = index;
    });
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
            DoctorsPage(providerId: providerId),
            CenterHome(
              onOpenDoctors: () => _select(1),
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
              icon: Icons.groups_outlined,
              selectedIcon: Icons.groups_rounded,
              label: l10n.t('nav.doctors'),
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
    final reduceMotion = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    final forward = index >= _previous ? 1.0 : -1.0;

    return Scaffold(
      body: TweenAnimationBuilder<double>(
        key: ValueKey<int>(index),
        tween: Tween<double>(begin: reduceMotion ? 1 : 0, end: 1),
        duration: reduceMotion ? Duration.zero : _motion,
        curve: Curves.easeOutCubic,
        builder: (BuildContext context, double t, Widget? child) {
          return Opacity(
            opacity: 0.35 + 0.65 * t,
            child: FractionalTranslation(
              translation: Offset(forward * 0.04 * (1 - t), 0),
              child: child,
            ),
          );
        },
        child: IndexedStack(index: index, children: pages),
      ),
      bottomNavigationBar: _BottomBar(
        key: const Key('bottom-bar'),
        index: index,
        destinations: destinations,
        onSelect: _select,
        reduceMotion: reduceMotion,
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

  static const Color _activePill = Color(0xFFC9452F);
  static const double _height = 64;

  @override
  Widget build(BuildContext context) {
    final duration =
        reduceMotion ? Duration.zero : const Duration(milliseconds: 260);
    final count = destinations.length;

    return SizedBox(
      height: _height,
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
            child: SafeArea(
              top: false,
              child: SizedBox(
                height: _height,
                child: LayoutBuilder(
                  builder: (BuildContext context, BoxConstraints constraints) {
                    final itemWidth = constraints.maxWidth / count;
                    // -1 is the leading edge in the current reading direction,
                    // so the pill starts under the first tab in Arabic and in
                    // English.
                    final alignment = count == 1
                        ? 0.0
                        : -1 + 2 * (index / (count - 1));

                    return Stack(
                      children: <Widget>[
                        TabIndicator(
                          alignment: alignment,
                          itemWidth: itemWidth,
                          duration: duration,
                          color: _activePill,
                        ),
                        Row(
                          children: <Widget>[
                            for (int i = 0; i < count; i++)
                              Expanded(
                                child: _TabButton(
                                  destination: destinations[i],
                                  active: i == index,
                                  duration: duration,
                                  onTap: () => onSelect(i),
                                ),
                              ),
                          ],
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

/// The pill that slides under the open tab.
///
/// It is its own widget on purpose: the motion is the only thing that changes
/// when the design changes, so it changes here and nowhere else. The pill runs
/// to its new tab in 420ms on easeOutQuint, stretching to 1.45× at the halfway
/// point and settling back to its own width as it arrives.
class TabIndicator extends StatefulWidget {
  const TabIndicator({
    required this.alignment,
    required this.itemWidth,
    required this.duration,
    required this.color,
    super.key,
  });

  final double alignment;
  final double itemWidth;
  final Duration duration;
  final Color color;

  @override
  State<TabIndicator> createState() => _TabIndicatorState();
}

class _TabIndicatorState extends State<TabIndicator>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    // A zero duration means "no animation", and a controller cannot run on it.
    duration: widget.duration == Duration.zero
        ? const Duration(milliseconds: 1)
        : widget.duration,
    value: 1,
  );
  late final CurvedAnimation _move = CurvedAnimation(
    parent: _controller,
    curve: Curves.easeOutQuint,
  );

  late double _from = widget.alignment;
  late double _to = widget.alignment;

  @override
  void didUpdateWidget(covariant TabIndicator oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.alignment != widget.alignment) {
      _from = oldWidget.alignment;
      _to = widget.alignment;
      _controller
        ..duration = widget.duration
        ..forward(from: 0);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _move,
      builder: (BuildContext context, Widget? child) {
        final t = _move.value;
        final alignment = _from + (_to - _from) * t;
        // One sine hump: widest in the middle of the run, its own width at both
        // ends.
        final stretch = 1 + 0.45 * (t <= 0 || t >= 1 ? 0 : _sine(t));
        return Align(
          alignment: AlignmentDirectional(alignment, 0),
          child: SizedBox(
            width: widget.itemWidth,
            height: 56,
            child: Center(
              child: Container(
                width: (widget.itemWidth - 14) * stretch,
                height: 38,
                decoration: BoxDecoration(
                  color: widget.color,
                  borderRadius: BorderRadius.circular(19),
                  boxShadow: const <BoxShadow>[
                    BoxShadow(
                      color: Color(0x33000000),
                      blurRadius: 6,
                      offset: Offset(0, 2),
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }

  double _sine(double t) {
    // sin(pi * t) without importing dart:math for one call.
    final double x = (t - 0.5) * 3.141592653589793;
    final double c = 1 - x * x / 2 + x * x * x * x / 24 - x * x * x * x * x * x / 720;
    return c < 0 ? 0 : c;
  }
}

class _TabButton extends StatelessWidget {
  const _TabButton({
    required this.destination,
    required this.active,
    required this.duration,
    required this.onTap,
  });

  final _Destination destination;
  final bool active;
  final Duration duration;
  final VoidCallback onTap;

  static const Color _idle = Color(0xFF8A9AA5);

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
            TweenAnimationBuilder<double>(
              // The icon swells as the pill arrives and settles back to its own
              // size; a tap that changes nothing does not move it.
              key: ValueKey<bool>(active),
              tween: Tween<double>(begin: active ? 0 : 1, end: 1),
              duration: duration,
              curve: Curves.easeOutQuint,
              builder: (BuildContext context, double t, Widget? child) {
                final swell = active ? 1 + 0.18 * _hump(t) : 1.0;
                return Transform.scale(scale: swell, child: child);
              },
              child: Icon(
                active ? destination.selectedIcon : destination.icon,
                size: 22,
                color: active ? Colors.white : _idle,
              ),
            ),
            const SizedBox(height: 3),
            AnimatedDefaultTextStyle(
              duration: const Duration(milliseconds: 180),
              // The theme's own style, so the Arabic face is the one the rest of
              // the app uses.
              style:
                  (Theme.of(context).textTheme.labelSmall ?? const TextStyle())
                      .copyWith(
                        fontSize: 10.5,
                        height: 1.1,
                        fontWeight: active ? FontWeight.w600 : FontWeight.w500,
                        color: active ? Colors.white : _idle,
                      ),
              child: Text(destination.label, maxLines: 1),
            ),
          ],
        ),
      ),
    );
  }
}

/// One smooth hump from 0 to 1 and back to 0, peaking in the middle.
double _hump(double t) {
  if (t <= 0 || t >= 1) {
    return 0;
  }
  final double x = (t - 0.5) * 3.141592653589793;
  final double c =
      1 - x * x / 2 + x * x * x * x / 24 - x * x * x * x * x * x / 720;
  return c < 0 ? 0 : c;
}
