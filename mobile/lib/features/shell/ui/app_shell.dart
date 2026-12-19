import 'package:flutter/material.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/tooth_icon.dart';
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
    this.prominent = false,
  });

  final IconData icon;
  final IconData selectedIcon;
  final String label;

  /// The tab in the middle of the bar: home, lifted out of the bar on a disc.
  final bool prominent;
}

/// The patient's tabs.
///
/// A centre build has five, with home in the middle standing proud of the bar:
/// departments, doctors, home, appointments, account. The marketplace build
/// keeps its own five without the centre tab.
///
/// Moving between them is one motion: a pill slides under the chosen
/// destination and the new page fades in with a short horizontal push. Every
/// page stays mounted, so coming back never reloads anything.
class AppShell extends StatefulWidget {
  const AppShell({this.initialIndex, super.key});

  /// Omitted, a centre build opens on home and the marketplace on its home
  /// too.
  final int? initialIndex;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late int _index =
      widget.initialIndex ?? (AppConfig.isSingleProvider ? 2 : 0);
  late int _previous = _index;

  static const Duration _motion = Duration(milliseconds: 260);

  void _select(int index) {
    if (index == _index) {
      // A tap on the tab you are already on is not a movement.
      return;
    }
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
              prominent: true,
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
/// little, and everything else stays quiet and grey. The middle tab sits on a
/// disc of its own, lifted above the bar.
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

  static const Color _activePill = Color(0xFF3FB6B0);

  /// The band the tabs sit in, and the room the lifted disc takes above it.
  static const double _band = 64;
  static const double _lift = 22;

  @override
  Widget build(BuildContext context) {
    final duration =
        reduceMotion ? Duration.zero : const Duration(milliseconds: 260);
    final count = destinations.length;
    final lifted = destinations.indexWhere(
      (_Destination destination) => destination.prominent,
    );
    final hasLift = lifted >= 0;

    return SizedBox(
      height: _band + (hasLift ? _lift : 0),
      child: Stack(
        children: <Widget>[
          // The bar's own surface starts below the lifted disc, so the disc
          // floats over the page instead of being cut off by the bar.
          Positioned(
            left: 0,
            right: 0,
            top: hasLift ? _lift : 0,
            bottom: 0,
            child: const DecoratedBox(
              decoration: BoxDecoration(
                color: AppColors.background,
                border: Border(top: BorderSide(color: AppColors.border)),
              ),
            ),
          ),
          Positioned(
            left: 0,
            right: 0,
            top: hasLift ? _lift : 0,
            bottom: 0,
            child: SafeArea(
              top: false,
              child: SizedBox(
                height: _band,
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
                        if (index != lifted)
                          AnimatedAlign(
                            alignment: AlignmentDirectional(alignment, 0),
                            duration: duration,
                            curve: Curves.easeOutCubic,
                            child: SizedBox(
                              width: itemWidth,
                              height: 56,
                              child: Center(
                                child: AnimatedContainer(
                                  duration: duration,
                                  curve: Curves.easeOutCubic,
                                  width: itemWidth - 14,
                                  height: 38,
                                  decoration: BoxDecoration(
                                    color: _activePill,
                                    borderRadius: BorderRadius.circular(19),
                                  ),
                                ),
                              ),
                            ),
                          ),
                        Row(
                          children: <Widget>[
                            for (int i = 0; i < count; i++)
                              Expanded(
                                child: _TabButton(
                                  destination: destinations[i],
                                  active: i == index,
                                  duration: duration,
                                  lift: hasLift && i == lifted,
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

class _TabButton extends StatelessWidget {
  const _TabButton({
    required this.destination,
    required this.active,
    required this.duration,
    required this.onTap,
    this.lift = false,
  });

  final _Destination destination;
  final bool active;
  final Duration duration;
  final VoidCallback onTap;

  /// This is the middle tab: its icon rides a disc above the bar.
  final bool lift;

  static const Color _idle = Color(0xFF8A9AA5);

  @override
  Widget build(BuildContext context) {
    final TextStyle labelStyle =
        (Theme.of(context).textTheme.labelSmall ?? const TextStyle()).copyWith(
      fontSize: lift ? 11 : 10.5,
      height: 1.1,
      fontWeight: active ? FontWeight.w700 : FontWeight.w500,
      color: active ? (lift ? AppColors.primary : Colors.white) : _idle,
    );

    return Semantics(
      button: true,
      selected: active,
      label: destination.label,
      child: InkWell(
        onTap: onTap,
        child: lift
            ? Stack(
                clipBehavior: Clip.none,
                alignment: Alignment.bottomCenter,
                children: <Widget>[
                  // The disc is drawn from the top of the bar's own box, so it
                  // stands proud of the band; the label keeps the bottom.
                  Positioned(
                    top: -_BottomBar._lift + 4,
                    child: AnimatedScale(
                      scale: active ? 1.06 : 1,
                      duration: duration,
                      curve: Curves.easeOutCubic,
                      child: Container(
                        width: 50,
                        height: 50,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: AppColors.primary,
                          border: Border.all(
                            color: AppColors.background,
                            width: 3,
                          ),
                          boxShadow: const <BoxShadow>[
                            BoxShadow(
                              color: Color(0x1F0F7355),
                              blurRadius: 12,
                              offset: Offset(0, 4),
                            ),
                          ],
                        ),
                        // Home is a tooth, not a house: it is a dental
                        // centre's app. Drawn, so it stays sharp at any size.
                        child: const ToothIcon(size: 26, color: Colors.white),
                      ),
                    ),
                  ),
                  // The label sits on the bar's own surface, under the disc,
                  // never across it.
                  Positioned(
                    left: 0,
                    right: 0,
                    bottom: 4,
                    child: Center(
                      child: AnimatedDefaultTextStyle(
                        duration: duration,
                        style: labelStyle,
                        child: Text(destination.label, maxLines: 1),
                      ),
                    ),
                  ),
                ],
              )
            : Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: <Widget>[
                  AnimatedScale(
                    scale: active ? 1.12 : 1,
                    duration: duration,
                    curve: Curves.easeOutCubic,
                    child: Icon(
                      active ? destination.selectedIcon : destination.icon,
                      size: 22,
                      color: active ? Colors.white : _idle,
                    ),
                  ),
                  const SizedBox(height: 3),
                  AnimatedDefaultTextStyle(
                    duration: duration,
                    // The theme's own style, so the Arabic face is the one the
                    // rest of the app uses.
                    style: labelStyle,
                    child: Text(destination.label, maxLines: 1),
                  ),
                ],
              ),
      ),
    );
  }
}
