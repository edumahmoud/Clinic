import '../../../core/time.dart';
import '../../auth/models/user.dart' show initialsOf;

/// What the published week says about one doctor, as the API answers it.
///
/// Two routes carry this: the centre's doctors (`…/providers/{id}/doctors`),
/// where each doctor comes with their branches, their nearest free slot and a
/// day-by-day count, and one doctor's own week (`…/marketplace/doctors/{id}`),
/// where every day carries its slots.
///
/// The API decides what a patient may see: a day that is closed, has no
/// published week, or has already passed is not in the answer at all - it is
/// only counted in `omitted`. So a screen draws exactly the days it is given,
/// and a day whose slots are all taken arrives with `state: fully_booked` and an
/// empty list, which is a different sentence from a day that is not there.

/// One branch a doctor works at, with how many slots it has in the window.
class DoctorBranch {
  const DoctorBranch({
    required this.branchId,
    required this.branchName,
    this.timezone,
    this.availableCount = 0,
  });

  factory DoctorBranch.fromJson(Map<String, dynamic> json) => DoctorBranch(
    branchId: '${json['branch_id'] ?? ''}',
    branchName: '${json['branch_name'] ?? ''}'.trim(),
    timezone: (json['timezone'] as String?)?.trim(),
    availableCount: (json['available_count'] as num?)?.toInt() ?? 0,
  );

  final String branchId;
  final String branchName;

  /// The zone the branch keeps its clock in. A patient in another country reads
  /// the hour they have to be at the clinic, not their own.
  final String? timezone;
  final int availableCount;
}

/// One free slot the centre published.
class DoctorSlot {
  const DoctorSlot({
    required this.startsAt,
    required this.endsAt,
    required this.offeringId,
    required this.serviceName,
    required this.durationMinutes,
    this.priceMinor,
    this.currency = 'EGP',
  });

  factory DoctorSlot.fromJson(Map<String, dynamic> json) => DoctorSlot(
    startsAt: parseApiInstantUtc('${json['starts_at'] ?? ''}'),
    endsAt: parseApiInstantUtc('${json['ends_at'] ?? ''}'),
    offeringId: '${json['offering_id'] ?? ''}',
    serviceName: '${json['service_name'] ?? ''}'.trim(),
    durationMinutes: (json['duration_minutes'] as num?)?.toInt() ?? 0,
    priceMinor: (json['price_minor'] as num?)?.toInt(),
    currency: '${json['currency'] ?? 'EGP'}',
  );

  final DateTime startsAt;
  final DateTime endsAt;
  final String offeringId;
  final String serviceName;
  final int durationMinutes;

  /// Null when the centre gave the service no price: the screen says the price
  /// is at reception rather than printing a number nobody set.
  final int? priceMinor;
  final String currency;

}

/// What a day of the week is: open with free slots, or published and full.
abstract final class DoctorDayState {
  static const String open = 'open';
  static const String fullyBooked = 'fully_booked';
}

/// One day of a doctor's published week.
class DoctorDay {
  const DoctorDay({
    required this.date,
    required this.state,
    this.branchId,
    this.branchName,
    this.timezone,
    this.availableCount = 0,
    this.slots = const <DoctorSlot>[],
  });

  factory DoctorDay.fromJson(Map<String, dynamic> json) => DoctorDay(
    date: DateTime.parse('${json['date']}'),
    state: '${json['state'] ?? DoctorDayState.open}',
    branchId: (json['branch_id'] as String?)?.trim(),
    branchName: (json['branch_name'] as String?)?.trim(),
    timezone: (json['timezone'] as String?)?.trim(),
    availableCount: (json['available_count'] as num?)?.toInt() ?? 0,
    slots: <DoctorSlot>[
      for (final Object? slot in (json['slots'] as List?) ?? const <Object?>[])
        if (slot is Map<String, dynamic>) DoctorSlot.fromJson(slot),
    ],
  );

  final DateTime date;
  final String state;
  final String? branchId;
  final String? branchName;
  final String? timezone;
  final int availableCount;
  final List<DoctorSlot> slots;

  bool get isFull => state == DoctorDayState.fullyBooked;
}

/// A doctor in the centre's list: their branches, their nearest free slot, and
/// how the week stands day by day.
class DoctorSummary {
  const DoctorSummary({
    required this.id,
    required this.name,
    this.specialty,
    this.photoUrl,
    this.hasSchedule = false,
    this.branches = const <DoctorBranch>[],
    this.nextSlot,
    this.days = const <DoctorDay>[],
    this.services = const <DoctorService>[],
  });

