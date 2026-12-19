import 'package:flutter/material.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/ui/medical_record_tab.dart';
import '../../appointments/ui/my_bookings_page.dart';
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

/// The tabs from the design: home, doctors (or search), bookings, record,
/// account.
///
/// Moving between them is one motion: a pill slides under the chosen
/// destination and the new page fades in with a short horizontal push. Every
/// page stays mounted, so coming back never reloads anything.
class AppShell extends StatefulWidget {
  const AppShell({this.initialIndex = 0, super.key});

  final int initialIndex;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late int _index = widget.initialIndex;
  int _previous = 0;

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

    final pages = <Widget>[
      if (single)
        CenterHome(
          onOpenDoctors: () => _select(1),
          onOpenBookings: () => _select(2),
        )
      else
        const HomePage(),
      if (single)
        DoctorsPage(providerId: AppConfig.centerProviderId.trim())
      else
        const SearchPage(embedded: true),
      const MyBookingsPage(),
      // A centre build keeps the bar to four: home, doctors, bookings, account.
      if (!single) const MedicalRecordTab(),
      const AccountPage(),
    ];

    final destinations = <_Destination>[
      _Destination(
        icon: Icons.home_outlined,
        selectedIcon: Icons.home_rounded,
        label: l10n.t('nav.home'),
      ),
      if (single)
        _Destination(
          icon: Icons.groups_outlined,
          selectedIcon: Icons.groups_rounded,
          label: l10n.t('nav.doctors'),
        )
      else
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
      if (!single)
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

  static const Color _activePill = Color(0xFF3FB6B0);

  @override
  Widget build(BuildContext context) {
    final duration = reduceMotion
        ? Duration.zero
        : const Duration(milliseconds: 260);
    final count = destinations.length;

    return DecoratedBox(
      decoration: const BoxDecoration(
        color: AppColors.background,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 64,
          child: LayoutBuilder(
            builder: (BuildContext context, BoxConstraints constraints) {
              final itemWidth = constraints.maxWidth / count;
              // -1 is the leading edge in the current reading direction, so the
              // pill starts under the first tab in Arabic and in English.
              final alignment = count == 1
                  ? 0.0
                  : -1 + 2 * (index / (count - 1));

              return Stack(
                children: <Widget>[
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
    );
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

  @override
  Widget build(BuildContext context) {
    const idle = Color(0xFF8A9AA5);

    return Semantics(
      button: true,
      selected: active,
      label: destination.label,
      child: InkWell(
        onTap: onTap,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: <Widget>[
            AnimatedScale(
              scale: active ? 1.12 : 1,
              duration: duration,
              curve: Curves.easeOutCubic,
              child: Icon(
                active ? destination.selectedIcon : destination.icon,
                size: 22,
                color: active ? Colors.white : idle,
              ),
            ),
            const SizedBox(height: 3),
            AnimatedDefaultTextStyle(
              duration: duration,
              // The theme's own style, so the Arabic face is the one the rest of
              // the app uses.
              style:
                  (Theme.of(context).textTheme.labelSmall ?? const TextStyle())
                      .copyWith(
                        fontSize: 10.5,
                        height: 1.1,
                        fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                        color: active ? Colors.white : idle,
                      ),
              child: Text(destination.label, maxLines: 1),
            ),
          ],
        ),
      ),
    );
  }
}
