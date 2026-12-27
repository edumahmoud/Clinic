import 'package:flutter/material.dart';

import '../../../core/branding.dart';
import '../../../core/config.dart';
import '../../../core/media.dart';
import '../../../core/theme/app_theme.dart';

/// The centre's mark, as the platform describes it.
///
/// In order: the logo the centre uploaded, read from `GET /branding`; the two
/// letters of its name on its own colour, the way the console draws a centre
/// that uploaded nothing; and, only when neither exists, the mark the build
/// bundled. Nothing about a particular centre is drawn from the code.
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
    final Branding brand = Branding.current;
    final String? logo = mediaUrl(brand.logoUrl);

    if (logo != null) {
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
            errorBuilder: (_, __, ___) => _initials(brand),
          ),
        ),
      );
    }

    if (brand.initials.isNotEmpty && brand.name.trim().isNotEmpty) {
      return _initials(brand);
    }

    return _bundled();
  }

  /// The console's own fallback: the first two letters of the centre's name on
  /// the centre's colour.
  Widget _initials(Branding brand) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: brand.accent,
        borderRadius: BorderRadius.circular(bare ? 0 : size * 0.28),
      ),
      alignment: Alignment.center,
      child: Text(
        brand.initials,
        style: TextStyle(
          color: Colors.white,
          fontSize: size * 0.4,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  /// The last resort: the mark the build script bundled, when the platform
  /// answered with no name and no logo at all.
  Widget _bundled() {
    final String buildIcon = AppConfig.centerIcon.trim();
    final String icon = buildIcon.isEmpty
        ? 'assets/branding/center_icon.png'
        : buildIcon;
    if (icon.isNotEmpty) {
      return ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.28),
        child: Image.asset(
          icon,
          width: size,
          height: size,
          fit: BoxFit.cover,
          errorBuilder: (_, __, ___) => _plate(),
        ),
      );
    }
    return _plate();
  }

  Widget _plate() {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: AppColors.primary,
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
    );
  }
}
