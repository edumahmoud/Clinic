import 'package:clinicflow/core/widgets/code_boxes.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

Widget _host(Widget child) => MaterialApp(
  home: Directionality(
    textDirection: TextDirection.rtl,
    child: Scaffold(body: Center(child: child)),
  ),
);

void main() {
  testWidgets('the boxes read left to right inside an Arabic screen', (
    tester,
  ) async {
    final controller = TextEditingController();
    addTearDown(controller.dispose);
    await tester.pumpWidget(_host(CodeBoxes(controller: controller)));

    final field = tester.widget<TextField>(find.byType(TextField));
    expect(field.textDirection, TextDirection.ltr);
    expect(field.textAlign, TextAlign.center);

    // One Directionality inside the widget pins the run to LTR, whatever the
    // screen above it says.
    final directions = tester
        .widgetList<Directionality>(
          find.descendant(
            of: find.byType(CodeBoxes),
            matching: find.byType(Directionality),
          ),
        )
        .map((Directionality d) => d.textDirection)
        .toList();
    expect(directions, contains(TextDirection.ltr));
  });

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
