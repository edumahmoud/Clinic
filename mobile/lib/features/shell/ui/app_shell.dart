import 'package:flutter/material.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/ui/medical_record_tab.dart';
import '../../appointments/ui/my_bookings_page.dart';
import '../../home/ui/home_page.dart';
import '../../doctors/ui/doctors_page.dart';
import '../../home/ui/center_home.dart';
import '../../marketplace/ui/search_page.dart';
import '../../profile/ui/account_page.dart';

/// The five tabs from the design: home, search, bookings, record, account.
class AppShell extends StatefulWidget {
  const AppShell({this.initialIndex = 0, super.key});

  final int initialIndex;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late int _index = widget.initialIndex;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final single = AppConfig.isSingleProvider;

    // A centre build swaps the marketplace tab for the centre's own doctors,
    // and its home is the centre's home.
    final pages = <Widget>[
      if (single)
        CenterHome(
          onOpenDoctors: () => setState(() => _index = 1),
          onOpenBookings: () => setState(() => _index = 2),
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

    return Scaffold(
      body: IndexedStack(index: _index.clamp(0, pages.length - 1), children: pages),
      bottomNavigationBar: DecoratedBox(
        decoration: const BoxDecoration(
          border: Border(top: BorderSide(color: AppColors.border)),
        ),
        child: NavigationBar(
          selectedIndex: _index,
          onDestinationSelected: (index) => setState(() => _index = index),
          destinations: <Widget>[
            NavigationDestination(
              icon: const Icon(Icons.home_outlined),
              selectedIcon: const Icon(Icons.home_rounded),
              label: l10n.t('nav.home'),
            ),
            if (single)
              NavigationDestination(
                icon: const Icon(Icons.groups_outlined),
                selectedIcon: const Icon(Icons.groups_rounded),
                label: l10n.t('nav.doctors'),
              )
            else
              NavigationDestination(
                icon: const Icon(Icons.search_rounded),
                label: l10n.t('nav.search'),
              ),
            NavigationDestination(
              icon: const Icon(Icons.calendar_month_outlined),
              selectedIcon: const Icon(Icons.calendar_month_rounded),
              label: l10n.t('nav.bookings'),
            ),
            if (!single)
              NavigationDestination(
                icon: const Icon(Icons.description_outlined),
                selectedIcon: const Icon(Icons.description_rounded),
                label: l10n.t('nav.record'),
              ),
            NavigationDestination(
              icon: const Icon(Icons.person_outline_rounded),
              selectedIcon: const Icon(Icons.person_rounded),
              label: l10n.t('nav.account'),
            ),
          ],
        ),
      ),
    );
  }
}
