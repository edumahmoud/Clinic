import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/branding.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/layout/insets.dart';
import '../../../core/theme/app_theme.dart';
import 'brand_mark.dart';

/// The shape every screen somebody sees before signing in shares: a coral block
/// across the top that ends in a soft wave, the centre's own mark alone in the
/// empty part of it, and a white page below carrying one form.
///
/// Nothing else lives on the coral. It is the first thing a patient sees, so it
/// says one thing — whose app this is — and hands the rest to the white.
class AuthScaffold extends StatelessWidget {
  const AuthScaffold({
    required this.title,
    required this.children,
    this.subtitle,
    this.footer,
    this.footerSpace = 0,
    this.topAction,
    this.showBack = true,
    this.headerRatio = 0.44,
    this.markScale = 0.65,
    super.key,
  });

  final String title;
  final String? subtitle;
  final List<Widget> children;

  /// The line that belongs to the page rather than to the form: the terms, the
  /// way to the other screen. It sits on the bottom edge, so the white page
  /// ends with something instead of trailing off.
  final Widget? footer;

  /// How tall that footer is, so the form above it can be centred in the rest
  /// of the page. A little too much only lifts the form; too little pushes the
  /// footer below the fold.
  final double footerSpace;

  /// Sits in the coral's top corner: the language switch on the way in.
  final Widget? topAction;
  final bool showBack;
  final double headerRatio;

  /// The mark's share of the coral band. The default is the size he picked when
  /// he saw it; a test renders the older share beside it so the difference is a
  /// number and not a memory.
  final double markScale;

  @override
  Widget build(BuildContext context) {
    final Size screen = MediaQuery.sizeOf(context);
    final AppInsets insets = context.insets;
    final bool typing = insets.isTyping;
    // The page gets what the phone leaves it: the status bar and the cut-out at
    // the top, the navigation bar or the gesture handle at the bottom, and the
    // keyboard while it is open belong to the device, not to the form. They are
    // read here and nowhere else, so a phone with three buttons and a phone with
    // a gesture handle each lay the same form out in their own room.
    final double usable = insets.usableHeight(screen);
    // The coral takes its share of that room. While the keyboard is up the page
    // below it is short, so the block gives height back to the form: it keeps
    // its shape and the mark stays whole, but the fields are not left with a
    // strip to work in.
    //
    // While typing, the band is pinned (below), so it has to give the form
    // enough of the short screen to reach the primary button without hunting.
    final double band = typing
        ? math.min(usable * headerRatio, usable * 0.32).clamp(96.0, 210.0)
        : (usable * headerRatio).clamp(200.0, 400.0);
    // The coral is drawn from the very top of the screen - the status bar sits
    // on it - so its height carries the cut-out's room as well, and its mark is
    // centred in what is left below it rather than under the camera.
    final double headerHeight = band + insets.top;
    // The coral is pinned above the page rather than riding inside it: a header
    // that scrolls leaves a slice of red with no mark in it, which reads as a
    // broken screen instead of a compact one. What the coral leaves of the
    // usable room is the white page, and that page ends above the bottom bar.
    final double whiteHeight = (usable - band).clamp(0.0, double.infinity);
    // The mark is sized from the coral it sits in, not from the screen: the
    // block's height less the same air above and below, so a shorter coral
    // gets a smaller mark and the artwork is never cut by the edge or the wave.
    // The size he chose when he saw it: two thirds of the coral, which is the
    // mark's own proportion on the centre's artwork rather than a stamp in the
    // middle of a wide band. It is a parameter because a test renders it twice;
    // 0.65 is the number he picked, and the header keeps the room around it, so
    // a short band scales the mark down instead of letting it touch the wave.
    final double markSize = band * markScale;

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        children: <Widget>[
          Column(
            children: <Widget>[
              CoralWaveHeader(height: headerHeight, markSize: markSize),
              // The white page takes what the coral leaves and scrolls on its
              // own, so the coral above it is never cut in half.
              Expanded(
                child: LayoutBuilder(
                  builder: (BuildContext context, BoxConstraints constraints) {
                    const double side = AppSpacing.xl;
                    const double top = AppSpacing.lg;
                    // The page's own air at the end, plus the room the phone
                    // keeps under it: the last line of the form is on the page
                    // instead of under the navigation bar or the gesture handle,
                    // whatever height the phone gives that bar.
                    final double bottom = AppSpacing.xxl + insets.bottom;
                    // The form never runs wider than a comfortable line.
                    final double gutter =
                        side + math.max(0.0, (constraints.maxWidth - 420) / 2);
                    final double innerMin = (whiteHeight - top - bottom).clamp(
                      0.0,
                      double.infinity,
                    );
                    final double bodyMin =
                        (innerMin - (footer == null ? 0.0 : footerSpace)).clamp(
                          0.0,
                          double.infinity,
                        );

                    return SingleChildScrollView(
                      keyboardDismissBehavior:
                          ScrollViewKeyboardDismissBehavior.onDrag,
                      child: ConstrainedBox(
                        constraints: BoxConstraints(minHeight: whiteHeight),
                        child: Padding(
                          padding: EdgeInsets.fromLTRB(
                            gutter,
                            top,
                            gutter,
                            bottom,
                          ),
                          child: ConstrainedBox(
                            constraints: BoxConstraints(minHeight: innerMin),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              mainAxisAlignment: footer == null
                                  ? MainAxisAlignment.center
                                  : MainAxisAlignment.spaceBetween,
                              children: <Widget>[
                                // The form keeps its own height and sits in the
                                // middle of the space above the footer. Its own
                                // column has no ceiling, so a long form grows
                                // the page instead of overflowing.
                                ConstrainedBox(
                                  constraints: BoxConstraints(
                                    minHeight: bodyMin,
                                  ),
                                  // One group that fills the page: the heading,
                                  // the form, the button and the quiet lines
                                  // under it share the height with equal gaps,
                                  // so the space is never one dead band.
                                  child: Column(
                                    key: const ValueKey<String>('auth.body'),
                                    mainAxisSize: MainAxisSize.max,
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceEvenly,
                                    crossAxisAlignment:
                                        CrossAxisAlignment.stretch,
                                    children: <Widget>[
                                      AuthTitle(
                                        title: title,
                                        subtitle: subtitle,
                                      ),
                                      ...children,
                                    ],
                                  ),
                                ),
                                if (footer != null) ...<Widget>[
                                  const SizedBox(height: AppSpacing.lg),
                                  footer!,
                                ],
                              ],
                            ),
                          ),
                        ),
                      ),
                    );
                  },
                ),
              ),
            ],
          ),
          if (showBack && Navigator.of(context).canPop())
            PositionedDirectional(
              top: 0,
              start: 0,
              child: SafeArea(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.sm),
                  child: _CoralIconButton(
                    icon: Icons.arrow_back_rounded,
                    onTap: () => Navigator.of(context).maybePop(),
                  ),
                ),
              ),
            ),
          if (topAction != null)
            PositionedDirectional(
              top: 0,
              end: 0,
              child: SafeArea(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.sm),
                  child: topAction!,
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A small round control that sits on the coral without shouting.
class _CoralIconButton extends StatelessWidget {
  const _CoralIconButton({required this.icon, required this.onTap});

  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white24,
      shape: const CircleBorder(),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Icon(icon, size: 20, color: Colors.white),
        ),
      ),
    );
  }
}

