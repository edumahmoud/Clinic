import '../../../core/net/api_exception.dart';

/// The signed-in account, exactly as `POST /auth/token` and `GET /auth/me` return it.
class User {
  const User({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    this.accountStatus,
    this.lastAuthenticatedAt,
    this.photoUrl,
    this.phoneVerified,
  });

  final String id;
  final String name;
  final String email;
  final String? phone;
  final String? accountStatus;
  final DateTime? lastAuthenticatedAt;

  /// The picture the patient uploaded, when there is one.
  final String? photoUrl;

  /// Whether the phone is confirmed, when the API says so. Null when the
  /// payload does not carry the answer.
  final bool? phoneVerified;

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: '${json['id']}',
      name: (json['name'] as String?) ?? '',
      email: (json['email'] as String?) ?? '',
      phone: json['phone'] as String?,
      accountStatus: json['account_status'] as String?,
      lastAuthenticatedAt: DateTime.tryParse(
        '${json['last_authenticated_at'] ?? ''}',
      ),
      photoUrl: _photoUrl(json),
      phoneVerified: phoneVerifiedOf(json),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'name': name,
    'email': email,
    'phone': phone,
    'account_status': accountStatus,
    'last_authenticated_at': lastAuthenticatedAt?.toIso8601String(),
    'photo_url': photoUrl,
    if (phoneVerified != null) 'phone_verified': phoneVerified,
  };

  /// The same person with a different picture: used when the upload's own
  /// answer carries the new address before the profile does.
  User withPhoto(String url) => User(
        id: id,
        name: name,
        email: email,
        phone: phone,
        accountStatus: accountStatus,
        lastAuthenticatedAt: lastAuthenticatedAt,
        photoUrl: url,
        phoneVerified: phoneVerified,
      );

  /// Two letters for the avatar circle: first letter of the first two words.
  String get initials => initialsOf(name);
}

/// The caller's own patient record (`GET /me/patient`). A booking needs its id.
class Patient {
  const Patient({
    required this.id,
    required this.displayName,
    this.phone,
    this.locale,
    this.status,
    this.email,
    this.dateOfBirth,
    this.photoUrl,
    this.phoneVerified,
    this.ageFromApi,
  });

  final String id;
  final String displayName;
  final String? phone;
  final String? locale;
  final String? status;
  final String? email;
  final DateTime? dateOfBirth;
  final String? photoUrl;
  final bool? phoneVerified;

  /// The age the API sent, when it sends one. The screen uses it as it is.
  final int? ageFromApi;

  /// The patient's age: the API's own number first, and otherwise counted from
  /// the birth date, which is what the app collected at registration.
  int? get age {
    final int? fromApi = ageFromApi;
    if (fromApi != null && fromApi > 0) {
      return fromApi;
    }
    final DateTime? born = dateOfBirth;
    if (born == null) {
      return null;
    }
    final DateTime now = DateTime.now();
    int years = now.year - born.year;
    if (now.month < born.month ||
        (now.month == born.month && now.day < born.day)) {
      years -= 1;
    }
    return years < 0 ? null : years;
  }

  factory Patient.fromJson(Map<String, dynamic> json) {
    return Patient(
      id: '${json['id']}',
      displayName: (json['display_name'] as String?) ?? '',
      phone: json['phone'] as String?,
      locale: json['locale'] as String?,
      status: json['status'] as String?,
      email: json['email'] as String?,
      dateOfBirth: DateTime.tryParse(
        '${json['date_of_birth'] ?? json['birthdate'] ?? ''}',
      ),
      photoUrl: _photoUrl(json),
      phoneVerified: phoneVerifiedOf(json),
      ageFromApi: int.tryParse('${json['age'] ?? ''}'),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'id': id,
    'display_name': displayName,
    'phone': phone,
    'locale': locale,
    'status': status,
    'email': email,
    'date_of_birth': dateOfBirth?.toIso8601String(),
    'photo_url': photoUrl,
    if (phoneVerified != null) 'phone_verified': phoneVerified,
  };
}

/// Whether the API says the account's phone is confirmed.
///
/// The flag travels as `phone_verified` on some deployments and as the moment
/// it was confirmed (`phone_verified_at`) on others; a key that is present and
/// empty means "not confirmed", and a payload with neither says nothing.
bool? phoneVerifiedOf(Map<String, dynamic> json) {
  final Object? flag = json['phone_verified'];
  if (flag is bool) {
    return flag;
  }
  if (json.containsKey('phone_verified_at')) {
    final Object? at = json['phone_verified_at'];
    return at != null && '$at'.isNotEmpty;
  }
  return null;
}

/// Two letters for an avatar circle: the first letter of the first two words.
String initialsOf(String name) {
  // A doctor's title is not a name: "Dr. Hala Mansour" is HM, not DH.
  final parts = name
      .trim()
      .replaceFirst(RegExp(r'^(Dr\.|Dr|د\.|د)\s+'), '')
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty)
      .toList(growable: false);
  if (parts.isEmpty) {
    return '?';
  }
  return parts.take(2).map((part) => part.substring(0, 1)).join().toUpperCase();
}

/// `GET /patient/profile`: the account and the patient record in one answer.
class PatientProfile {
  const PatientProfile({required this.user, required this.patient});

  final User user;
  final Patient patient;

  factory PatientProfile.fromJson(Map<String, dynamic> json) {
    final Object? rawUser = json['user'];
    final Object? rawPatient = json['patient'];
    if (rawUser is! Map<String, dynamic> || rawPatient is! Map<String, dynamic>) {
      // An answer the app cannot read is a failure like any other: the screen
      // says so instead of waiting for a save that already came back.
      throw ApiException(
        statusCode: 200,
        message: 'profile_shape',
        reason: 'unexpected_profile_shape',
      );
    }
    return PatientProfile(
      user: User.fromJson(rawUser),
      patient: Patient.fromJson(rawPatient),
    );
  }

  Map<String, dynamic> toJson() => <String, dynamic>{
    'user': user.toJson(),
    'patient': patient.toJson(),
  };
}

/// The photo's address, whichever of the API's names carries it.
String? _photoUrl(Map<String, dynamic> json) {
  for (final String key in <String>['photo_url', 'avatar_url']) {
    final Object? value = json[key];
    if (value is String && value.trim().isNotEmpty) {
      return value.trim();
    }
  }
  return null;
}
