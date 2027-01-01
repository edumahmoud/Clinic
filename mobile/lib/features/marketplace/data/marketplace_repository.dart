import '../../../core/config.dart';
import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/storage/cache_store.dart';
import '../../doctors/models/doctor_week.dart';
import '../models/banner.dart';
import '../models/branch.dart';
import '../models/marketplace.dart';
import 'provider_specialty.dart';

/// A value that may have come from the cache instead of the network.
///
/// [storedAt] is set only when the server could not be reached and the app fell
/// back to what it saved earlier, so the screen can say so.
class Cached<T> {
  const Cached(this.value, {this.storedAt});

  final T value;
  final DateTime? storedAt;

  bool get isStale => storedAt != null;
}

/// The patient side of the marketplace: clinics, their services, and free slots.
///
/// Every read falls back to the last saved copy when the connection is down, so
/// the app opens to something useful on a bad network rather than an error page.
class MarketplaceRepository {
  MarketplaceRepository(this._api, this._cache);

  static const String _providersKey = 'marketplace.providers';

  final ApiClient _api;
  final CacheStore _cache;

  /// `GET /marketplace/providers/{provider}/banners` - the pictures the centre
  /// put on the patient's home, and whether its manager has the section on.
  ///
  /// No saved copy on purpose: a banner is a picture the centre can take down,
  /// and drawing yesterday's offer is worse than drawing none. A centre whose
  /// API does not answer this route yet simply has no banners.
  Future<HomeBanners> banners(String providerId) async {
    final json = await _api.get('/marketplace/providers/$providerId/banners');
    return HomeBanners.fromJson(json);
  }

  /// `GET /marketplace/providers/{provider}/doctors` - the centre's doctors
  /// over a window, each with their branches, their nearest free slot and the
  /// days the API published.
  Future<List<DoctorSummary>> doctors({
    required String providerId,
    required DateTime from,
    required DateTime to,
  }) async {
    final json = await _api.get(
      '/marketplace/providers/$providerId/doctors',
      query: <String, String>{'from': _day(from), 'to': _day(to)},
    );
    return <DoctorSummary>[
      for (final Object? row in (json['doctors'] as List?) ?? const <Object?>[])
        if (row is Map<String, dynamic>) DoctorSummary.fromJson(row),
    ];
  }

  /// `GET /marketplace/doctors/{doctor}` - one doctor's own week, with a slot
  /// list per day.
  Future<DoctorWeek> doctorWeek(
    String doctorId, {
    required DateTime from,
    required DateTime to,
  }) async {
    final json = await _api.get(
      '/marketplace/doctors/$doctorId',
      query: <String, String>{'from': _day(from), 'to': _day(to)},
    );
    return DoctorWeek.fromJson(json);
  }

  static String _day(DateTime date) =>
      '${date.year.toString().padLeft(4, '0')}-'
      '${date.month.toString().padLeft(2, '0')}-'
      '${date.day.toString().padLeft(2, '0')}';

  Future<Cached<List<ClinicProvider>>> providers({String? search}) async {
    try {
      final json = await _api.get(
        '/marketplace/providers',
        query: <String, String>{'per_page': '50'},
      );
      final list = _mapList(json['data']).map(ClinicProvider.fromJson).toList();
      await _cache.put(
        _providersKey,
        list.map((provider) => provider.toJson()).toList(),
      );
      return Cached<List<ClinicProvider>>(_filter(list, search));
    } on ApiException catch (error) {
      if (!error.isNetwork) {
        rethrow;
      }
      final entry = await _cache.read(_providersKey);
      final data = entry?.data;
      if (data is List) {
        final list = data
            .whereType<Map<String, dynamic>>()
            .map(ClinicProvider.fromJson)
            .toList();
        return Cached<List<ClinicProvider>>(
          _filter(list, search),
          storedAt: entry!.storedAt,
        );
      }
      rethrow;
    }
  }

  Future<Cached<ClinicCatalogue>> catalogue(String providerId) async {
    final key = 'marketplace.catalogue.$providerId';
    try {
      final json = await _api.get(
        '/marketplace/providers/$providerId/offerings',
      );
      final catalogue = ClinicCatalogue.fromJson(json);
      await _cache.put(key, catalogue.toJson());
      return Cached<ClinicCatalogue>(catalogue);
    } on ApiException catch (error) {
      if (!error.isNetwork) {
        rethrow;
      }
      final entry = await _cache.read(key);
      final data = entry?.data;
      if (data is Map<String, dynamic>) {
        return Cached<ClinicCatalogue>(
          ClinicCatalogue.fromJson(data),
          storedAt: entry!.storedAt,
        );
      }
      rethrow;
    }
  }

