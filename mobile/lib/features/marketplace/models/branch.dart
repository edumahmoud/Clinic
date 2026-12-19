/// One branch of a centre, as `GET /providers/{id}/branches` returns it.
///
/// The route is newer than the app, so the parser is tolerant: it reads the
/// names the API has used for the same fact and never fails on a field it does
/// not know. A missing field is null, and a screen shows «—» for it rather than
/// an empty line.
class Branch {
  const Branch({
    required this.id,
    required this.name,
    this.address,
    this.phone,
    this.openingHours,
    this.latitude,
    this.longitude,
  });

  final String id;
  final String name;
  final String? address;
  final String? phone;

  /// The week as the API sends it: a day to its hours. A day it does not name
  /// is not shown.
  final Map<String, String>? openingHours;

  final double? latitude;
  final double? longitude;

  bool get hasAnyContact =>
      _filled(address) || _filled(phone) || (openingHours?.isNotEmpty ?? false);

  factory Branch.fromJson(Map<String, dynamic> json) {
    final Map<String, String>? hours = _hours(json);
    return Branch(
      id: '${json['id'] ?? json['branch_id'] ?? ''}',
      name: _text(json, <String>['name', 'display_name', 'branch_name']) ?? '',
      address: _text(json, <String>[
        'address',
        'address_line',
        'street',
        'location',
      ]),
      phone: _text(json, <String>['phone', 'phone_number', 'telephone']),
      openingHours: hours,
      latitude: _number(json, <String>['lat', 'latitude']),
      longitude: _number(json, <String>['lng', 'lon', 'longitude']),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    if (address != null) 'address': address,
    if (phone != null) 'phone': phone,
    if (openingHours != null) 'opening_hours': openingHours,
    if (latitude != null) 'lat': latitude,
    if (longitude != null) 'lng': longitude,
  };

  /// `opening_hours` arrives as a map of day to hours on the current API, and
  /// as a list of `{day, opens_at, closes_at}` on some others.
  static Map<String, String>? _hours(Map<String, dynamic> json) {
    final Object? raw = json['opening_hours'] ?? json['hours'];
    if (raw is Map) {
      final out = <String, String>{};
      raw.forEach((Object? day, Object? value) {
        final String text = value is Map
            ? _range(
                '${value['from'] ?? value['opens_at'] ?? ''}',
                '${value['to'] ?? value['closes_at'] ?? ''}',
              )
            : '${value ?? ''}'.trim();
        if (text.isNotEmpty) {
          out['$day'] = text;
        }
      });
      return out.isEmpty ? null : out;
    }
    if (raw is List) {
      final out = <String, String>{};
      for (final Object? row in raw) {
        if (row is! Map) {
          continue;
        }
        final String day = '${row['day'] ?? row['weekday'] ?? ''}'.trim();
        final String text = _range(
          '${row['opens_at'] ?? row['from'] ?? ''}',
          '${row['closes_at'] ?? row['to'] ?? ''}',
        );
        if (day.isNotEmpty && text.isNotEmpty) {
          out[day] = text;
        }
      }
      return out.isEmpty ? null : out;
    }
    return null;
  }

  static String _range(String from, String to) {
    final a = from.trim();
    final b = to.trim();
    if (a.isEmpty && b.isEmpty) {
      return '';
    }
    if (a.isEmpty) {
      return b;
    }
    if (b.isEmpty) {
      return a;
    }
    return '$a – $b';
  }

  static String? _text(Map<String, dynamic> json, List<String> keys) {
    for (final String key in keys) {
      final Object? value = json[key];
      if (value is String && value.trim().isNotEmpty) {
        return value.trim();
      }
    }
    return null;
  }

  static double? _number(Map<String, dynamic> json, List<String> keys) {
    for (final String key in keys) {
      final Object? value = json[key];
      if (value is num) {
        return value.toDouble();
      }
      final double? parsed = double.tryParse('${value ?? ''}');
      if (parsed != null) {
        return parsed;
      }
    }
    return null;
  }

  static bool _filled(String? value) => (value ?? '').trim().isNotEmpty;
}
