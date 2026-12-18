import 'package:flutter/material.dart';

import '../theme/app_theme.dart';

/// A circle with two letters: what the design uses wherever a photo is optional.
class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar({
    required this.initials,
    this.size = 40,
    this.background = AppColors.primarySoft,
    this.foreground = AppColors.primary,
    super.key,
  });

  final String initials;
  final double size;
  final Color background;
  final Color foreground;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: background, shape: BoxShape.circle),
      child: Text(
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
