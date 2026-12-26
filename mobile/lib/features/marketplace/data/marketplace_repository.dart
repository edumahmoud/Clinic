import '../../../core/config.dart';
import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/storage/cache_store.dart';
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

  /// The centre's departments, in the order the centre put them in.
  ///
  /// A failure here is not the home's failure: the row falls back to the
  /// services it already has, so this answers with what it can or with nothing.
  /// `GET /providers/{provider}/branches` — the centre's branches with the
  /// contact details the patient needs to turn up. Not the marketplace prefix:
  /// the marketplace routes answer 404 for branches.
  Future<List<Branch>> branches(String providerId) async {
    final json = await _api.get('/providers/$providerId/branches');
    final List<Map<String, dynamic>> rows = _mapList(json['data']);
    return <Branch>[
      for (final Map<String, dynamic> row in rows)
        if ('${row['name'] ?? ''}'.trim().isNotEmpty) Branch.fromJson(row),
    ];
  }

  /// What the centre is saying on its home page today.
  ///
  /// Only what is running now: a paused ad, one that has not started and one
  /// that has ended are all absent. An empty list is a home page with no ads
  /// block at all, so the page asks and draws nothing when nothing is running.
  Future<List<CentreAd>> ads(String providerId) async {
    final json = await _api.get('/marketplace/providers/$providerId/ads');
    return <CentreAd>[
      for (final Map<String, dynamic> row in _mapList(json['data']))
        if ('${row['title'] ?? ''}'.trim().isNotEmpty) CentreAd.fromJson(row),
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
