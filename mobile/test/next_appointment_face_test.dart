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

/// The face on «موعدك الحي» is tied to the scroll: it shrinks as the card comes
/// up to the pinned header, down to the size the card carries it at, and from
/// there it travels under the header with the rest of the page.
void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  for (final String locale in <String>['ar', 'en']) {
    for (final double width in <double>[360, 390]) {
      testWidgets('the face shrinks into the card, $locale $width', (
        tester,
      ) async {
        // A short phone: the page has room to scroll, which is what the face
        // has to follow.
        tester.view.physicalSize = Size(width, 560);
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
        // The white ring the picture sits in: its box is what has to stay off
        // the card's button.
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

        // At the top of the page: the size the design draws, over the card's
        // own edge.
        expect(_avatarHeight(tester, face), closeTo(kNextAppointmentFace, 0.01));
        expect(
          tester.getRect(ring).top,
          lessThan(tester.getRect(card).top + kNextAppointmentFaceOverhang),
        );

        final double smallest = kNextAppointmentFace * 0.6;
        expect(position.maxScrollExtent, greaterThan(200));
        double previous = double.infinity;
        for (final double offset in <double>[0, 30, 60, 90, 120, 160, 220]) {
          position.jumpTo(offset);
          await settle(tester, steps: 4);
          final double height = _avatarHeight(tester, face);
          final Rect ringRect = tester.getRect(ring);
          final Rect cardRect = tester.getRect(card);
          // Only ever smaller, and never below the size the card carries.
          expect(
            height,
            lessThanOrEqualTo(previous + 0.01),
            reason: 'the face grew while scrolling up, at $offset',
          );
          expect(
            height,
            greaterThanOrEqualTo(smallest - 0.01),
            reason: 'the face shrank past the card\'s own size at $offset',
          );
          previous = height;
          // The picture never lands on the card's button.
          expect(
            ringRect.bottom,
            lessThanOrEqualTo(tester.getRect(button).top - 0.5),
            reason: 'the face lands on the button at $offset',
          );
          // Once it is at its smallest it sits inside the card, not over its
          // edge.
          if (height <= smallest + 0.01) {
            expect(
              ringRect.top,
              greaterThanOrEqualTo(
                cardRect.top + kNextAppointmentFaceOverhang - 0.5,
              ),
              reason: 'the shrunk face is still over the card edge at $offset',
            );
          }
        }
        expect(_avatarHeight(tester, face), closeTo(smallest, 0.01));

        // A quick flick moves the page a long way between two frames: the frame
        // that shows the jump has to show the face at its new size, not where
        // it was a frame earlier.
        for (final double offset in <double>[0, 40, 90, 140, 200]) {
          position.jumpTo(offset);
          await settle(tester, steps: 4);
          if (ring.evaluate().isEmpty) {
            continue; // the card has scrolled off the page entirely
          }
          final double settled = _avatarHeight(tester, face);
          final double settledTop = tester.getRect(ring).top;
          position.jumpTo(0);
          await tester.pump();
          position.jumpTo(offset);
          await tester.pump();
          expect(
            _avatarHeight(tester, face),
            closeTo(settled, 0.01),
            reason: 'a fast scroll left the face a frame behind at $offset',
          );
          expect(
            tester.getRect(ring).top,
            closeTo(settledTop, 0.01),
            reason: 'a fast scroll left the face in the wrong place at $offset',
          );
        }

        // To the very bottom and straight back up.
        position.jumpTo(position.maxScrollExtent);
        await tester.pump();
        position.jumpTo(0);
        await tester.pump();
        await settle(tester, steps: 4);
        expect(_avatarHeight(tester, face), closeTo(kNextAppointmentFace, 0.01));
      });
    }
  }
}

double _avatarHeight(WidgetTester tester, Finder face) {
  final RenderBox box = tester.renderObject<RenderBox>(face);
  return box.size.height;
}
