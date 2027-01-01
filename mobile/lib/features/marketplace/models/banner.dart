/// One banner the centre put on the patient's home.
///
/// The console owns the pictures and their order; the app only draws them. The
/// target is where a tap goes: a doctor, a service to book, or nowhere.
class HomeBanner {
  const HomeBanner({
    required this.id,
    required this.title,
    required this.imageUrl,
    required this.targetType,
    required this.targetId,
    required this.sortOrder,
  });

  factory HomeBanner.fromJson(Map<String, dynamic> json) {
    final Object? rawTarget = json['target'];
    final Map<String, dynamic> target = rawTarget is Map<String, dynamic>
        ? rawTarget
        : const <String, dynamic>{};
    return HomeBanner(
      id: '${json['id']}',
      title: (json['title'] as String?)?.trim() ?? '',
      imageUrl: (json['image_url'] as String?)?.trim() ?? '',
      targetType: ((target['type'] as String?) ?? 'none').trim(),
      targetId: target['id'] == null ? null : '${target['id']}',
      sortOrder: int.tryParse('${json['sort_order']}') ?? 0,
    );
  }

  final String id;

  /// The banner's own words. Drawn when the picture has not arrived, and read
  /// out by a screen reader either way.
  final String title;

  /// The picture, as the API sends it: a path on the API's own host.
  final String imageUrl;

  /// `none`, `doctor` or `offering`.
  final String targetType;

  /// The doctor or the offering the tap opens. Null with `none`.
  final String? targetId;

  final int sortOrder;

  bool get opensDoctor =>
      targetType == 'doctor' && (targetId ?? '').trim().isNotEmpty;

  bool get opensOffering =>
      targetType == 'offering' && (targetId ?? '').trim().isNotEmpty;
}

/// The centre's banners, and whether the manager has the section switched on.
///
/// The API always answers this shape: no banners is an empty list, and a closed
/// switch is `enabled: false`. The section shows only when both say so.
class HomeBanners {
  const HomeBanners({required this.enabled, required this.banners});

  /// Nothing to show: no answer, a failed request, or a centre that has none.
  const HomeBanners.none()
    : enabled = false,
      banners = const <HomeBanner>[];

  factory HomeBanners.fromJson(Map<String, dynamic> json) {
    final List<HomeBanner> rows = <HomeBanner>[
      for (final Object? row in (json['banners'] as List?) ?? const <Object?>[])
        if (row is Map<String, dynamic>) HomeBanner.fromJson(row),
    ]..sort((HomeBanner a, HomeBanner b) => a.sortOrder.compareTo(b.sortOrder));
    return HomeBanners(
      // A payload that does not say is treated as switched on: the pictures are
      // the console's answer either way, and an empty list shows nothing.
      enabled: json['enabled'] != false,
      banners: List<HomeBanner>.unmodifiable(rows),
    );
  }

  final bool enabled;
  final List<HomeBanner> banners;

  /// Whether the home draws the section at all.
  bool get shows => enabled && banners.isNotEmpty;
}
