import 'package:flutter/material.dart';

import '../theme/app_theme.dart';

/// What a department or a service wears when the centre gave it no picture.
///
/// The app keeps no catalogue of specialties of its own: a dental clinic, a
/// lab and a multi-specialty centre all get this one quiet plate, tinted with
/// the centre's own colour, until the centre uploads a picture for that row.
class CategoryPlaceholder extends StatelessWidget {
  const CategoryPlaceholder({
    this.size = 76,
    this.iconSize,
    this.icon,
    this.radius,
    super.key,
  });

  final double size;
  final double? iconSize;

  /// A neutral mark for the box. The default belongs to no specialty.
  final IconData? icon;

  /// A rounded box instead of a full circle.
  final double? radius;

  @override
  Widget build(BuildContext context) {
    final Widget plate = ColoredBox(
      color: AppColors.primarySoft,
      child: Center(
        child: Icon(
          icon ?? Icons.medical_services_outlined,
          size: iconSize ?? size * 0.4,
          color: AppColors.primaryDark,
        ),
      ),
    );
    if (radius == null) {
      return SizedBox(width: size, height: size, child: plate);
    }
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius!),
      child: SizedBox(width: size, height: size, child: plate),
    );
  }
}
