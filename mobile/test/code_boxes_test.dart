import 'package:clinicflow/core/widgets/code_boxes.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

Widget _host(Widget child, {TextDirection direction = TextDirection.rtl}) =>
    MaterialApp(
      home: Directionality(
        textDirection: direction,
        child: Scaffold(body: Center(child: child)),
      ),
    );

void main() {
  // The first box is on the left in both languages: a code is Latin digits, so
  // the field stays left to right even on an Arabic screen.
  for (final TextDirection direction in TextDirection.values) {
    testWidgets('the boxes fill from the left on a ${direction.name} screen', (
      tester,
    ) async {
      final controller = TextEditingController();
      addTearDown(controller.dispose);
      await tester.pumpWidget(
        _host(CodeBoxes(controller: controller), direction: direction),
      );

      final field = tester.widget<TextField>(find.byType(TextField));
      expect(field.textDirection, TextDirection.ltr);
      expect(field.textAlign, TextAlign.center);

      final boxes = tester
          .widgetList<Directionality>(
            find.descendant(
              of: find.byType(CodeBoxes),
              matching: find.byType(Directionality),
            ),
          )
          .map((Directionality d) => d.textDirection)
          .toList();
      expect(boxes, <TextDirection>[TextDirection.ltr]);
    });
  }

  testWidgets('six boxes take six digits and no more', (tester) async {
    final controller = TextEditingController();
    addTearDown(controller.dispose);
    String? completed;
    await tester.pumpWidget(
      _host(
        CodeBoxes(
          controller: controller,
          onCompleted: (String code) => completed = code,
        ),
      ),
    );

    await tester.enterText(find.byType(TextField), '123456');
    await tester.pump();
    expect(controller.text, '123456');
    expect(completed, '123456');

    await tester.enterText(find.byType(TextField), '1234567');
    await tester.pump();
    expect(controller.text.length, lessThanOrEqualTo(6));
  });

  testWidgets('a four digit code is refused by a six box field', (
    tester,
  ) async {
    final controller = TextEditingController();
    addTearDown(controller.dispose);
    String? completed;
    await tester.pumpWidget(
      _host(
        CodeBoxes(
          controller: controller,
          onCompleted: (String code) => completed = code,
        ),
      ),
    );

    await tester.enterText(find.byType(TextField), '1234');
    await tester.pump();
    expect(completed, isNull);
  });

  testWidgets('tapping the boxes asks the keyboard back', (tester) async {
    final controller = TextEditingController();
    addTearDown(controller.dispose);
    await tester.pumpWidget(_host(CodeBoxes(controller: controller)));
    await tester.pump();

    final List<MethodCall> calls = <MethodCall>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.textInput,
      (MethodCall call) async {
        calls.add(call);
        return null;
      },
    );
    addTearDown(
      () => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.textInput,
        null,
      ),
    );

    // The field keeps focus while the system hides the keyboard; a second tap
    // must still ask for it, or the patient is stuck looking at six dead boxes.
    await tester.tap(find.byType(CodeBoxes));
    await tester.pump();

    expect(
      calls.any((MethodCall call) => call.method == 'TextInput.show'),
      isTrue,
      reason: 'the keyboard is asked for again on tap',
    );
  });
}
