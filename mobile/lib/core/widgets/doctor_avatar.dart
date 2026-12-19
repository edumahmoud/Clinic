import 'package:flutter/material.dart';

import '../../features/auth/models/user.dart' show initialsOf;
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

  static String? illustrationFor({String? gender, String? seed}) {
    final sex = (gender ?? '').trim().toLowerCase();
    if (!sex.startsWith('m') && !sex.startsWith('f')) {
      return null;
    }
    final key = (seed ?? '').trim().isEmpty
        ? 0
        : (seed ?? '').codeUnits.fold<int>(0, (int sum, int unit) => sum + unit);
    final variant = key % 3 + 1;
    final who = sex.startsWith('f') ? 'female' : 'male';
    return 'assets/doctors/doc-$who-$variant-cut.png';
  }

  @override
  Widget build(BuildContext context) {
    final url = (photoUrl ?? '').trim();
    if (url.isNotEmpty) {
      final photo = Image.network(
        url,
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) =>
            InitialsAvatar(
            initials: initialsOf(name),
            size: size,
            background: AppColors.primary,
            foreground: Colors.white,
          ),
      );
      return circle ? ClipOval(child: photo) : photo;
    }

    final asset = illustrationFor(gender: gender, seed: id ?? name);
    if (asset == null) {
      return InitialsAvatar(
            initials: initialsOf(name),
            size: size,
            background: AppColors.primary,
            foreground: Colors.white,
          );
    }

    final image = Image.asset(
      asset,
      height: size,
      fit: BoxFit.contain,
      errorBuilder: (_, __, ___) =>
          InitialsAvatar(
            initials: initialsOf(name),
            size: size,
            background: AppColors.primary,
            foreground: Colors.white,
          ),
    );

    if (!circle) {
      return image;
    }
    return ClipOval(
      child: Container(
        width: size,
        height: size,
        color: AppColors.primarySoft,
        alignment: Alignment.bottomCenter,
        child: SizedBox(height: size * 0.94, child: image),
      ),
    );
  }
}
