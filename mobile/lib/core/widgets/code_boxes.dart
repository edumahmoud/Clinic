import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../format.dart';
import '../theme/app_theme.dart';

/// A row of boxes, one per digit, sitting on top of one invisible field.
///
/// The real field keeps the focus, the text and the keyboard; the boxes only
/// draw what it holds. Pasting, backspace and the system keyboard all behave the
/// way they normally do, and the screen still reads as a code field.
class CodeBoxes extends StatefulWidget {
  const CodeBoxes({
    required this.controller,
    this.length = 6,
    this.autofocus = true,
    this.onCompleted,
    super.key,
  });

  final TextEditingController controller;
  final int length;
  final bool autofocus;
  final ValueChanged<String>? onCompleted;

  @override
  State<CodeBoxes> createState() => _CodeBoxesState();
}

class _CodeBoxesState extends State<CodeBoxes> {
  final FocusNode _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_refresh);
    _focus.addListener(_refresh);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_refresh);
    _focus.removeListener(_refresh);
    _focus.dispose();
    super.dispose();
  }

  /// Tapping the boxes has to bring the keyboard back every time. When the
  /// field still holds focus but the system hid the keyboard, asking for focus
  /// again changes nothing — the keyboard has to be asked for directly.
  void _reopenKeyboard() {
    if (_focus.hasFocus) {
      SystemChannels.textInput.invokeMethod<void>('TextInput.show');
    } else {
      _focus.requestFocus();
    }
  }

  void _refresh() {
    if (!mounted) {
      return;
    }
    setState(() {});
    final text = widget.controller.text;
    if (text.length == widget.length) {
      widget.onCompleted?.call(text);
    }
  }

  @override
  Widget build(BuildContext context) {
    final text = widget.controller.text;
    final cursor = text.length.clamp(0, widget.length - 1);

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: _reopenKeyboard,
      child: Stack(
        alignment: Alignment.center,
        children: <Widget>[
            SizedBox(
              height: 58,
              child: Opacity(
                opacity: 0,
                child: TextField(
                  controller: widget.controller,
                  focusNode: _focus,
                  autofocus: widget.autofocus,
                  textDirection: TextDirection.ltr,
                  textAlign: TextAlign.center,
                  keyboardType: TextInputType.number,
                  maxLength: widget.length,
                  inputFormatters: <TextInputFormatter>[
                    // An Arabic keyboard sends ٤٥٦; the API wants 456.
                    TextInputFormatter.withFunction(
                      (TextEditingValue oldValue, TextEditingValue newValue) =>
                          newValue.copyWith(
                        text: latinDigits(newValue.text),
                      ),
                    ),
                    FilteringTextInputFormatter.digitsOnly,
                  ],
                  decoration: const InputDecoration(counterText: ''),
                ),
              ),
            ),
            // The boxes fill from the side the language reads: the first digit
            // sits on the right in Arabic and on the left in English.
            Directionality(
              textDirection: Directionality.of(context),
              child: Row(
              children: List<Widget>.generate(widget.length, (int index) {
                final filled = index < text.length;
                final active = _focus.hasFocus && index == cursor;
                return Expanded(
                  child: Container(
                    height: 58,
                    margin: EdgeInsetsDirectional.only(
                      start: index == 0 ? 0 : AppSpacing.xs,
                    ),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: AppColors.background,
                      borderRadius: BorderRadius.circular(AppRadius.field),
                      border: Border.all(
                        color: active ? AppColors.primary : AppColors.border,
                        width: active ? 1.5 : 1,
                      ),
                    ),
                    child: Text(
                      filled ? text[index] : '',
                      style: const TextStyle(
                        fontSize: 22,
                        fontWeight: FontWeight.w600,
                        color: AppColors.text,
                      ),
                    ),
                  ),
                );
              }),
              ),
            ),
          ],
        ),
    );
  }
}
