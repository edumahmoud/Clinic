import 'dart:typed_data';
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
    // The bytes this phone kept for this address come first: the mark is on the
    // first frame instead of appearing once the network answers. The address is
    // the same picture, versioned by its bytes, so the two cannot disagree.
    final Uint8List? kept = Branding.logoBytesFor(logo);

    return ConstrainedBox(
      constraints: BoxConstraints(maxWidth: size, maxHeight: size),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(bare ? 0 : size * 0.28),
        child: kept != null
            ? Image.memory(
                kept,
                fit: BoxFit.contain,
                filterQuality: FilterQuality.medium,
                gaplessPlayback: true,
              )
            : Image.network(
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