  factory DoctorSummary.fromJson(Map<String, dynamic> json) => DoctorSummary(
    id: '${json['id'] ?? ''}',
    name: '${json['name'] ?? ''}'.trim(),
    specialty: (json['specialty'] as String?)?.trim(),
    photoUrl: (json['photo_url'] as String?)?.trim(),
    hasSchedule: json['has_schedule'] == true,
    branches: <DoctorBranch>[
      for (final Object? branch in (json['branches'] as List?) ?? const <Object?>[])
        if (branch is Map<String, dynamic>) DoctorBranch.fromJson(branch),
    ],
    nextSlot: json['next_slot'] is Map<String, dynamic>
        ? DoctorSummarySlot.fromJson(json['next_slot'] as Map<String, dynamic>)
        : null,
    days: <DoctorDay>[
      for (final Object? day in (json['days'] as List?) ?? const <Object?>[])
        if (day is Map<String, dynamic>) DoctorDay.fromJson(day),
    ],
    services: <DoctorService>[
      for (final Object? service in (json['services'] as List?) ?? const <Object?>[])
        if (service is Map<String, dynamic>) DoctorService.fromJson(service),
    ],
  );

  final String id;
  final String name;
  final String? specialty;
  final String? photoUrl;

  /// False when no week has been published for this doctor at this centre: the
  /// screen says so instead of drawing an empty week.
  final bool hasSchedule;
  final List<DoctorBranch> branches;
  final DoctorSummarySlot? nextSlot;
  final List<DoctorDay> days;
  final List<DoctorService> services;

  String get initials => initialsOf(name);
}

/// The nearest free slot, as the list carries it: an instant, where, and for
/// which service.
class DoctorSummarySlot {
  const DoctorSummarySlot({
    required this.startsAt,
    required this.branchId,
    required this.branchName,
    required this.offeringId,
    required this.serviceName,
    this.timezone,
  });

  factory DoctorSummarySlot.fromJson(Map<String, dynamic> json) => DoctorSummarySlot(
    startsAt: parseApiInstantUtc('${json['starts_at'] ?? ''}'),
    branchId: '${json['branch_id'] ?? ''}',
    branchName: '${json['branch_name'] ?? ''}'.trim(),
    offeringId: '${json['offering_id'] ?? ''}',
    serviceName: '${json['service_name'] ?? ''}'.trim(),
    timezone: (json['timezone'] as String?)?.trim(),
  );

  final DateTime startsAt;
  final String branchId;
  final String branchName;
  final String offeringId;
  final String serviceName;
  final String? timezone;

  /// The hour on the branch's clock.
  DateTime get inBranch => inZone(startsAt, timezone);
}

/// One service the doctor gives at a branch, with the price the centre set.
class DoctorService {
  const DoctorService({
    required this.offeringId,
    required this.name,
    required this.branchId,
    required this.branchName,
    required this.durationMinutes,
    this.priceMinor,
    this.currency = 'EGP',
  });

  factory DoctorService.fromJson(Map<String, dynamic> json) => DoctorService(
    offeringId: '${json['offering_id'] ?? ''}',
    name: '${json['name'] ?? ''}'.trim(),
    branchId: '${json['branch_id'] ?? ''}',
    branchName: '${json['branch_name'] ?? ''}'.trim(),
    durationMinutes: (json['duration_minutes'] as num?)?.toInt() ?? 0,
    priceMinor: (json['price_minor'] as num?)?.toInt(),
    currency: '${json['currency'] ?? 'EGP'}',
  );

  final String offeringId;
  final String name;
  final String branchId;
  final String branchName;
  final int durationMinutes;

  /// Null when the centre set no price for this service.
  final int? priceMinor;
  final String currency;
}

/// One doctor's own week: the branches they work at and the days the API chose
/// to publish, each with its slots.
class DoctorWeek {
  const DoctorWeek({
    required this.id,
    required this.name,
    this.providerId = '',
    this.specialty,
    this.photoUrl,
    this.hasSchedule = false,
    this.branches = const <DoctorBranch>[],
    this.days = const <DoctorDay>[],
    this.nextSlot,
  });

  factory DoctorWeek.fromJson(Map<String, dynamic> json) => DoctorWeek(
    id: '${json['id'] ?? ''}',
    providerId: '${json['provider_id'] ?? ''}',
    name: '${json['name'] ?? ''}'.trim(),
    specialty: (json['specialty'] as String?)?.trim(),
    photoUrl: (json['photo_url'] as String?)?.trim(),
    hasSchedule: json['has_schedule'] == true,
    branches: <DoctorBranch>[
      for (final Object? branch in (json['branches'] as List?) ?? const <Object?>[])
        if (branch is Map<String, dynamic>) DoctorBranch.fromJson(branch),
    ],
    days: <DoctorDay>[
      for (final Object? day in (json['days'] as List?) ?? const <Object?>[])
        if (day is Map<String, dynamic>) DoctorDay.fromJson(day),
    ],
    nextSlot: json['next_slot'] is Map<String, dynamic>
        ? DoctorSummarySlot.fromJson(json['next_slot'] as Map<String, dynamic>)
        : null,
  );

  final String id;
  final String providerId;
  final String name;
  final String? specialty;
  final String? photoUrl;
  final bool hasSchedule;
  final List<DoctorBranch> branches;
  final List<DoctorDay> days;
  final DoctorSummarySlot? nextSlot;

  String get initials => initialsOf(name);

  /// The days at one branch, in the order the API sent them.
  List<DoctorDay> daysAt(String? branchId) => branchId == null
      ? days
      : days.where((DoctorDay day) => day.branchId == branchId).toList();
}
