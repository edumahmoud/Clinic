import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../theme/app_theme.dart';

/// The one text field shape: label above, filled white box, hairline border.
class AppField extends StatelessWidget {
  const AppField({
    required this.label,
    this.controller,
    this.hint,
    this.keyboardType,
    this.obscure = false,
    this.errorText,
    this.prefixText,
    this.suffix,
    this.textInputAction,
    this.onSubmitted,
    this.validator,
    this.autofillHints,
    this.inputFormatters,
    this.enabled = true,
    this.textDirection,
    this.scrollPadding = const EdgeInsets.only(bottom: 24),
    super.key,
  });

  final String label;
  final TextEditingController? controller;
  final String? hint;
  final TextInputType? keyboardType;
  final bool obscure;
  final String? errorText;
  final String? prefixText;
  final Widget? suffix;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final String? Function(String?)? validator;
  final Iterable<String>? autofillHints;
  final List<TextInputFormatter>? inputFormatters;
  final bool enabled;

  /// Phone numbers and codes are left-to-right runs; an Arabic layout would
  /// otherwise put the plus sign at the wrong end.
  final TextDirection? textDirection;

  /// How much room the keyboard leaves under a focused field. The default is
  /// tight; the last field on a form wants more so it is never half hidden.
  final EdgeInsets scrollPadding;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Text(
          label,
          style: const TextStyle(
            fontSize: 13,
            fontWeight: FontWeight.w500,
            color: AppColors.muted,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        TextFormField(
          controller: controller,
          keyboardType: keyboardType,
          obscureText: obscure,
          enabled: enabled,
          textDirection: textDirection,
          textInputAction: textInputAction,
          onFieldSubmitted: onSubmitted,
          validator: validator,
          scrollPadding: scrollPadding,
          autofillHints: autofillHints,
          inputFormatters: inputFormatters,
          style: const TextStyle(fontSize: 15, color: AppColors.text),
          decoration: InputDecoration(
            // The hint follows the field, not the page: a number typed right to
            // left reads backwards.
            hint: hint == null
                ? null
                : Text(
                    hint!,
                    textDirection: TextDirection.ltr,
                    style: const TextStyle(
                      fontSize: 15,
                      color: AppColors.subtle,
                    ),
                  ),
            errorText: errorText,
            prefixText: prefixText,
            suffixIcon: suffix,
            prefixStyle: const TextStyle(
              fontSize: 15,
              color: AppColors.muted,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
      ],
    );
  }
}
