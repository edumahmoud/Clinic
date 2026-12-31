import '../../../core/time.dart';
import '../../../core/format.dart' show cleanServiceName;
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
    this.category,
    this.photoUrl,
  });

  final String id;
  final String nameAr;
  final String nameEn;
  final int defaultDurationMinutes;

  /// The centre's own picture for this service, when it uploaded one. Read
  /// through [mediaUrl] before it is drawn.
  final String? photoUrl;

  /// The centre's own category for this service. The API does not send one
  /// yet, so it is guessed from the name until it does.
  final String? category;

  factory ProviderService.fromJson(Map<String, dynamic> json) =>
      ProviderService(
        id: '${json['id']}',
        nameAr: (json['name_ar'] as String?) ?? '',
        nameEn: (json['name_en'] as String?) ?? '',
        defaultDurationMinutes:
            int.tryParse('${json['default_duration_minutes']}') ?? 0,
        category:
            (json['category'] as String?) ?? (json['category_slug'] as String?),
        photoUrl: _firstUrl(json, <String>['photo_url', 'image_url']),
      );

  String name(String locale) => cleanServiceName(
    locale == 'ar'
        ? (nameAr.isEmpty ? nameEn : nameAr)
        : (nameEn.isEmpty ? nameAr : nameEn),
  );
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
    this.priceKnown = true,
    required this.currency,
    required this.collectionPolicy,
    this.status = 'active',
    this.category,
    this.branchId,
    this.doctorName,
    this.branchName,
    this.doctorSpecialty,
    this.doctorPhotoUrl,
    this.servicePhotoUrl,
    this.doctorGender,
    this.doctorCardColor,
    this.branchAddress,
    this.branchHours,
    this.branchDays,
    this.branchPhone,
    this.branchOpeningHours,
    this.branchLat,
    this.branchLng,
    this.offer,
  });

  final String id;
  final String serviceId;
  final String doctorProfileId;
  final String? branchId;
  final String bookingMode;
  final int durationMinutes;
  final int priceMinor;

  /// Whether the centre has set a price for this offering yet. A price that is
  /// not set arrives as null, and null is not zero: zero is a service given
  /// away, and a price set later is a service the patient has not been charged
  /// for yet. The app used to read both as "free".
  final bool priceKnown;

  final String currency;
  final String collectionPolicy;

  /// Whether the branch still shows this service to a patient. The API sends
  /// `active` for a service the branch sells and `paused` for one it has hidden;
  /// an offering that carries no status is one an older API sent, and it is
  /// shown. A hidden service is not one a patient can book at that branch.
  final String status;

  bool get active => status.isEmpty || status == 'active';
  final String? doctorName;
  final String? branchName;

  /// The department the centre put this offering in, as the API names it.
  /// Shown as it arrives: the app does not carry its own list of departments.
  final String? category;

  // The API does not send these yet. They are read when they arrive, so the
  // screens that need them light up without another round of app changes.
  final String? doctorSpecialty;
  final String? doctorPhotoUrl;

  /// The picture of the service this offering sells, sent flat on the offering
  /// so a list of offerings needs no second request.
  final String? servicePhotoUrl;
  final String? doctorGender;

  /// The colour the centre chose for this doctor's card, as `#RRGGBB`. The app
  /// draws the card in it; the doctor's own choice, not a rotation.
  final String? doctorCardColor;
  final String? branchAddress;

  /// The branch's week as the API sends it inside the offering: a day to its
  /// hours. A day it names with nothing is closed.
  final Map<String, String>? branchHours;

  /// The same week in the normalised shape: every day named, with whether the
  /// clinic shut it and the windows it is open.
  ///
  /// The flat string per day cannot say a midday break - a branch open 09:00 to
  /// 17:00 with a break at one reads as one long day - and it cannot say the
  /// difference between a day the clinic shut and a day it never wrote down.
  final Map<String, BranchDay>? branchDays;
  final String? branchPhone;
  final String? branchOpeningHours;
  final double? branchLat;
  final double? branchLng;

  /// The live offer on this price, when the centre is running one. The price
  /// itself stays the published price: an offer is shown next to it, struck,
  /// never instead of it.
  final PriceOffer? offer;

  bool get paidOnline => collectionPolicy == 'online';

  factory Offering.fromJson(Map<String, dynamic> json) => Offering(
    id: '${json['id']}',
    serviceId: '${json['service_id']}',
    doctorProfileId: '${json['doctor_profile_id']}',
    branchId: json['branch_id'] == null ? null : '${json['branch_id']}',
    bookingMode: (json['booking_mode'] as String?) ?? '',
    durationMinutes: int.tryParse('${json['duration_minutes']}') ?? 0,
    priceMinor: int.tryParse('${json['price_minor']}') ?? 0,
    priceKnown: json['price_minor'] != null,
    currency: (json['currency'] as String?) ?? '',
    collectionPolicy: (json['collection_policy'] as String?) ?? '',
    status: ((json['status'] as String?) ?? '').trim().toLowerCase(),
    doctorName:
        (json['doctor_name'] as String?) ?? _nestedText(json, 'doctor', 'name'),
    branchName:
        (json['branch_name'] as String?) ?? _nestedText(json, 'branch', 'name'),
    category: _firstUrl(json, <String>[
      'category',
      'category_name',
      'category_slug',
    ]),
    doctorSpecialty:
        (json['doctor_specialty'] as String?) ??
        _nestedText(json, 'doctor', 'specialty'),
    // The picture is on the flat field on some deployments and inside the
    // nested doctor on the live one; either address is drawn.
    doctorPhotoUrl:
        _firstUrl(json, <String>[
          'doctor_photo_url',
          'doctor_avatar_url',
          'photo_url',
          'avatar_url',
        ]) ??
        _nestedUrl(json, 'doctor'),
    servicePhotoUrl:
        _firstUrl(json, <String>['service_photo_url']) ??
        _nestedUrl(json, 'service'),
    doctorGender:
        (json['doctor_gender'] as String?) ??
        _nestedText(json, 'doctor', 'gender'),
    doctorCardColor:
        (json['doctor_card_color'] as String?) ??
        (json['card_color'] as String?) ??
        _nestedText(json, 'doctor', 'card_color'),
    branchAddress:
        (json['branch_address'] as String?) ??
        _nestedText(json, 'branch', 'address'),
    branchPhone:
        (json['branch_phone'] as String?) ??
        _nestedText(json, 'branch', 'phone'),
    branchOpeningHours: json['branch_opening_hours'] as String?,
    branchHours: _nestedHours(json),
    branchDays: _nestedDays(json),
    // The pin travels inside the offering's own `branch` object; a flat
    // `branch_lat` is what an older API sent, and is still read if it comes.
    branchLat:
        double.tryParse('${json['branch_lat'] ?? ''}') ??
        _nestedNumber(json, 'branch', 'latitude'),
    branchLng:
        double.tryParse('${json['branch_lng'] ?? ''}') ??
        _nestedNumber(json, 'branch', 'longitude'),
    offer: PriceOffer.fromJson(json['offer']),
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
    if (category != null) 'category': category,
    if (doctorSpecialty != null) 'doctor_specialty': doctorSpecialty,
    if (doctorPhotoUrl != null) 'doctor_photo_url': doctorPhotoUrl,
    if (doctorGender != null) 'doctor_gender': doctorGender,
    if (doctorCardColor != null) 'doctor_card_color': doctorCardColor,
    if (branchAddress != null) 'branch_address': branchAddress,
    if (branchHours != null) 'branch_hours': branchHours,
    if (branchDays != null)
      'branch_days': <String, dynamic>{
        for (final MapEntry<String, BranchDay> day in branchDays!.entries)
          day.key: day.value.toJson(),
      },
    if (branchPhone != null) 'branch_phone': branchPhone,
    if (branchOpeningHours != null) 'branch_opening_hours': branchOpeningHours,
    if (branchLat != null) 'branch_lat': branchLat,
    if (branchLng != null) 'branch_lng': branchLng,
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

  factory ClinicCatalogue.fromJson(Map<String, dynamic> json) =>
      ClinicCatalogue(
        providerId: '${json['provider_id']}',
        services: _list(json['services'])
            .map(ProviderService.fromJson)
            .toList(growable: false),
        offerings: _list(json['offerings'])
            .map(Offering.fromJson)
            .toList(growable: false),
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'provider_id': providerId,
    'services': services
        .map(
          (service) => <String, dynamic>{
            'id': service.id,
            'name_ar': service.nameAr,
            'name_en': service.nameEn,
            'default_duration_minutes': service.defaultDurationMinutes,
          },
        )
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

/// One card per thing a patient can actually book.
///
/// The catalogue holds a row per doctor, service and branch. A centre that saved
/// the same row twice would otherwise show the same service twice, at the same
/// price, with nothing to tell the two cards apart. Rows that differ in price or
/// length stay: those are two different appointments.
List<Offering> distinctOfferings(Iterable<Offering> offerings) {
  final Map<String, Offering> seen = <String, Offering>{};
  for (final Offering offering in offerings) {
    final String key =
        '${offering.doctorProfileId}|${offering.serviceId}|'
        '${offering.branchId ?? ''}|${offering.priceMinor}|'
        '${offering.durationMinutes}';
    seen.putIfAbsent(key, () => offering);
  }
  return List<Offering>.unmodifiable(seen.values);
}

/// One department of the centre, as the API names it.
///
/// The API sends an Arabic name, an order and how many services sit under it;
/// there is no English name and no picture, so the row draws a fixed icon for
/// the department and the name the centre typed.
class ServiceCategory {
  const ServiceCategory({
    required this.id,
    required this.name,
    required this.sortOrder,
    required this.servicesCount,
  });

  final String id;
  final String name;
  final int sortOrder;
  final int servicesCount;

  factory ServiceCategory.fromJson(Map<String, dynamic> json) =>
      ServiceCategory(
        id: '${json['id']}',
        name: '${json['name'] ?? ''}',
        sortOrder: int.tryParse('${json['sort_order']}') ?? 0,
        servicesCount: int.tryParse('${json['services_count']}') ?? 0,
      );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    'sort_order': sortOrder,
    'services_count': servicesCount,
  };
}

/// A field the API puts inside a nested object (`doctor`, `branch`).
String? _nestedText(Map<String, dynamic> json, String object, String key) {
  final Object? nested = json[object];
  if (nested is! Map) {
    return null;
  }
  final Object? value = nested[key];
  if (value is String && value.trim().isNotEmpty) {
    return value.trim();
  }
  return null;
}

/// A number inside a nested object, as `branch.latitude` is.
double? _nestedNumber(Map<String, dynamic> json, String object, String key) {
  final Object? nested = json[object];
  if (nested is! Map) {
    return null;
  }
  final Object? value = nested[key];
  if (value is num) {
    return value.toDouble();
  }
  return double.tryParse('${value ?? ''}');
}

/// The doctor's picture inside the nested `doctor` object.
String? _nestedUrl(Map<String, dynamic> json, String object) {
  final Object? nested = json[object];
  if (nested is! Map) {
    return null;
  }
  return _firstUrl(
    Map<String, dynamic>.from(nested),
    <String>['photo_url', 'avatar_url'],
  );
}

/// The branch's week, inside the nested `branch` object: a day to its hours.
Map<String, String>? _nestedHours(Map<String, dynamic> json) {
  final Object? branch = json['branch'];
  if (branch is! Map) {
    return null;
  }
  final Object? raw = branch['opening_hours'];
  if (raw is! Map) {
    return null;
  }
  final out = <String, String>{};
  raw.forEach((Object? day, Object? value) {
    out['$day'] = '${value ?? ''}'.trim();
  });
  return out.isEmpty ? null : out;
}

/// One day of a branch's week, as the API normalises it.
///
/// Three states, and they are not the same thing: shut (the clinic said so),
/// open (with the windows it keeps, one of which may be the afternoon after a
/// break), and not said (nobody wrote the day down, which is unknown rather
/// than closed).
class BranchDay {
  const BranchDay({required this.closed, required this.windows});

  /// The clinic said this day is shut.
  final bool closed;

  /// The windows the day is open, each `09:00 – 13:00`. A day with a midday
  /// break has two.
  final List<String> windows;

  /// Nobody wrote this day down: not open, not shut.
  bool get notSaid => !closed && windows.isEmpty;

  Map<String, dynamic> toJson() => <String, dynamic>{
    'closed': closed,
    'windows': windows,
  };
}

/// The branch's week in the normalised shape, inside the nested `branch`
/// object: every day named, with its closed flag and its windows.
Map<String, BranchDay>? _nestedDays(Map<String, dynamic> json) {
  final Object? branch = json['branch'];
  if (branch is! Map) {
    return null;
  }
  final Object? raw = branch['hours'];
  if (raw is! Map) {
    return null;
  }
  final out = <String, BranchDay>{};
  raw.forEach((Object? day, Object? value) {
    if (value is! Map) {
      return;
    }
    final bool closed = value['closed'] == true;
    final List<String> windows = <String>[];
    final Object? rows = value['windows'];
    if (rows is List) {
      for (final Object? window in rows) {
        if (window is! Map) {
          continue;
        }
        final String from = '${window['from'] ?? ''}'.trim();
        final String to = '${window['to'] ?? ''}'.trim();
        if (from.isEmpty || to.isEmpty) {
          continue;
        }
        windows.add('$from – $to');
      }
    }
    out['$day'] = BranchDay(closed: closed, windows: windows);
  });
  return out.isEmpty ? null : out;
}

String? _firstUrl(Map<String, dynamic> json, List<String> keys) {
  for (final String key in keys) {
    final Object? value = json[key];
    if (value is String && value.trim().isNotEmpty) {
      return value.trim();
    }
  }
  return null;
}

/// A bookable slot. The API sends UTC instants with the branch timezone beside
/// them, so the app converts once, here.
/// What the API says a slot is. The server decides: a slot the doctor is not
/// working, a slot already taken, and a slot the patient can have are three
/// different things, and the app shows the state it is given rather than
/// guessing from a time's absence.
abstract final class SlotStatus {
  /// The patient can book it.
  static const String available = 'available';

  /// An appointment (or a hold) is on it.
  static const String booked = 'booked';

  /// It exists but cannot be taken: outside the doctor's hours, a day off, a
  /// time that has passed, or the day's cap reached.
  static const String unavailable = 'unavailable';

  static const List<String> all = <String>[available, booked, unavailable];

  static String parse(Object? value) {
    final String text = '${value ?? ''}'.trim().toLowerCase();
    return all.contains(text) ? text : available;
  }
}

/// Why a slot is not available, as the API names it.
abstract final class SlotReason {
  static const String outsideSchedule = 'outside_schedule';
  static const String dayOff = 'day_off';
  static const String past = 'past';
  static const String dailyCap = 'daily_cap';

  static String? parse(Object? value) {
    final String text = '${value ?? ''}'.trim().toLowerCase();
    return text.isEmpty ? null : text;
  }
}

class Slot {
  const Slot({
    required this.id,
    required this.startsAt,
    required this.endsAt,
    this.status = SlotStatus.available,
    this.reason,
  });

  final String id;
  final DateTime startsAt;
  final DateTime endsAt;

  /// The state the API gave this slot. A slot that arrives without one is a
  /// slot the API offered, so it is free.
  final String status;

  /// Why it is not available, when the API says why.
  final String? reason;

  bool get isAvailable => status == SlotStatus.available;
  bool get isBooked => status == SlotStatus.booked;

  /// [zone] is the branch's own zone, sent beside the slots: a phone in another
  /// country must read the clinic's 10:00, not its own 08:00.
  factory Slot.fromJson(Map<String, dynamic> json, {String? zone}) => Slot(
    id: '${json['id']}',
    startsAt: parseApiInstantIn('${json['starts_at']}', zone),
    endsAt: parseApiInstantIn('${json['ends_at']}', zone),
    status: SlotStatus.parse(json['status'] ?? json['state']),
    reason: SlotReason.parse(json['reason'] ?? json['unavailable_reason']),
  );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'starts_at': startsAt.toUtc().toIso8601String(),
    'ends_at': endsAt.toUtc().toIso8601String(),
    if (status != SlotStatus.available) 'status': status,
    if (reason != null) 'reason': reason,
  };
}

