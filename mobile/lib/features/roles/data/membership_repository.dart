import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';

/// One place a person works: a provider, the branch, and what they may do there.
///
/// `GET /me/memberships` answers only for the caller's own user id, and a grant
/// counts only while its membership and the grant itself are active.
class Membership {
  const Membership({
    required this.providerId,
    required this.providerName,
    required this.membershipStatus,
    required this.roles,
    required this.capabilities,
    this.branchId,
    this.branchName,
    this.providerStatus,
  });

  final String providerId;
  final String providerName;
  final String membershipStatus;
  final String? branchId;
  final String? branchName;
  final String? providerStatus;
  final List<String> roles;
  final List<String> capabilities;

  bool get isActive => membershipStatus == 'active';

  /// The first word a person would use for their job, for the staff screen.
  String get label {
    if (roles.contains('provider_supervisor')) {
      return 'provider_supervisor';
    }
    if (roles.contains('doctor')) {
      return 'doctor';
    }
    if (roles.isNotEmpty) {
      return roles.first;
    }
    if (capabilities.isNotEmpty) {
      return capabilities.first;
    }
    return providerName;
  }

  factory Membership.fromJson(Map<String, dynamic> json) => Membership(
    providerId: '${json['provider_id']}',
    providerName: (json['provider_name'] as String?) ?? '',
    providerStatus: json['provider_status'] as String?,
    membershipStatus: (json['membership_status'] as String?) ?? '',
    branchId: json['branch_id'] == null ? null : '${json['branch_id']}',
    branchName: json['branch_name'] as String?,
    roles: _strings(json['roles']),
    capabilities: _strings(json['capabilities']),
  );

  static List<String> _strings(Object? value) {
    if (value is! List) {
      return const <String>[];
    }
    return value.map((item) => '$item').toList(growable: false);
  }
}

/// Which part of the product a signed-in person gets on a phone.
///
/// The phone is the patient app. Anybody who works in a clinic or on the platform
/// works on the web: the phone says so and loads nothing.
enum AppRole { patient, webOnly }

class MembershipRepository {
  MembershipRepository(this._api);

  final ApiClient _api;

  Future<List<Membership>> list() async {
    final json = await _api.get('/me/memberships');
    final data = json['data'];
    if (data is! List) {
      return const <Membership>[];
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map(Membership.fromJson)
        .toList(growable: false);
  }

  /// A platform admin holds an account-level grant, not a provider membership, so
  /// the membership list cannot see one. This asks the admin-only route instead:
  /// an answer means yes, a refusal means no.
  Future<bool> isPlatformAdmin() async {
    try {
      await _api.get(
        '/platform/providers',
        query: <String, String>{'per_page': '1'},
      );
      return true;
    } on ApiException {
      return false;
    }
  }

  /// The rule, in one place: work belongs on the web.
  static AppRole roleFor(
    List<Membership> memberships, {
    required bool platformAdmin,
  }) {
    final staff = memberships.any((membership) => membership.isActive);
    return staff || platformAdmin ? AppRole.webOnly : AppRole.patient;
  }
}
