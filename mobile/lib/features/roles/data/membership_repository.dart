import '../../../core/net/api_client.dart';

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

  bool get isDoctor => isActive && roles.contains('doctor');

  /// Anything that belongs at a desk: the supervisor, the front desk, finance,
  /// reports, operations. None of it opens in the patient app.
  bool get isDeskWide => isActive &&
      (roles.contains('provider_supervisor') ||
          capabilities.contains('staff') ||
          capabilities.contains('finance') ||
          capabilities.contains('reports') ||
          capabilities.contains('operations'));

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
/// The phone is the patient app. A doctor gets a narrow agenda; anybody who works
/// at a desk is sent to the web, where the work actually lives.
enum AppRole { patient, doctor, doctorAndPatient, webOnly }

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

  /// The rule, in one place: desk work closes the app, a doctor role opens the
  /// agenda, and a doctor who is also a patient chooses between the two.
  static AppRole roleFor(List<Membership> memberships, {required bool hasPatientRecord}) {
    final active = memberships.where((membership) => membership.isActive);
    if (active.any((membership) => membership.isDeskWide)) {
      return AppRole.webOnly;
    }
    if (active.any((membership) => membership.isDoctor)) {
      return hasPatientRecord ? AppRole.doctorAndPatient : AppRole.doctor;
    }
    return AppRole.patient;
  }
}
