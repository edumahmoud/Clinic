import 'package:flutter/material.dart';

import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/ui/medical_record_tab.dart';
import '../../appointments/ui/my_bookings_page.dart';
import '../../home/ui/home_page.dart';
import '../../home/ui/single_provider_home.dart';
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

    final pages = <Widget>[
      if (single) const SingleProviderHome() else const HomePage(),
      if (!single) const SearchPage(embedded: true),
      const MyBookingsPage(),
      const MedicalRecordTab(),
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
              icon: Icon(single ? Icons.storefront_outlined : Icons.home_outlined),
              selectedIcon:
                  Icon(single ? Icons.storefront_rounded : Icons.home_rounded),
              label: l10n.t(single ? 'nav.clinic' : 'nav.home'),
            ),
            if (!single)
              NavigationDestination(
                icon: const Icon(Icons.search_rounded),
                label: l10n.t('nav.search'),
              ),
            NavigationDestination(
              icon: const Icon(Icons.calendar_month_outlined),
              selectedIcon: const Icon(Icons.calendar_month_rounded),
              label: l10n.t('nav.bookings'),
            ),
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
