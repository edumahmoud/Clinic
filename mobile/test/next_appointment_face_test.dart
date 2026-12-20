import 'package:clinicflow/core/widgets/doctor_avatar.dart';
import 'package:clinicflow/features/home/ui/home_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// The face on «موعدك الحي» is tied to the scroll: it comes down and shrinks
/// as the card goes under the pinned header. Two rules hold at every scroll
/// position, and this holds them: no part of the picture is ever behind the
/// header, and no part of it ever lands on the card's own button.
void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  for (final String locale in <String>['ar', 'en']) {
    for (final double width in <double>[360, 390]) {
      testWidgets('the face stays whole above the button, $locale $width', (
        tester,
      ) async {
        tester.view.physicalSize = Size(width, 844);
        tester.view.devicePixelRatio = 1.0;
        addTearDown(tester.view.reset);

        final backend = FakeBackend();
        backend.providers.add(<String, dynamic>{
          'id': FakeBackend.departmentProviderId,
          'display_name': 'مركز إتقان لطب الأسنان',
          'provider_type': 'clinic',
          'country_code': 'EG',
          'default_currency': 'EGP',
        });
        final harness = Harness(backend: backend);
        await harness.locale.setLocale(Locale(locale));
        await harness.signIn();
        await tester.pumpWidget(await harness.readyApp());
        await settle(tester);

        final Finder card = find.byType(NextAppointmentCard);
        expect(card, findsOneWidget);
        final Finder face = find.descendant(
          of: card,
          matching: find.byType(DoctorAvatar),
        );
        // The white ring the picture sits in: its box is what has to clear the
        // header and the button, not the picture inside it.
        final Finder ring = find
            .ancestor(of: face, matching: find.byType(Container))
            .first;
        final Finder button = find.descendant(
          of: card,
          matching: find.byType(TextButton),
        );
        expect(face, findsOneWidget);
        expect(button, findsOneWidget);

        final Finder vertical = find.byWidgetPredicate(
          (Widget widget) =>
              widget is Scrollable && widget.axisDirection == AxisDirection.down,
        );
        final ScrollPosition position =
            tester.state<ScrollableState>(vertical.first).position;
        final double headerBottom =
            tester.view.padding.top / tester.view.devicePixelRatio +
                kToolbarHeight;

        double previous = double.infinity;
        for (final double offset in <double>[0, 20, 40, 60, 80, 100, 120, 160]) {
          position.jumpTo(offset);
          await settle(tester, steps: 4);
          final Rect ringRect = tester.getRect(ring);
          final Rect buttonRect = tester.getRect(button);
          expect(
            ringRect.top,
            greaterThanOrEqualTo(headerBottom - 0.5),
            reason: 'the face is under the header at $offset',
          );
          expect(
            ringRect.bottom,
            lessThanOrEqualTo(buttonRect.top - 0.5),
            reason: 'the face lands on the button at $offset',
          );
          final Rect avatarRect = tester.getRect(face);
          // It only ever gets smaller as the page goes up.
          expect(
            avatarRect.height,
            lessThanOrEqualTo(previous + 0.01),
            reason: 'the face grew while scrolling up, at $offset',
          );
          previous = avatarRect.height;
        }
        // A quick flick moves the page a long way between two frames: the very
        // frame that shows the jump has to show the face in its new place, not
        // where it was a frame earlier, or the picture is drawn over the header.
        for (final double offset in <double>[0, 40, 90, 140, 200]) {
          position.jumpTo(offset);
          await tester.pump();
          if (ring.evaluate().isEmpty) {
            continue; // the card has scrolled off the page entirely
          }
          final Rect ringRect = tester.getRect(ring);
          final Rect buttonRect = tester.getRect(button);
          expect(
            ringRect.top,
            greaterThanOrEqualTo(headerBottom - 0.5),
            reason: 'a fast scroll drew the face over the header at $offset',
          );
          expect(
            ringRect.bottom,
            lessThanOrEqualTo(buttonRect.top - 0.5),
            reason: 'a fast scroll put the face on the button at $offset',
          );
        }
        // To the very bottom and straight back up.
        position.jumpTo(position.maxScrollExtent);
        await tester.pump();
        position.jumpTo(0);
        await tester.pump();
        await settle(tester, steps: 4);
        expect(
          _avatarHeight(tester, face),
          closeTo(kNextAppointmentFace, 0.01),
        );
        expect(tester.getRect(ring).top, greaterThan(headerBottom));
      });
    }
  }
}

double _avatarHeight(WidgetTester tester, Finder face) {
  final RenderBox box = tester.renderObject<RenderBox>(face);
  return box.size.height;
}