/// The coral block and its wave.
class CoralWaveHeader extends StatelessWidget {
  const CoralWaveHeader({required this.height, this.markSize, super.key});

  final double height;

  /// The mark's own size, passed in so it reads the same on every screen even
  /// when the coral behind it is shorter.
  final double? markSize;

  /// Below this the lockup's two words would be unreadable, and half a brand
  /// is worse than none: the band stays clean instead.
  static const double minMarkHeight = 108;

  @override
  Widget build(BuildContext context) {
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
    // The status bar and the camera cut-out are on the coral, not on the page,
    // so the mark is centred in the part of the block below them: on a phone
    // with a notch the centre's mark is never the thing the camera sits on.
    final double topInset = MediaQuery.paddingOf(context).top;
    final double band = math.max(0.0, height - topInset);
    // No plate around it: the mark is the anchor of the coral, not a tile
    // sitting on it. Its height leaves equal air above and below inside the
    // block, and it also has to fit the width, so a short band scales the whole
    // lockup down rather than cropping it.
    final double pad = band * 0.12;
    final double byHeight = band - pad * 2;
    // The width the band can give the mark. The size asked for comes from the band
    // itself (or from the caller), and the room is the hard ceiling: the mark never
    // overflows the coral, whatever the phone's height.
    final double byWidth =
        (MediaQuery.sizeOf(context).width - AppSpacing.xxxl * 2) * 683 / 758;
    final double room = math.min(byHeight, byWidth);
    final double fitted = math.min(markSize ?? room, room);
    final bool showMark = band >= minMarkHeight && fitted >= 30;

    return SizedBox(
      height: height,
      width: double.infinity,
      child: CustomPaint(
        painter: _WavePainter(
          mirror: rtl,
          colour: AppColors.inkSafe(AppColors.primary),
        ),
        // The centre's logo, or its name when it uploaded none: the band is the
        // centre's, and a band with a stand-in mark in it belongs to nobody.
        child: Padding(
          padding: EdgeInsets.only(top: topInset),
          child: showMark
              ? Align(
                  alignment: Alignment.center,
                  // The centre's logo, or its name when it uploaded none: the band
                  // is the centre's, and a band with a stand-in mark in it belongs
                  // to nobody. On this coral the logo is the cut-out the platform
                  // made, so a logo with its own white background is not a white
                  // square here.
                  child: Branding.current.logoUrl == null
                      ? (Branding.current.name.trim().isEmpty
                          ? const SizedBox.expand()
                          : Padding(
                              padding: EdgeInsets.symmetric(
                                horizontal: AppSpacing.lg,
                              ),
                              child: Text(
                                Branding.current.name,
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                  color: Colors.white,
                                  fontSize: fitted.clamp(20.0, 34.0),
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ))
                      : SizedBox(
                          height: fitted,
                          child: BrandMark(
                            size: fitted,
                            bare: true,
                            onColour: true,
                          ),
                        ),
                )
              : const SizedBox.expand(),
        ),
      ),
    );
  }
}

/// The coral area, filled from the top down to a curve that flows into the page.
class _WavePainter extends CustomPainter {
  const _WavePainter({required this.mirror, required this.colour});

