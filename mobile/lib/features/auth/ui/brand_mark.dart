import 'package:flutter/material.dart';

import '../../../core/config.dart';
import '../../../core/theme/app_theme.dart';

/// The mark from the design file: a green rounded square holding a white cross.
///
/// A centre's own build replaces it with the logo the build script bundled, so
/// the first screen somebody sees carries their clinic's mark, not ours.
class BrandMark extends StatelessWidget {
  const BrandMark({this.size = 56, this.bare = false, super.key});

  final double size;

  /// The mark alone, with no plate behind it: the artwork has its own
  /// transparent ground, so it sits straight on whatever is behind it.
  final bool bare;

  @override
  Widget build(BuildContext context) {
    final icon = AppConfig.centerIcon.trim();
    if (icon.isEmpty && bare) {
      return Image.asset(
        'assets/branding/itqan_logo.png',
        height: size,
        fit: BoxFit.contain,
        errorBuilder: (_, __, ___) => _designMark(),
      );
    }
    if (icon.isEmpty) {
      return _designMark();
    }
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.28),
      child: Image.asset(
        icon,
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => _designMark(),
      ),
    );
  }

  /// The app's own mark, used until a centre's build supplies its logo. The
  /// centre's logo comes from the build's settings, never from a picture baked
  /// into the code.
  Widget _designMark() {
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.28),
      child: Image.asset(
        'assets/branding/itqan_icon.png',
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            color: AppColors.primary,
            borderRadius: BorderRadius.circular(size * 0.28),
          ),
          child: Icon(Icons.add_rounded, color: Colors.white, size: size * 0.62),
        ),
      ),
    );
  }
}
