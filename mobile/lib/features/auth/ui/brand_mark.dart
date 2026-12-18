import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';

/// The mark from the design file: a green rounded square holding a white cross.
class BrandMark extends StatelessWidget {
  const BrandMark({this.size = 56, super.key});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: AppColors.primary,
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
      child: Icon(Icons.add_rounded, color: Colors.white, size: size * 0.62),
    );
  }
}
