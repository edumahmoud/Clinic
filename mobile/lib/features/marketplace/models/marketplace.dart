import '../../auth/models/user.dart' show initialsOf;

/// A clinic on the platform, from `GET /marketplace/providers`.
class ClinicProvider {
  const ClinicProvider({
    required this.id,
    required this.displayName,
    required this.providerType,
    required this.countryCode,
    required this.defaultCurrency,
  });

  final String id;
  final String displayName;
  final String providerType;
  final String countryCode;
  final String defaultCurrency;

  factory ClinicProvider.fromJson(Map<String, dynamic> json) => ClinicProvider(
        id: '${json['id']}',
        displayName: (json['display_name'] as String?) ?? '',
        providerType: (json['provider_type'] as String?) ?? '',
        countryCode: (json['country_code'] as String?) ?? '',
        defaultCurrency: (json['default_currency'] as String?) ?? '',
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
        'id': id,
        'display_name': displayName,
        'provider_type': providerType,
        'country_code': countryCode,
        'default_currency': defaultCurrency,
      };

  String get initials => initialsOf(displayName);
}

/// A service the clinic sells, with its default length.
class ProviderService {
  const ProviderService({
    required this.id,
    required this.nameAr,
    required this.nameEn,
    required this.defaultDurationMinutes,
  });

  final String id;
  final String nameAr;
  final String nameEn;
  final int defaultDurationMinutes;

  factory ProviderService.fromJson(Map<String, dynamic> json) => ProviderService(
        id: '${json['id']}',
        nameAr: (json['name_ar'] as String?) ?? '',
        nameEn: (json['name_en'] as String?) ?? '',
        defaultDurationMinutes:
            int.tryParse('${json['default_duration_minutes']}') ?? 0,
      );

  String name(String locale) => locale == 'ar'
      ? (nameAr.isEmpty ? nameEn : nameAr)
      : (nameEn.isEmpty ? nameAr : nameEn);
}

/// One bookable combination of doctor, service and branch.
class Offering {
  const Offering({
    required this.id,
    required this.serviceId,
    required this.doctorProfileId,
    required this.bookingMode,
    required this.durationMinutes,
    required this.priceMinor,
    required this.currency,
    required this.collectionPolicy,
    this.branchId,
    this.doctorName,
    this.branchName,
  });

  final String id;
  final String serviceId;
  final String doctorProfileId;
  final String? branchId;
  final String bookingMode;
  final int durationMinutes;
  final int priceMinor;
  final String currency;
  final String collectionPolicy;
  final String? doctorName;
  final String? branchName;

  bool get paidOnline => collectionPolicy == 'online';

  factory Offering.fromJson(Map<String, dynamic> json) => Offering(
        id: '${json['id']}',
        serviceId: '${json['service_id']}',
        doctorProfileId: '${json['doctor_profile_id']}',
        branchId: json['branch_id'] == null ? null : '${json['branch_id']}',
        bookingMode: (json['booking_mode'] as String?) ?? '',
        durationMinutes: int.tryParse('${json['duration_minutes']}') ?? 0,
        priceMinor: int.tryParse('${json['price_minor']}') ?? 0,
        currency: (json['currency'] as String?) ?? '',
        collectionPolicy: (json['collection_policy'] as String?) ?? '',
        doctorName: json['doctor_name'] as String?,
        branchName: json['branch_name'] as String?,
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
        'id': id,
        'service_id': serviceId,
        'doctor_profile_id': doctorProfileId,
        'branch_id': branchId,
        'booking_mode': bookingMode,
        'duration_minutes': durationMinutes,
        'price_minor': priceMinor,
        'currency': currency,
        'collection_policy': collectionPolicy,
        'doctor_name': doctorName,
        'branch_name': branchName,
      };
}

/// Everything one clinic page shows, in one response.
class ClinicCatalogue {
  const ClinicCatalogue({
    required this.providerId,
    required this.services,
    required this.offerings,
  });

  final String providerId;
  final List<ProviderService> services;
  final List<Offering> offerings;

  factory ClinicCatalogue.fromJson(Map<String, dynamic> json) => ClinicCatalogue(
        providerId: '${json['provider_id']}',
        services:
            _list(json['services']).map(ProviderService.fromJson).toList(growable: false),
        offerings:
            _list(json['offerings']).map(Offering.fromJson).toList(growable: false),
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
        'provider_id': providerId,
        'services': services
            .map((service) => <String, dynamic>{
                  'id': service.id,
                  'name_ar': service.nameAr,
                  'name_en': service.nameEn,
                  'default_duration_minutes': service.defaultDurationMinutes,
                })
            .toList(),
        'offerings': offerings.map((offering) => offering.toJson()).toList(),
      };

  ProviderService? serviceFor(Offering offering) {
    for (final service in services) {
      if (service.id == offering.serviceId) {
        return service;
      }
    }
    return null;
  }
}

/// A bookable slot. The API sends UTC instants with the branch timezone beside
/// them, so the app converts once, here.
class Slot {
  const Slot({required this.id, required this.startsAt, required this.endsAt});

  final String id;
  final DateTime startsAt;
  final DateTime endsAt;

  factory Slot.fromJson(Map<String, dynamic> json) => Slot(
        id: '${json['id']}',
        startsAt: DateTime.parse('${json['starts_at']}').toLocal(),
        endsAt: DateTime.parse('${json['ends_at']}').toLocal(),
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
        'id': id,
        'starts_at': startsAt.toUtc().toIso8601String(),
        'ends_at': endsAt.toUtc().toIso8601String(),
      };
}

class Availability {
  const Availability({
    required this.offeringId,
    required this.timezone,
    required this.slots,
    this.doctorName,
    this.branchName,
  });

  final String offeringId;
  final String timezone;
  final List<Slot> slots;
  final String? doctorName;
  final String? branchName;

  factory Availability.fromJson(Map<String, dynamic> json) => Availability(
        offeringId: '${json['offering_id']}',
        timezone: (json['timezone'] as String?) ?? 'Africa/Cairo',
        doctorName: json['doctor_name'] as String?,
        branchName: json['branch_name'] as String?,
        slots: _list(json['slots']).map(Slot.fromJson).toList(growable: false),
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
        'offering_id': offeringId,
        'timezone': timezone,
        'doctor_name': doctorName,
        'branch_name': branchName,
        'slots': slots.map((slot) => slot.toJson()).toList(),
      };
}

List<Map<String, dynamic>> _list(Object? value) {
  if (value is! List) {
    return const <Map<String, dynamic>>[];
  }
  return value.whereType<Map<String, dynamic>>().toList(growable: false);
}