class Availability {
  const Availability({
    required this.offeringId,
    required this.timezone,
    required this.slots,
    this.hasSchedule = true,
    this.doctorName,
    this.branchName,
    this.from,
    this.to,
  });

  final String offeringId;
  final String timezone;
  final List<Slot> slots;

  /// Whether the doctor published a week for this service at all. An empty
  /// calendar because nothing was published is not the same as one that is
  /// full, and the screen says which: the API decides it, not this client.
  final bool hasSchedule;
  final String? doctorName;
  final String? branchName;

  /// The window of branch-local dates the server answered for, when it names
  /// one. The day cards are drawn from it, so the page shows the days the
  /// patient can actually book in.
  final String? from;
  final String? to;

  /// The slots the patient can take. The API may list the day's taken and
  /// blocked slots beside them, each with its own state.
  List<Slot> get availableSlots =>
      slots.where((Slot slot) => slot.isAvailable).toList(growable: false);

  factory Availability.fromJson(Map<String, dynamic> json) => Availability(
    offeringId: '${json['offering_id']}',
    hasSchedule: json['has_schedule'] as bool? ?? true,
    timezone: (json['timezone'] as String?) ?? 'Africa/Cairo',
    doctorName: json['doctor_name'] as String?,
    branchName: json['branch_name'] as String?,
    from: json['from'] as String?,
    to: json['to'] as String?,
    // The API sends the times a patient can take in `slots`, and the rest of
    // the day in `unavailable_slots`, each with its own state: a booked time
    // and a time the doctor is not working are different things. Both are read
    // here; the screen decides which of them it draws.
    slots: <Slot>[
      ..._list(json['slots']).map(
        (Map<String, dynamic> row) => Slot.fromJson(
          row,
          zone: (json['timezone'] as String?) ?? 'Africa/Cairo',
        ),
      ),
      // The times somebody already has: the API lists them apart from the free
      // ones, and the screen draws them marked instead of dropping them.
      ..._list(json['taken']).map(
        (Map<String, dynamic> row) => Slot.fromJson(
          <String, dynamic>{...row, 'status': 'booked'},
          zone: (json['timezone'] as String?) ?? 'Africa/Cairo',
        ),
      ),
      ..._list(json['unavailable_slots']).map(
        (Map<String, dynamic> row) => Slot.fromJson(
          <String, dynamic>{
            ...row,
            if (!row.containsKey('status') && row.containsKey('state'))
              'status': row['state'],
          },
          zone: (json['timezone'] as String?) ?? 'Africa/Cairo',
        ),
      ),
    ],
  );

