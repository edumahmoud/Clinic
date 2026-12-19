import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import 'brand_mark.dart';

/// The top of every screen somebody sees before they are signed in: the same
/// teal wash, the same mark, the same heading sizes as the rest of the app.
class AuthHeader extends StatelessWidget {
  const AuthHeader({
    required this.title,
    this.subtitle,
    this.showMark = true,
    this.markSize = 96,
    super.key,
  });

  final String title;
  final String? subtitle;
  final bool showMark;
  final double markSize;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: <Color>[Color(0x5588D5C9), Color(0x00FFFFFF)],
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (showMark) ...<Widget>[
            Center(child: BrandMark(size: markSize)),
            const SizedBox(height: AppSpacing.lg),
          ],
          Text(
            title,
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          if (subtitle != null) ...<Widget>[
            const SizedBox(height: AppSpacing.xs),
            Text(
              subtitle!,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
          ],
        ],
      ),
    );
  }
}
