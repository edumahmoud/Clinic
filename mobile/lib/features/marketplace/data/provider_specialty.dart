/// A specialty the centre offers, as the API names it.
///
/// The patient's specialties tab is built from these rows, not from the
/// services the catalogue happens to carry: a specialty with no doctors
/// reachable right now is not a place to send anyone, and a service the centre
/// filed under a specialty the API never named is not a specialty of its own.
class ProviderSpecialty {
  const ProviderSpecialty({
    required this.id,
    required this.name,
    this.sortOrder = 0,
    this.doctorsCount = 0,
    this.photoUrl,
  });

  final String id;
  final String name;
  final int sortOrder;
  final int doctorsCount;

  /// What the centre set as this specialty's picture, or null when it set none:
  /// the disc then falls back to its icon rather than drawing an empty frame.
  final String? photoUrl;

  /// A specialty a patient can actually reach: the API hides the count for the
  /// ones it wants kept, and a row with nobody in it is dropped here too.
  bool get hasDoctors => doctorsCount > 0;

  factory ProviderSpecialty.fromJson(Map<String, dynamic> json) {
    return ProviderSpecialty(
      id: '${json['id'] ?? ''}',
      name: '${json['name'] ?? ''}'.trim(),
      sortOrder: _int(json['sort_order']),
      doctorsCount: _int(json['doctors_count']),
      photoUrl: _text(json['photo_url']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    'sort_order': sortOrder,
    'doctors_count': doctorsCount,
    if (photoUrl != null) 'photo_url': photoUrl,
  };

  static String? _text(Object? value) {
    final text = '${value ?? ''}'.trim();
    return text.isEmpty ? null : text;
  }

  static int _int(Object? value) {
    if (value is int) {
      return value;
    }
    if (value is num) {
      return value.toInt();
    }
    return int.tryParse('${value ?? ''}') ?? 0;
  }
}