  final bool mirror;

  /// The centre's own colour, flat. Every word on this block is white, so a pale
  /// brand is drawn in its own deep enough step instead of washing the words out.
  final Color colour;

  @override
  void paint(Canvas canvas, Size size) {
    final double w = size.width;
    final double h = size.height;
    double x(double value) => mirror ? w - value : value;

    final Path path = Path()
      ..moveTo(x(0), 0)
      ..lineTo(x(w), 0)
      ..lineTo(x(w), h - 26)
      ..cubicTo(x(w * 0.78), h - 54, x(w * 0.62), h + 10, x(w * 0.44), h - 18)
      ..cubicTo(x(w * 0.26), h - 46, x(w * 0.12), h - 30, x(0), h - 40)
      ..close();

    canvas.drawPath(
      path,
      Paint()
        ..color = colour
        ..isAntiAlias = true,
    );
  }

  @override
  bool shouldRepaint(_WavePainter oldDelegate) =>
      oldDelegate.mirror != mirror || oldDelegate.colour != colour;
}

/// The heading, and the hairline that separates it from the fields.
class AuthTitle extends StatelessWidget {
  const AuthTitle({required this.title, this.subtitle, super.key});

  final String title;
  final String? subtitle;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Text(
          title,
          style: const TextStyle(
            fontSize: 26,
            fontWeight: FontWeight.w700,
            color: AppColors.text,
            height: 1.2,
          ),
        ),
        // No rule under the title: the subtitle line is the separation.
        if (subtitle != null) ...<Widget>[
          const SizedBox(height: AppSpacing.sm),
          Text(
            subtitle!,
            style: const TextStyle(
              fontSize: 13,
              color: AppColors.muted,
              height: 1.6,
            ),
          ),
        ],
      ],
    );
  }
}

/// One field: a small label, then a line. The icon names what goes in it before
/// the patient reads anything.
class AuthField extends StatelessWidget {
  const AuthField({
    required this.label,
    required this.icon,
    this.controller,
    this.hint,
    this.keyboardType,
    this.obscure = false,
    this.errorText,
    this.suffix,
    this.textInputAction,
    this.onSubmitted,
    this.validator,
    this.autofillHints,
    this.inputFormatters,
    this.textDirection,
    this.enabled = true,
    this.scrollPadding = const EdgeInsets.only(bottom: 24),
    super.key,
  });