  Map<String, dynamic> toJson() => <String, dynamic>{
    'offering_id': offeringId,
    'has_schedule': hasSchedule,
    'timezone': timezone,
    'doctor_name': doctorName,
    'branch_name': branchName,
    'from': from,
    'to': to,
    'slots': slots.map((slot) => slot.toJson()).toList(),
  };
}

List<Map<String, dynamic>> _list(Object? value) {
  if (value is! List) {
    return const <Map<String, dynamic>>[];
  }
  return value.whereType<Map<String, dynamic>>().toList(growable: false);
}

/// An offer on a price: what the centre calls it, what comes off, and what the
/// patient pays. A row carries at most one, because offers never stack.
class PriceOffer {
  const PriceOffer({
    required this.label,
    required this.discountMinor,
    required this.finalMinor,
  });

  final String label;
  final int discountMinor;
  final int finalMinor;

  static PriceOffer? fromJson(Object? raw) {
    if (raw is! Map) {
      return null;
    }
    final int finalMinor = int.tryParse('${raw['final_minor']}') ?? 0;
    if (finalMinor <= 0) {
      return null;
    }
    return PriceOffer(
      label: (raw['label'] as String?) ?? '',
      discountMinor: int.tryParse('${raw['discount_minor']}') ?? 0,
      finalMinor: finalMinor,
    );
  }
}
