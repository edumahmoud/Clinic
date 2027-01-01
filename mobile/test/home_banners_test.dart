import 'package:clinicflow/features/booking/ui/slot_picker_page.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/banners_fixture.dart';

/// The centre's banners sit on the patient's home, above the doctors, and only
/// when the centre has some and its manager left the section on.
void main() {
  setUpAll(loadBannerFonts);

  testWidgets('the banners sit above the doctors', (tester) async {
    await pumpHomeWithBanners(tester, withBanners: true);

    expect(find.byKey(const Key('home-banners')), findsOneWidget);
    // More than one picture means the dots under it.
    expect(find.byKey(const Key('home-banner-dots')), findsOneWidget);
    // Above the doctors: the block ends before the doctors title starts.
    final double bannersBottom = tester
        .getRect(find.byKey(const Key('home-banners')))
        .bottom;
    final double doctorsTop = tester.getRect(find.text('الأطباء')).top;
    expect(bannersBottom, lessThan(doctorsTop));
  });

  testWidgets('no banners, and the home is the page it was', (tester) async {
    await pumpHomeWithBanners(tester);

    expect(find.byKey(const Key('home-banners')), findsNothing);
    expect(find.text('الأطباء'), findsOneWidget);
  });

  testWidgets('the manager switched the section off', (tester) async {
    await pumpHomeWithBanners(tester, withBanners: true, enabled: false);

    expect(find.byKey(const Key('home-banners')), findsNothing);
    expect(find.text('الأطباء'), findsOneWidget);
  });

  testWidgets('a banners route that fails hides the section', (tester) async {
    await pumpHomeWithBanners(tester, fail: true);

    expect(find.byKey(const Key('home-banners')), findsNothing);
    expect(find.text('الأطباء'), findsOneWidget);
  });

  testWidgets('a doctor banner opens the doctor', (tester) async {
    await pumpHomeWithBanners(tester, withBanners: true, only: 'ban-doctor');

    await tester.tapAt(bannerRowCentre(tester));
    await tester.pumpAndSettle();

    expect(find.byType(DoctorPage), findsOneWidget);
  });

  testWidgets('an offering banner opens the booking screen', (tester) async {
    await pumpHomeWithBanners(tester, withBanners: true, only: 'ban-offering');

    await tester.tapAt(bannerRowCentre(tester));
    await tester.pumpAndSettle();

    expect(find.byType(SlotPickerPage), findsOneWidget);
  });

  testWidgets('a banner with no target does nothing', (tester) async {
    await pumpHomeWithBanners(tester, withBanners: true, only: 'ban-none');

    await tester.tapAt(bannerRowCentre(tester));
    await tester.pumpAndSettle();

    expect(find.byType(DoctorPage), findsNothing);
    expect(find.byType(SlotPickerPage), findsNothing);
  });
}
