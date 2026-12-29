import 'package:flutter/material.dart';

import '../media.dart';
import 'category_placeholder.dart';

/// The picture the centre set for a specialty, and the neutral plate when it set none.
///
/// The API sends a path per specialty (`photo_url`); the app draws an absolute
/// address. A picture that fails to load falls back to the same plate, so a
/// specialty is never a blank frame - and a centre that never uploaded one is
/// never shown another centre's artwork.
class SpecialtyArt extends StatelessWidget {
  const SpecialtyArt({
    this.photoUrl,
    this.size = 76,
    this.iconSize,
    super.key,
  });

  /// What the API sent for this specialty, or null when the centre set none.
  final String? photoUrl;

  /// The square the picture fills; the caller clips it to the shape it wants.
  final double size;
  final double? iconSize;

  @override
  Widget build(BuildContext context) {
    final String? remote = mediaUrl(photoUrl);
    if (remote == null || remote.trim().isEmpty) {
      return _fallback();
    }
    return Image.network(
      remote,
      width: size,
      height: size,
      fit: BoxFit.cover,
      errorBuilder: (BuildContext context, Object error, StackTrace? stack) =>
          _fallback(),
      loadingBuilder:
          (BuildContext context, Widget child, ImageChunkEvent? progress) =>
              progress == null ? child : _fallback(),
    );
  }

  Widget _fallback() => CategoryPlaceholder(size: size, iconSize: iconSize);
}