  /// `GET /marketplace/providers/{provider}/branches` — the centre's branches,
  /// with the contact details a patient needs to turn up.
  ///
  /// The marketplace prefix, not the centre's own `/providers/…` route: that
  /// one asks for a membership in the centre, which a patient booking a visit
  /// has not got. A branch is the centre's own fact and not a consequence of
  /// what it sells, so a branch it has added and priced nothing at yet still
  /// answers here, which is the whole reason the branches screen reads it.
  Future<List<Branch>> branches(String providerId) async {
    final json = await _api.get('/marketplace/providers/$providerId/branches');
    final List<Map<String, dynamic>> rows = _mapList(json['data']);
    return <Branch>[
      for (final Map<String, dynamic> row in rows)
        if ('${row['name'] ?? ''}'.trim().isNotEmpty) Branch.fromJson(row),
    ];
  }

  /// The centre's specialties, as the API names them: the rows the specialties
  /// tab is built from, each with how many doctors are reachable in it.
  Future<List<ProviderSpecialty>> specialties(
    String providerId, {
    bool strict = false,
  }) async {
    final key = 'marketplace.specialties.$providerId';
    try {
      final json = await _api.get(
        '/marketplace/providers/$providerId/specialties',
      );
      final list =
          _mapList(json['data'])
              .map(ProviderSpecialty.fromJson)
              .where((ProviderSpecialty row) => row.name.isNotEmpty)
              .toList()
            ..sort(
              (ProviderSpecialty a, ProviderSpecialty b) =>
                  a.sortOrder.compareTo(b.sortOrder),
            );
      await _cache.put(
        key,
        list.map((ProviderSpecialty row) => row.toJson()).toList(),
      );
      return list;
    } on ApiException catch (error) {
      if (strict) {
        rethrow;
      }
      if (!error.isNetwork) {
        return const <ProviderSpecialty>[];
      }
      final entry = await _cache.read(key);
      final data = entry?.data;
      if (data is List) {
        return data
            .whereType<Map<String, dynamic>>()
            .map(ProviderSpecialty.fromJson)
            .toList();
      }
      return const <ProviderSpecialty>[];
    }
  }

  Future<List<ServiceCategory>> categories(
    String providerId, {
    bool strict = false,
  }) async {
    final key = 'marketplace.categories.$providerId';
    try {
      final json = await _api.get(
        '/marketplace/providers/$providerId/categories',
      );
      final list =
          _mapList(json['data'])
              .map(ServiceCategory.fromJson)
              .where(
                (ServiceCategory category) => category.name.trim().isNotEmpty,
              )
              .toList()
            ..sort(
              (ServiceCategory a, ServiceCategory b) =>
                  a.sortOrder.compareTo(b.sortOrder),
            );
      await _cache.put(
        key,
        list.map((ServiceCategory c) => c.toJson()).toList(),
      );
      return list;
    } on ApiException catch (error) {
      if (strict) {
        rethrow;
      }
      if (!error.isNetwork) {
        return const <ServiceCategory>[];
      }
      final entry = await _cache.read(key);
      final data = entry?.data;
      if (data is List) {
        return data
            .whereType<Map<String, dynamic>>()
            .map(ServiceCategory.fromJson)
            .toList();
      }
      return const <ServiceCategory>[];
    }
  }

  /// Free slots for one offering inside a window of branch-local dates. The
  /// window is never cached: a stale slot is a booking that fails at the last
  /// step, so an offline answer here is an error, not a remembered one.
  Future<Availability> availability(
    String offeringId, {
    DateTime? from,
    DateTime? to,
  }) async {
    final start = from ?? DateTime.now();
    final end =
        to ?? start.add(const Duration(days: AppConfig.availabilityWindowDays));
    final json = await _api.get(
      '/marketplace/offerings/$offeringId/availability',
      query: <String, String>{'from': _date(start), 'to': _date(end)},
    );
    return Availability.fromJson(json);
  }

  String _date(DateTime value) {
    final local = value.toLocal();
    final month = local.month.toString().padLeft(2, '0');
    final day = local.day.toString().padLeft(2, '0');
    return '${local.year}-$month-$day';
  }

  List<ClinicProvider> _filter(List<ClinicProvider> list, String? search) {
    final term = search?.trim().toLowerCase();
    if (term == null || term.isEmpty) {
      return list;
    }
    return list
        .where(
          (provider) =>
              provider.displayName.toLowerCase().contains(term) ||
              provider.providerType.toLowerCase().contains(term),
        )
        .toList(growable: false);
  }

  List<Map<String, dynamic>> _mapList(Object? value) {
    if (value is! List) {
      return const <Map<String, dynamic>>[];
    }
    return value.whereType<Map<String, dynamic>>().toList(growable: false);
  }
}
