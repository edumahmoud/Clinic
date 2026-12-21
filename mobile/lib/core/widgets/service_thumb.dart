import 'package:flutter/material.dart';

import '../media.dart';
import '../theme/app_theme.dart';
import '../../features/marketplace/data/service_category.dart';

/// The picture of a service, in the same box every time.
///
/// The box is fixed and the picture is fitted inside it, so a list of services
/// does not move when a photo arrives late, when a service has none, or when
/// one of them fails to load. With no picture the box shows the icon of the
/// work the service is (a tooth, a brace, a child) on the palette's soft tint,
/// which reads as a picture rather than a hole.
class ServiceThumb extends StatelessWidget {
  const ServiceThumb({
    required this.photoUrl,
    required this.serviceName,
    this.size = 56,
    this.radius = 12,
    super.key,
  });

  final String? photoUrl;

  /// The service's name, only to pick the icon that stands in for the picture.
  final String serviceName;
  final double size;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final String? url = mediaUrl(photoUrl);
    final Widget fallback = Container(
      width: size,
      height: size,
      color: AppColors.primarySoft,
      child: Icon(
        categoryIconFor(serviceName),
        size: size * 0.45,
        color: AppColors.primaryDark,
      ),
    );

    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: SizedBox(
        width: size,
        height: size,
        child: url == null
            ? fallback
            : Image.network(
                url,
                width: size,
                height: size,
                fit: BoxFit.cover,
                // The icon stands in until the picture is here, and stays if
                // it never arrives: the box is full at every moment, so a row
                // of services never jumps.
                errorBuilder: (_, _, _) => fallback,
                loadingBuilder:
                    (
                      BuildContext context,
                      Widget child,
                      ImageChunkEvent? progress,
                    ) => progress == null ? child : fallback,
              ),
      ),
    );
  }
}
