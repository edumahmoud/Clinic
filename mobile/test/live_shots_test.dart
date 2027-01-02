import 'dart:io';

import 'package:clinicflow/app_scope.dart';
import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/core/net/api_client.dart';
import 'package:clinicflow/core/net/token_holder.dart';
import 'package:clinicflow/core/storage/cache_store.dart';
import 'package:clinicflow/core/storage/token_store.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/features/appointments/data/appointments_repository.dart';
import 'package:clinicflow/features/appointments/data/notifications_repository.dart';
import 'package:clinicflow/features/auth/data/auth_repository.dart';
import 'package:clinicflow/features/auth/data/session_controller.dart';
import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/marketplace/data/marketplace_repository.dart';
import 'package:clinicflow/features/roles/data/membership_repository.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

/// The live API, for the screenshots that have to show the centre's own data.
///
/// Skipped unless `LIVE_TOKEN` and `LIVE_PROVIDER` are set: a test run with no
/// network, or with a token that has expired, must not fail the suite.
const String _baseUrl = 'https://clinicflow-api-production-dcdb7d4b.up.railway.app/api/v1';

/// flutter_test answers every HTTP request with 400. This puts the real client
/// back, for the images as well as the API calls.
class _RealHttp extends HttpOverrides {
  @override
  HttpClient createHttpClient(SecurityContext? context) {
    final HttpOverrides? saved = HttpOverrides.current;
    HttpOverrides.global = null;
    try {
      return HttpClient();
    } finally {
      HttpOverrides.global = saved;
    }
  }
}

class _Live {
  _Live(this.token, this.providerId);

  final String token;
  final String providerId;

  late final http.Client client = http.Client();
  late final TokenHolder holder = TokenHolder();
  late final SessionController session;
  late final MarketplaceRepository marketplace;
  late final LocaleController locale = LocaleController(initial: const Locale('ar'));

  Future<void> start() async {
    holder.token = token;
    final tokens = MemoryTokenStore();
    await tokens.write(token);
    final api = ApiClient(
      baseUrl: _baseUrl,
      client: client,
      tokenProvider: holder.read,
      onUnauthorized: () async {},
    );
    final cache = MemoryCacheStore();
    session = SessionController(
      auth: AuthRepository(api),
      tokens: tokens,
      cache: cache,
      holder: holder,
      memberships: MembershipRepository(api),
    );
    marketplace = MarketplaceRepository(api, cache);
    await session.bootstrap();
  }

  Widget screen(Widget child) => AppScope(
    session: session,
    locale: locale,
    auth: AuthRepository(
      ApiClient(
        baseUrl: _baseUrl,
        client: client,
        tokenProvider: holder.read,
        onUnauthorized: () async {},
      ),
    ),
    marketplace: marketplace,
    appointments: AppointmentsRepository(
      ApiClient(
        baseUrl: _baseUrl,
        client: client,
        tokenProvider: holder.read,
        onUnauthorized: () async {},
      ),
      MemoryCacheStore(),
    ),
    notifications: NotificationsRepository(
      ApiClient(
        baseUrl: _baseUrl,
        client: client,
        tokenProvider: holder.read,
        onUnauthorized: () async {},
      ),
    ),
    memberships: MembershipRepository(
      ApiClient(
        baseUrl: _baseUrl,
        client: client,
        tokenProvider: holder.read,
        onUnauthorized: () async {},
      ),
    ),
    child: MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: buildAppTheme(),
      locale: const Locale('ar'),
      supportedLocales: L10n.supportedLocales,
      localizationsDelegates: const <LocalizationsDelegate<Object>>[
        L10n.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      builder: (BuildContext context, Widget? inner) => L10nScope(
        tag: 'ar',
        child: Directionality(
          textDirection: TextDirection.rtl,
          child: inner ?? const SizedBox.shrink(),
        ),
      ),
      home: child,
    ),
  );
}

/// Lets the real network finish: inside runAsync the clock is real, so the
/// requests and the pictures actually arrive before the frame is photographed.
Future<void> _settleLive(WidgetTester tester, Widget screen) async {
  await tester.runAsync(() async {
    await tester.pumpWidget(screen);
    for (int i = 0; i < 30; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 150));
      await tester.pump();
    }
    for (final Element element in find.byType(Image).evaluate()) {
      final Image image = element.widget as Image;
      try {
        await precacheImage(image.image, element);
      } catch (_) {
        // A picture that does not arrive is the letters underneath.
      }
    }
    await tester.pump();
  });
  await tester.pump();
}

/// The app's own fonts: without them every Arabic word photographs as a box.
Future<void> _loadFonts() async {
  const Map<String, List<String>> fonts = <String, List<String>>{
    'IBMPlexSansArabic': <String>[
      'assets/fonts/IBMPlexSansArabic-Regular.ttf',
      'assets/fonts/IBMPlexSansArabic-Medium.ttf',
      'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
      'assets/fonts/IBMPlexSansArabic-Bold.ttf',
    ],
  };
  for (final MapEntry<String, List<String>> entry in fonts.entries) {
    final FontLoader loader = FontLoader(entry.key);
    for (final String path in entry.value) {
      loader.addFont(rootBundle.load(path));
    }
    await loader.load();
  }
  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root != null) {
    final File file = File(
      '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
    if (file.existsSync()) {
      final FontLoader loader = FontLoader('MaterialIcons');
      loader.addFont(
        Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
      );
      await loader.load();
    }
  }
}

void main() {
  setUpAll(_loadFonts);

  final String? token = Platform.environment['LIVE_TOKEN'];
  final String? provider = Platform.environment['LIVE_PROVIDER'];

  testWidgets(
    'live: the departments tab, from the centre its own API',
    (tester) async {
      HttpOverrides.global = _RealHttp();
      addTearDown(() => HttpOverrides.global = null);
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      final live = _Live(token!, provider!);
      await tester.runAsync(live.start);

      await _settleLive(
        tester,
        live.screen(
          DepartmentsPage(
            providerId: provider,
            providerName: 'مركز إتقان لطب الأسنان',
          ),
        ),
      );
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('goldens/51_live_departments_ar.png'),
      );
    },
    skip: token == null || provider == null,
  );
}
