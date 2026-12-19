import 'package:flutter/material.dart';

import '../theme/app_theme.dart';

/// A circle with two letters: what the design uses wherever a photo is optional.
/// A doctor's face when the API sends one, their initials until then.
class PhotoAvatar extends StatelessWidget {
  const PhotoAvatar({
    required this.initials,
    this.photoUrl,
    this.size = 40,
    super.key,
  });

  final String initials;
  final String? photoUrl;
  final double size;

  @override
  Widget build(BuildContext context) {
    final url = (photoUrl ?? '').trim();
    if (url.isEmpty) {
      return InitialsAvatar(initials: initials, size: size);
    }
    return ClipOval(
      child: Image.network(
        url,
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) =>
            InitialsAvatar(initials: initials, size: size),
      ),
    );
  }
}

class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar({
    required this.initials,
    this.size = 40,
    this.background = AppColors.primarySoft,
    this.foreground = AppColors.primary,
    this.icon,
    super.key,
  });

  final String initials;
  final double size;
  final Color background;
  final Color foreground;

  /// Drawn instead of the letters when there is no name to take letters from.
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: background, shape: BoxShape.circle),
      child: icon != null
          ? Icon(icon, size: size * 0.55, color: foreground)
          : Text(
              initials,
              style: TextStyle(
                fontSize: size * 0.34,
                fontWeight: FontWeight.w600,
                color: foreground,
              ),
            ),
    );
  }
}
