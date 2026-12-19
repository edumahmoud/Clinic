import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:clinicflow/features/home/ui/single_provider_home.dart';
import 'package:clinicflow/features/marketplace/ui/search_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  tearDown(() => AppConfig.overrideProvider());

  testWidgets('a build that names one clinic opens on that clinic',
      (tester) async {
    AppConfig.overrideProvider(
      id: FakeBackend.previewProviderId,
      name: 'عيادة النور',
    );
    final backend = FakeBackend();
    backend.providers.add(<String, dynamic>{
      'id': FakeBackend.previewProviderId,
      'display_name': 'عيادة النور',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    });
    final harness = Harness(backend: backend);
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    // No list to choose from: the clinic's own page is the first screen.
    expect(find.byType(SingleProviderHome), findsOneWidget);
    expect(find.byType(HomePage), findsNothing);
    // skipOffstage: false, because a marketplace tab lives offstage in the
    // shell's IndexedStack and a default finder would not see it either way.
    expect(find.byType(SearchPage, skipOffstage: false), findsNothing);
    expect(find.text('عيادة النور'), findsWidgets);
    expect(find.text('كشف أسنان'), findsWidgets);
  });

  testWidgets('without a provider id the marketplace is unchanged',
      (tester) async {
    AppConfig.overrideProvider();
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.byType(HomePage), findsOneWidget);
    expect(find.byType(SingleProviderHome), findsNothing);
    expect(find.byType(SearchPage, skipOffstage: false), findsOneWidget);
  });

  testWidgets('a provider id that is not on the server says so', (tester) async {
    AppConfig.overrideProvider(id: 'no-such-provider');
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();

    await tester.pumpWidget(await harness.readyApp());
    await settle(tester);

    expect(find.text('المركز ده مش متاح دلوقتي.'), findsOneWidget);
  });
}
