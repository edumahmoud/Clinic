import 'dart:io';

import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

FakeBackend centreBackend({int upcoming = 1}) {
  final backend = FakeBackend()..upcomingCount = upcoming;
  backend.providers.add(<String, dynamic>{
    'id': FakeBackend.previewProviderId,
    'display_name': 'مركز إتقان لطب الأسنان',
    'provider_type': 'clinic',
    'country_code': 'EG',
    'default_currency': 'EGP',
  });
  return backend;
}

/// More than one visit: one horizontal row of the same card, swiped page by
/// page, with a dot per visit. One visit: the single card, nothing to swipe.
Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root != null) {
    final File file = File(
      '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
    if (file.existsSync()) {
      final FontLoader icons = FontLoader('MaterialIcons');
      icons.addFont(
        Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
      );
      await icons.load();
    }
  }
}

void main() {
  setUpAll(() async {
    await _loadFonts();
    await initializeDateFormatting();
  });

  tearDown(() => AppConfig.overrideCenter());

  testWidgets('every visit is a page in one row, nearest first', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend(upcoming: 3));
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    expect(find.byType(PageView), findsOneWidget);
    // The row measures itself with invisible copies of the cards, so the
    // visible ones are the PageView's own.
    Finder onPage(String name) =>
        find.descendant(of: find.byType(PageView), matching: find.text(name));
    // The nearest visit is the page that opens.
    expect(onPage('د. منى فؤاد'), findsOneWidget);
    // A dot per visit.
    final Row dots = tester.widget<Row>(
      find.byKey(const Key('next-appointment-dots')),
    );
    expect(dots.children.length, 3);

    // Arabic reads right to left, so the next card is a rightward swipe.
    await tester.drag(find.byType(PageView), const Offset(380, 0));
    await settle(tester);

    // The row settled on the second visit; the first card is only peeking at
    // the edge now, which is the row saying there is more on either side.
    final PageView view = tester.widget<PageView>(find.byType(PageView));
    expect(view.controller?.page?.round(), 1);
    expect(onPage('د. عمر فتحي'), findsWidgets);
  });

  testWidgets('one visit stays the single card it always was', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend());
    await harness.signIn();

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    expect(find.byType(PageView), findsNothing);
    expect(find.byKey(const Key('next-appointment-dots')), findsNothing);
    expect(find.byType(NextAppointmentCard), findsOneWidget);
    expect(find.text('التفاصيل'), findsOneWidget);
  });

  testWidgets('golden: the row of cards with its dots', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend(upcoming: 3));
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/81_next_appointment_row_ar.png'),
    );
  });

  testWidgets(
    'only the next visit says «موعدك القادم», the rest say «لاحقاً»',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
      final harness = Harness(backend: centreBackend(upcoming: 3));
      await harness.signIn();
      await harness.locale.setLocale(const Locale('ar'));

      await tester.pumpWidget(harness.screen(const CenterHome()));
      await settle(tester);

      Finder onPage(String text) =>
          find.descendant(of: find.byType(PageView), matching: find.text(text));

      List<NextAppointmentCard> cards() => tester
          .widgetList<NextAppointmentCard>(
            find.descendant(
              of: find.byType(PageView),
              matching: find.byType(NextAppointmentCard),
            ),
          )
          .toList();

      // The nearest visit says «موعدك القادم»; every card behind it says
      // «لاحقاً», whichever of them the patient swipes to.
      expect(cards().first.headerLabel, 'موعدك القادم');
      for (final NextAppointmentCard card in cards().skip(1)) {
        expect(card.headerLabel, 'لاحقاً');
      }
      expect(onPage('لاحقاً'), findsWidgets);

      await tester.drag(find.byType(PageView), const Offset(380, 0));
      await settle(tester);

      // Swiping to the second visit does not make it the next one: the first
      // visit is still coming, so the label stays «لاحقاً».
      expect(cards().first.headerLabel, 'موعدك القادم');
      expect(cards()[1].headerLabel, 'لاحقاً');
    },
  );

  testWidgets('the cards keep a gap, and every face shrinks with the swipe', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend(upcoming: 3));
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    // A gap: the page is narrower than the row, so two cards never share an
    // edge.
    final double pageWidth = tester.getSize(find.byType(PageView)).width;
    final double cardWidth = tester
        .getSize(
          find
              .descendant(
                of: find.byType(PageView),
                matching: find.byType(NextAppointmentCard),
              )
              .first,
        )
        .width;
    expect(cardWidth, lessThan(pageWidth - 8));

    // Mid-swipe: every card is scaled by its distance from the middle, so the
    // row moves as one. The card leaving and the card arriving are both part
    // way through the same animation.
    final TestGesture gesture = await tester.startGesture(
      tester.getCenter(find.byType(PageView)),
    );
    for (int i = 0; i < 6; i++) {
      await gesture.moveBy(const Offset(25, 0));
      await tester.pump(const Duration(milliseconds: 16));
    }

    final List<double> progress = <double>[
      for (final NextAppointmentCard card
          in tester.widgetList<NextAppointmentCard>(
            find.descendant(
              of: find.byType(PageView),
              matching: find.byType(NextAppointmentCard),
            ),
          ))
        card.swipeProgress ?? -1,
    ];
    // Two cards are in motion, and neither is sitting at rest.
    expect(progress.where((double p) => p > 0 && p < 1).length, 2);

    await gesture.up();
    await settle(tester);
  });

  testWidgets('golden: the row mid-swipe', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    AppConfig.overrideCenter(id: FakeBackend.previewProviderId);
    final harness = Harness(backend: centreBackend(upcoming: 3));
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    await tester.pumpWidget(harness.screen(const CenterHome()));
    await settle(tester);

    final TestGesture gesture = await tester.startGesture(
      tester.getCenter(find.byType(PageView)),
    );
    for (int i = 0; i < 6; i++) {
      await gesture.moveBy(const Offset(25, 0));
      await tester.pump(const Duration(milliseconds: 16));
    }

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/82_next_appointment_row_mid_swipe_ar.png'),
    );

    await gesture.up();
    await settle(tester);
  });
}
