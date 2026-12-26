import 'dart:io';

import 'package:clinicflow/core/clock.dart';
import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/features/appointments/data/appointment_view.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:clinicflow/features/appointments/ui/appointment_card.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The booking card in its three states, drawn by the widget the app uses.
///
/// محجوز, تم التأكيد, and a visit that moved: the last one carries the time it came
/// from, struck through under the time it moved to, and the reference the desk asks for
/// at the door.
const Map<String, List<String>> _fonts = <String, List<String>>{
  'IBMPlexSansArabic': <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Medium.ttf',
    'assets/fonts/IBMPlexSansArabic-SemiBold.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ],
};

Future<void> _loadFonts() async {
  for (final MapEntry<String, List<String>> entry in _fonts.entries) {
    final FontLoader loader = FontLoader(entry.key);
    for (final String path in entry.value) {
      loader.addFont(rootBundle.load(path));
    }
    await loader.load();
  }

  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root == null) {
    return;
  }
  final File icons = File(
    '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
  );
  if (icons.existsSync()) {
    final FontLoader loader = FontLoader('MaterialIcons');
    loader.addFont(
      Future<ByteData>.value(ByteData.view(icons.readAsBytesSync().buffer)),
    );
    await loader.load();
  }
}

Future<void> _settle(WidgetTester tester, {int steps = 10}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

Map<String, dynamic> _appointment({
  required String confirmationState,
  DateTime? previousStartsAt,
}) {
  final DateTime when = DateTime.utc(2027, 3, 4, 15, 30);
  final Map<String, dynamic> json = FakeBackend().appointment();
  return <String, dynamic>{
    ...json,
    'status': 'confirmed',
    'confirmation_state': confirmationState,
    'starts_at': when.toIso8601String(),
    'ends_at': when.add(const Duration(minutes: 30)).toIso8601String(),
    'booking_reference': 'T-0004',
    if (previousStartsAt != null)
      'previous_starts_at': previousStartsAt.toIso8601String(),
  };
}

Future<void> _shot(
  WidgetTester tester,
  String file, {
  required String confirmationState,
  DateTime? previousStartsAt,
}) async {
  tester.view.physicalSize = const Size(390, 220);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);

  final harness = Harness(backend: FakeBackend());
  await harness.signIn();
  await harness.locale.setLocale(const Locale('ar'));

  await tester.pumpWidget(
    harness.screen(
      Scaffold(
        backgroundColor: const Color(0xFFF4F5F7),
        body: Padding(
          padding: const EdgeInsets.all(16),
          child: AppointmentCard(
            view: AppointmentView(
              appointment: Appointment.fromJson(
                _appointment(
                  confirmationState: confirmationState,
                  previousStartsAt: previousStartsAt,
                ),
              ),
              doctorName: 'د. منى فؤاد',
              doctorSpecialty: 'تقويم أسنان',
            ),
            onTap: () {},
          ),
        ),
      ),
    ),
  );
  await _settle(tester);
  await expectLater(find.byType(MaterialApp), matchesGoldenFile(file));
}

void main() {
  setUpAll(() async {
    await _loadFonts();
    await initializeDateFormatting();
  });

  // A fixed moment, so the countdown on a live card is the same in every render.
  setUp(() {
    appNow = () => DateTime(2027, 3, 1, 9);
  });

  tearDown(() {
    appNow = DateTime.now;
    AppConfig.overrideCenter();
  });

  testWidgets('golden: a booking nobody has called about yet', (tester) async {
    await _shot(
      tester,
      'goldens/96_card_booked_ar.png',
      confirmationState: 'booked',
    );
  });

  testWidgets('golden: a booking the centre confirmed', (tester) async {
    await _shot(
      tester,
      'goldens/97_card_confirmed_ar.png',
      confirmationState: 'confirmed',
    );
  });

  // The narrowest phone the app is asked to hold: the reference has to sit in the
  // card's own flow there, beside the countdown and the button, without clipping.
  testWidgets('golden: the home card at the narrowest width', (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));

    final Map<String, dynamic> json = FakeBackend().appointment();
    json['booking_reference'] = 'K-10000';
    json['starts_at'] = DateTime.utc(2027, 3, 4, 15, 30).toIso8601String();
    json['ends_at'] = DateTime.utc(2027, 3, 4, 16).toIso8601String();

    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          backgroundColor: const Color(0xFFF4F5F7),
          body: SingleChildScrollView(
            padding: const EdgeInsets.all(12),
            child: NextAppointmentCard(
              view: AppointmentView(
                appointment: Appointment.fromJson(json),
                providerName: 'مركز إتقان لطب الأسنان',
                doctorName: 'د. رانيا محمود عبد الرحمن',
                doctorId: 'doc-rania',
                serviceName: 'متابعة',
                doctorSpecialty: 'تقويم أسنان',
              ),
              onOpen: () {},
            ),
          ),
        ),
      ),
    );
    await _settle(tester);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/99_home_card_narrow_ar.png'),
    );
  });

  testWidgets('golden: a visit that was moved earlier', (tester) async {
    await _shot(
      tester,
      'goldens/98_card_moved_ar.png',
      confirmationState: 'confirmed',
      previousStartsAt: DateTime.utc(2027, 3, 4, 18),
    );
  });
}
