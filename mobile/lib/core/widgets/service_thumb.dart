import 'package:flutter/material.dart';

import '../media.dart';
import 'category_placeholder.dart';

/// The picture of a service, in the same box every time.
///
/// The box is fixed and the picture is fitted inside it, so a list of services
/// does not move when a photo arrives late, when a service has none, or when
/// one of them fails to load. With no picture the box keeps its shape and
/// shows the neutral plate: the app draws no picture of its own for a service,
/// because it cannot know what the centre sells.
class ServiceThumb extends StatelessWidget {
  const ServiceThumb({
    required this.photoUrl,
    this.size = 56,
    this.radius = 12,
    super.key,
  });

  final String? photoUrl;
  final double size;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final String? url = mediaUrl(photoUrl);
    final Widget fallback = CategoryPlaceholder(
      size: size,
      radius: radius,
    );

    if (url == null) {
      return fallback;
    }
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: SizedBox(
        width: size,
        height: size,
        child: Image.network(
          url,
          width: size,
          height: size,
          fit: BoxFit.cover,
          // The plate stands in until the picture is here, and stays if it
          // never arrives: the box is full at every moment, so a row of
          // services never jumps.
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
