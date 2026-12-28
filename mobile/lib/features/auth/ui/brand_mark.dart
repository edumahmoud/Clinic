import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../../core/branding.dart';
import '../../../core/media.dart';

/// The centre's mark, as the platform describes it.
///
/// Only the logo the centre uploaded, read from `GET /branding`. A centre that
/// uploaded nothing draws nothing: the app belongs to the centre and carries no
/// mark of its own, and a stand-in mark would be a logo nobody chose.
class BrandMark extends StatelessWidget {
  const BrandMark({
    this.size = 56,
    this.bare = false,
    this.onColour = false,
    super.key,
  });

  final double size;

  /// The mark alone, with no plate behind it: the logo sits straight on
  /// whatever is behind it, keeping its own proportions.
  final bool bare;

  /// Whether the mark sits on a coloured surface. There the logo is the cut-out
  /// the platform made for it, because a logo with its own white background
  /// reads as a white square on coral.
  final bool onColour;

  /// The size the mark is drawn at on a screen.
  ///
  /// A fixed number is either a stamp on a tablet or a speck on a small phone.
  /// This is a share of the screen's shorter side, kept between a floor and a
  /// ceiling: big enough to read at arm's length, never so big that it pushes
  /// the page around it off the screen.
  static double sizeFor(
    Size screen, {
    double fraction = 0.26,
    double min = 88,
    double max = 176,
  }) {
    final double shortest = math.min(screen.width, screen.height);

    return (shortest * fraction).clamp(min, max).toDouble();
  }

  /// The mark on the splash: the only thing on the screen, so it takes the
  /// largest share.
  static double splashSize(Size screen) =>
      sizeFor(screen, fraction: 0.36, min: 104, max: 200);

  /// The mark in a header bar: a share of the screen that still leaves the bar
  /// room for the centre's name beside it.
  static double headerSize(Size screen) =>
      sizeFor(screen, fraction: 0.21, min: 72, max: 112);

  /// The mark on a page of its own, above a title.
  static double pageSize(Size screen) =>
      sizeFor(screen, fraction: 0.24, min: 80, max: 128);

  @override
  Widget build(BuildContext context) {
    // On a coloured surface the mark is the cut-out the platform made, not the
    // picture with its own white card: a logo on white reads as a white square
    // there. A centre with no cut-out keeps the logo it uploaded.
    final String? logo = mediaUrl(Branding.current.logoFor(onColour: onColour));

    if (logo == null) {
      return const SizedBox.shrink();
    }

    // The centre's own picture, drawn at its own proportions. A logo is not
    // always a square, and cropping one to a square cut the middle out of the
    // picture the centre uploaded: the box the caller asked for is the most it
    // may take in either direction, and the picture keeps its shape inside it.
    return ConstrainedBox(
      constraints: BoxConstraints(maxWidth: size, maxHeight: size),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(bare ? 0 : size * 0.28),
        child: Image.network(
          logo,
          fit: BoxFit.contain,
          filterQuality: FilterQuality.medium,
          // A picture that will not load leaves the space empty rather than
          // filling it with a mark the centre never chose.
          errorBuilder: (_, __, ___) => const SizedBox.shrink(),
        ),
      ),
    );
  }
}
