import 'package:flutter/material.dart';

import '../../features/auth/models/user.dart' show initialsOf;
import '../media.dart';
import '../theme/app_theme.dart';
import 'initials_avatar.dart';

/// The doctor's face on every card that shows one.
///
/// In order: the photo the API sends, one of the six illustrations when the
/// gender is known, and a circle of initials until then. The illustration is
/// picked from the doctor's id, so the same doctor always gets the same face
/// and two doctors of the same gender do not look alike.
class DoctorAvatar extends StatelessWidget {
  const DoctorAvatar({
    required this.name,
    this.id,
    this.gender,
    this.photoUrl,
    this.size = 44,
    this.circle = true,
    this.fit = BoxFit.cover,
    this.alignment = Alignment.center,
    super.key,
  });

  final String name;
  final String? id;
  final String? gender;
  final String? photoUrl;
  final double size;

  /// A circle for lists and headers; a plain cut-out for the appointment card,
  /// where the illustration stands on the card's edge.
  final bool circle;

  /// How the photo fills its box, and where it is anchored. A face is not in
  /// the middle of every photograph: the card anchors the crop at the top so a
  /// tall picture keeps the head instead of losing it.
  final BoxFit fit;
  final Alignment alignment;

  /// A soft tint of the palette for this record: the same person always gets
  /// the same colour, and it never moves between builds.
  static Color tintFor(String seed) {
    const List<Color> palette = <Color>[
      AppColors.teal,
      AppColors.peach,
      AppColors.lime,
      AppColors.coralLight,
    ];
    final int key = seed.isEmpty
        ? 0
        : seed.codeUnits.fold<int>(0, (int sum, int unit) => sum + unit);
    return palette[key % palette.length];
  }

  @override
  Widget build(BuildContext context) {
    final url = mediaUrl(photoUrl);
    final Widget placeholder = InitialsAvatar(
      initials: initialsOf(name),
      size: size,
      background: tintFor(id ?? name),
      foreground: Colors.white,
      icon: name.trim().isEmpty ? Icons.person_rounded : null,
    );

    if (url != null) {
      // The initials sit under the picture: while the photo downloads the
      // circle shows a face of its own instead of a hole, and if the photo
      // never arrives they stay.
      final photo = Stack(
        alignment: Alignment.center,
        children: <Widget>[
          placeholder,
          Image.network(
            url,
            width: size,
            height: size,
            fit: fit,
            alignment: alignment,
            errorBuilder: (_, __, ___) => const SizedBox.shrink(),
            loadingBuilder: (
              BuildContext context,
              Widget child,
              ImageChunkEvent? progress,
            ) =>
                progress == null ? child : const SizedBox.shrink(),
          ),
        ],
      );
      return circle ? ClipOval(child: photo) : photo;
    }

    if (!circle) {
      return placeholder;
    }
    return ClipOval(child: placeholder);
  }
}
