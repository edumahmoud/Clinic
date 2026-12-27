import 'package:flutter/material.dart';

import '../media.dart';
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
    // The API may answer with a path (patients/.../photo) or a whole address: the
    // one place that turns either into something the phone can load, so this face
    // cannot fail the way a doctor's or a service's picture does not.
    final url = mediaUrl(photoUrl) ?? '';
    if (url.isEmpty) {
      return InitialsAvatar(initials: initials, size: size);
    }
    return ClipOval(
      child: Stack(
        alignment: Alignment.center,
        children: <Widget>[
          // The letters stay under the picture: the circle shows a face while
          // the file arrives instead of a hole, and keeps them if it never does.
          InitialsAvatar(initials: initials, size: size),
          Image.network(
            url,
            width: size,
            height: size,
            fit: BoxFit.cover,
            // A picture that will not load leaves the letters, never a hole.
            errorBuilder: (_, __, ___) =>
                InitialsAvatar(initials: initials, size: size),
            loadingBuilder: (
              BuildContext context,
              Widget child,
              ImageChunkEvent? progress,
            ) =>
                progress == null ? child : const SizedBox.shrink(),
          ),
        ],
      ),
    );
  }
}

class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar({
    required this.initials,
    this.size = 40,
    this.background,
    this.foreground,
    this.icon,
    super.key,
  });

  final String initials;
  final double size;
  final Color? background;
  final Color? foreground;

  /// Drawn instead of the letters when there is no name to take letters from.
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background ?? AppColors.primarySoft,
        shape: BoxShape.circle,
      ),
      child: icon != null
          ? Icon(icon, size: size * 0.55, color: foreground ?? AppColors.primary)
          : Text(
              initials,
              style: TextStyle(
                fontSize: size * 0.34,
                fontWeight: FontWeight.w600,
                color: foreground ?? AppColors.primary,
              ),
            ),
    );
  }
}
