import 'dart:math' as math;

import 'package:flutter/widgets.dart';

/// The room the phone keeps for itself: the status bar and the camera cut-out at
/// the top, the navigation bar or the gesture handle at the bottom, and the
/// keyboard while it is open.
///
/// Nothing here is a number of ours. A phone with three buttons reports a taller
/// bar than one with a gesture handle, a phone without a cut-out reports nothing
/// at the top, and the bottom is reported as zero while the keyboard covers it -
/// so the same screen lands right on all of them, and no page carries a height of
/// its own.
@immutable
class AppInsets {
  const AppInsets({required this.system, required this.keyboard});

  /// What the phone has taken right now, read where the widget sits.
  factory AppInsets.of(BuildContext context) {
    final MediaQueryData media = MediaQuery.of(context);
    // The bottom is read from both sides on purpose: `padding` is the canonical
    // one and the framework already takes the keyboard out of it, while
    // `viewPadding` still names the bar the keyboard is covering. Taking the
    // larger of the two means a page never counts the same space twice and never
    // lays itself out on a bar it cannot see.
    final double bottom = math.max(
      media.padding.bottom,
      media.viewPadding.bottom - media.viewInsets.bottom,
    );
    return AppInsets(
      system: EdgeInsets.fromLTRB(
        media.padding.left,
        media.padding.top,
        media.padding.right,
        math.max(0.0, bottom),
      ),
      keyboard: media.viewInsets.bottom,
    );
  }

  /// A screen that keeps nothing: the widget tests' own surface.
  static const AppInsets none = AppInsets(system: EdgeInsets.zero, keyboard: 0);

  /// The status bar and the bottom bar, with the keyboard already taken out of
  /// the bottom.
  final EdgeInsets system;

  /// The keyboard's own height, zero when it is closed.
  final double keyboard;

  double get top => system.top;
  double get bottom => system.bottom;
  double get left => system.left;
  double get right => system.right;

  bool get isTyping => keyboard > 0;

  /// The height a page can use: the screen less everything the phone keeps.
  double usableHeight(Size screen) =>
      math.max(0.0, screen.height - top - bottom - keyboard);

  /// What a scrolling page adds at its end so its last row is not left half
  /// under the bottom bar: the bar's own height, plus the page's air.
  double scrollEnd(double air) => bottom + air;

  @override
  bool operator ==(Object other) =>
      other is AppInsets &&
      other.system == system &&
      other.keyboard == keyboard;

  @override
  int get hashCode => Object.hash(system, keyboard);
}

extension AppInsetsOnContext on BuildContext {
  /// The phone's own room, as the framework reports it here.
  AppInsets get insets => AppInsets.of(this);
}