  final String label;
  final IconData icon;
  final TextEditingController? controller;
  final String? hint;
  final TextInputType? keyboardType;
  final bool obscure;
  final String? errorText;
  final Widget? suffix;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final String? Function(String?)? validator;
  final Iterable<String>? autofillHints;
  final List<TextInputFormatter>? inputFormatters;
  final TextDirection? textDirection;
  final bool enabled;
  final EdgeInsets scrollPadding;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Text(
          label,
          style: const TextStyle(
            fontSize: 12.5,
            fontWeight: FontWeight.w600,
            color: AppColors.muted,
          ),
        ),
        const SizedBox(height: 2),
        // The field itself follows the page: in Arabic the icon, the hint and
        // the line all mirror to the right, the way the rest of the screen does.
        Builder(
          builder: (BuildContext context) => TextFormField(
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
              isDense: true,
              contentPadding: const EdgeInsets.symmetric(vertical: 10),
              prefixIcon: Icon(icon, size: 18, color: AppColors.subtle),
              prefixIconConstraints: const BoxConstraints(
                minWidth: 30,
                minHeight: 20,
              ),
              // The hint follows the field's own direction: Latin for a number,
              // Arabic for a password rule.
              hint: hint == null
                  ? null
                  : Text(
                      hint!,
                      style: const TextStyle(
                        fontSize: 15,
                        color: AppColors.subtle,
                      ),
                    ),
              hintStyle: const TextStyle(fontSize: 15, color: AppColors.subtle),
              errorText: errorText,
              suffixIcon: suffix,
              border: const UnderlineInputBorder(
                borderSide: BorderSide(color: AppColors.border),
              ),
              enabledBorder: const UnderlineInputBorder(
                borderSide: BorderSide(color: AppColors.border),
              ),
              focusedBorder: UnderlineInputBorder(
                borderSide: BorderSide(color: AppColors.primary, width: 1.6),
              ),
              errorBorder: const UnderlineInputBorder(
                borderSide: BorderSide(color: AppColors.danger),
              ),
              focusedErrorBorder: const UnderlineInputBorder(
                borderSide: BorderSide(color: AppColors.danger, width: 1.6),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// The one action on the page: a coral pill, white words on it.
class AuthPillButton extends StatelessWidget {
  const AuthPillButton({
    required this.label,
    this.onPressed,
    this.busy = false,
    super.key,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    // The air above the page's one action. A field that shows its error line
    // grows by that line, and on a tight page the even spacing between the form
    // and this button collapses to nothing: the red line then sat on the
    // button's own edge. This gap belongs to the button, so it never goes.
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xl),
      child: SizedBox(
        height: 52,
        child: FilledButton(
          onPressed: busy ? null : onPressed,
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.primary,
            foregroundColor: Colors.white,
            disabledBackgroundColor: AppColors.primary.withValues(alpha: 0.45),
            shape: const StadiumBorder(),
            // The theme's own label style, so the button keeps the app's font.
            textStyle: Theme.of(context).textTheme.labelLarge
                ?.copyWith(fontSize: 15, fontWeight: FontWeight.w600),
          ),
          child: busy
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: Colors.white,
                  ),
                )
              : Text(label),
        ),
      ),
    );
  }
}

/// A quiet line at the bottom of the page, with the action in coral.
class AuthFooter extends StatelessWidget {
  const AuthFooter({
    required this.prompt,
    required this.action,
    required this.onTap,
    super.key,
  });

  final String prompt;
  final String action;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    // A wrap, not a row: a long pair of words goes to a second line on a
    // narrow phone instead of running off the side.
    return Wrap(
      alignment: WrapAlignment.center,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: <Widget>[
        Text(
          prompt,
          style: const TextStyle(fontSize: 13, color: AppColors.muted),
        ),
        TextButton(
          onPressed: onTap,
          style: TextButton.styleFrom(
            foregroundColor: AppColors.primary,
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xs),
            minimumSize: Size.zero,
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          ),
          child: Text(
            action,
            style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700),
          ),
        ),
      ],
    );
  }
}

/// A sentence under the fields that is about the form, not a field.
class AuthInlineError extends StatelessWidget {
  const AuthInlineError({required this.message, super.key});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        const Icon(
          Icons.error_outline_rounded,
          size: 16,
          color: AppColors.danger,
        ),
        const SizedBox(width: AppSpacing.sm),
        Expanded(
          child: Text(
            message,
            style: const TextStyle(
              fontSize: 12.5,
              color: AppColors.danger,
              height: 1.4,
            ),
          ),
        ),
      ],
    );
  }
}

/// A coral word that is not the main action.
class AuthTextLink extends StatelessWidget {
  const AuthTextLink({required this.label, this.onPressed, super.key});

  final String label;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: TextButton(
        onPressed: onPressed,
        style: TextButton.styleFrom(
          foregroundColor: AppColors.primary,
          disabledForegroundColor: AppColors.subtle,
          minimumSize: Size.zero,
          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
        ),
        child: Text(
          label,
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
        ),
      ),
    );
  }
}

/// The language switch, readable on the coral.
class AuthLanguageButton extends StatelessWidget {
  const AuthLanguageButton({required this.onTap, super.key});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return TextButton.icon(
      onPressed: onTap,
      style: TextButton.styleFrom(
        foregroundColor: Colors.white,
        minimumSize: Size.zero,
        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.sm,
          vertical: 4,
        ),
      ),
      icon: const Icon(Icons.language_rounded, size: 16, color: Colors.white),
      label: Text(
        l10n.t('account.language'),
        style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
      ),
    );
  }
}
