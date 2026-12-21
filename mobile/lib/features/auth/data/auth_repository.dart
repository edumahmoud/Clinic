import '../../../core/config.dart';
import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../models/user.dart';

/// What a successful sign-in or registration returns: the bearer token and the
/// account it belongs to.
class AuthSession {
  const AuthSession({required this.token, required this.user, this.patient});

  final String token;
  final User user;

  /// Present when the server already knows which patient record this account is.
  final Patient? patient;
}

/// The API's own code length (`patient_login.code_digits`).
const int kDefaultCodeLength = 6;

/// How long the app waits before it offers to send another code. The server
/// owns this (`resend_after`); a minute is the fallback.
const int kDefaultResendSeconds = 60;

/// What starting a registration answers: the number the code went to, how long
/// it lives, and whether a message actually left the building.
class RegistrationChallenge {
  const RegistrationChallenge({
    required this.phone,
    required this.expiresInSeconds,
    required this.sent,
    this.demoCode,
    this.codeLength = kDefaultCodeLength,
    this.resendAfterSeconds = kDefaultResendSeconds,
  });

  final String phone;
  final int expiresInSeconds;
  final bool sent;

  /// How long before another code may be asked for. Not the code's lifetime:
  /// the code lives five minutes, the resend is a minute.
  final int resendAfterSeconds;

  /// The code itself, on a deployment that answers seeded numbers with it so the
  /// flow can be walked without a WhatsApp message. Null everywhere else.
  final String? demoCode;

  /// How many digits the code has; six unless the server says otherwise.
  final int codeLength;
}

/// What `POST /auth/patient/code` answers: the normalised phone, how long the
/// code lives, and — outside production only — the code itself.
class CodeChallenge {
  const CodeChallenge({
    required this.phone,
    required this.expiresInSeconds,
    required this.sent,
    this.sentReason,
    this.devCode,
    this.codeLength = kDefaultCodeLength,
    this.resendAfterSeconds = kDefaultResendSeconds,
  });

  final String phone;
  final int expiresInSeconds;
  /// Whether a message actually left. In production the API answers `false`
  /// for every request, because it does not report delivery on this route; so
  /// `false` means «no word», never «this number cannot receive a message».
  final bool sent;

  /// The API's own word on why it did not send, when it says: a provider that
  /// refused, a number it could not reach, a used-up trial. Null is common.
  final String? sentReason;

  final String? devCode;

  /// How long before another code may be asked for, as the server said it.
  final int resendAfterSeconds;

  /// How many digits the code has. The API issues six
  /// (`patient_login.code_digits`); it does not send the number yet, so the
  /// answer falls back to the same six, and reads it if it ever does.
  final int codeLength;
}

/// What the API said about the message it was asked to send: whether it left,
/// and its own reason when it did not.
class DeliveryStatus {
  const DeliveryStatus(this.status, this.reason);

  final String status;
  final String? reason;
}

/// The identity endpoints. Every rule here is the server's: the app never decides
/// who may sign in, it only carries the token the server issued.
/// The reason a send was refused, wherever the deployment puts it: a top-level
/// `reason`, an `error` that is a word or an object, or a provider's own code.
String? _sentReason(Map<String, dynamic> json) {
  for (final String key in <String>[
    'reason',
    'delivery_reason',
    'provider_error',
    'error_code',
  ]) {
    final Object? value = json[key];
    if (value is String && value.trim().isNotEmpty) {
      return value.trim();
    }
    if (value is Map<String, dynamic>) {
      final Object? inner = value['reason'] ?? value['code'] ?? value['message'];
      if (inner is String && inner.trim().isNotEmpty) {
        return inner.trim();
      }
    }
  }
  final Object? error = json['error'];
  if (error is String && error.trim().isNotEmpty) {
    return error.trim();
  }
  return null;
}

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// `POST /auth/patient/photo` — one picture, field `photo`, and the address
  /// it now lives at.
  Future<String?> uploadPhoto({
    required List<int> bytes,
    required String filename,
  }) async {
    final json = await _api.upload(
      '/auth/patient/photo',
      field: 'photo',
      bytes: bytes,
      filename: filename,
    );
    return json['photo_url'] as String?;
  }

  /// `DELETE /auth/patient/photo` — back to the letters.
  Future<void> removePhoto() => _api.delete('/auth/patient/photo');

  /// `POST /auth/patient/login` — the mobile number and the password chosen
  /// when the account was created. The answer has the same shape as the code
  /// door's, so a screen switches between them without a second response format.
  Future<AuthSession> signInWithPassword({
    required String phone,
    required String password,
  }) async {
    final json = await _api.post(
      '/auth/patient/login',
      body: <String, String>{'phone': phone.trim(), 'password': password},
      timeout: AppConfig.authTimeout,
    );
    return _session(json);
  }

  /// `POST /auth/patient/register` — the account is not written yet: the API
  /// answers 202 with the number a code went to, and the account only exists
  /// once that code comes back through [verifyRegistration].
  Future<RegistrationChallenge> startRegistration({
    required String name,
    required String phone,
    required String password,
    required DateTime birthdate,
  }) async {
    final json = await _api.post(
      '/auth/patient/register',
      timeout: AppConfig.authTimeout,
      body: <String, String>{
        'name': name.trim(),
        'phone': phone.trim(),
        'password': password,
        // The API checks the two fields itself (`confirmed`), so a client that
        // skipped the comparison cannot create an account with a typo in it.
        'password_confirmation': password,
        // The date the clinic reads on the first visit. The API asks for it at
        // sign-up and carries it into the patient record the code creates, so
        // it goes with the account rather than being patched on afterwards.
        'birthdate': _isoDay(birthdate),
      },
    );
    return RegistrationChallenge(
      phone: (json['phone'] as String?) ?? phone.trim(),
      expiresInSeconds: _secondsLeft(json),
      sent: json['sent'] == true,
      demoCode: json['demo_code'] as String?,
      codeLength: _codeLength(json),
      resendAfterSeconds: _resendAfter(json),
    );
  }

  /// `POST /auth/patient/register/verify` — the code, and the token that signs
  /// the brand-new account in.
  Future<AuthSession> verifyRegistration({
    required String phone,
    required String code,
  }) async {
    final json = await _api.post(
      '/auth/patient/register/verify',
      body: <String, String>{'phone': phone.trim(), 'code': code.trim()},
      timeout: AppConfig.authTimeout,
    );
    return _session(json);
  }

  /// How long the code is, as the server says it, or the API's own six.
  int _codeLength(Map<String, dynamic> json) {
    for (final String key in <String>['code_length', 'code_digits']) {
      final int? value = int.tryParse('${json[key] ?? ''}');
      if (value != null && value >= 4 && value <= 8) {
        return value;
      }
    }
    return kDefaultCodeLength;
  }

  /// How long the server wants the app to wait before resending, in seconds.
  int _resendAfter(Map<String, dynamic> json) {
    for (final String key in <String>[
      'resend_after',
      'resend_after_seconds',
      'resend_in',
    ]) {
      final int? seconds = int.tryParse('${json[key] ?? ''}');
      if (seconds != null && seconds > 0) {
        return seconds.clamp(1, 600);
      }
    }
    return kDefaultResendSeconds;
  }

  /// The lifetime the server gave the code, whichever way it said it.
  int _secondsLeft(Map<String, dynamic> json) {
    final seconds = int.tryParse('${json['expires_in'] ?? ''}');
    if (seconds != null) {
      return seconds;
    }
    final expiresAt = DateTime.tryParse('${json['expires_at'] ?? ''}');
    if (expiresAt != null) {
      final left = expiresAt.difference(DateTime.now().toUtc()).inSeconds;
      return left > 0 ? left : 0;
    }
    return 300;
  }

  /// `POST /auth/patient/code` — a patient signs in with a phone and a code;
  /// no password exists for a patient account.
  Future<CodeChallenge> requestCode(String phone) async {
    final json = await _api.post(
      '/auth/patient/code',
      body: <String, String>{'phone': phone.trim()},
      timeout: AppConfig.authTimeout,
    );
    return CodeChallenge(
      phone: (json['phone'] as String?) ?? phone.trim(),
      expiresInSeconds: int.tryParse('${json['expires_in']}') ?? 300,
      sent: json['sent'] == true,
      sentReason: _sentReason(json),
      devCode: json['code'] as String?,
      codeLength: _codeLength(json),
      resendAfterSeconds: _resendAfter(json),
    );
  }

  /// `GET /auth/patient/delivery-status` — whether the message actually reached
  /// the phone. Null when the API cannot say: the route is newer than some
  /// deployments, and a missing answer is not a failure.
  Future<DeliveryStatus?> deliveryStatus(String phone) async {
    try {
      final json = await _api.get(
        '/auth/patient/delivery-status',
        query: <String, String>{'phone': phone},
      );
      final String? status = (json['status'] ?? json['state']) as String?;
      final String? reason = _sentReason(json);
      if (status != null) {
        return DeliveryStatus(status.toLowerCase(), reason);
      }
      if (json['failed'] == true) {
        return DeliveryStatus('failed', reason);
      }
      if (json['sent'] == true) {
        return const DeliveryStatus('sent', null);
      }
      return null;
    } on ApiException {
      return null;
    }
  }

  /// `POST /auth/patient/verify` — the code, and the token every other route takes.
  Future<AuthSession> verifyCode({
    required String phone,
    required String code,
  }) async {
    final json = await _api.post(
      '/auth/patient/verify',
      body: <String, String>{'phone': phone.trim(), 'code': code.trim()},
      timeout: AppConfig.authTimeout,
    );
    final token = json['token'];
    final user = json['user'];
    if (token is! String || user is! Map<String, dynamic>) {
      throw ApiException(
        statusCode: null,
        message: 'The server did not return a session.',
      );
    }
    final patient = json['patient'];
    return AuthSession(
      token: token,
      user: User.fromJson(user),
      patient: patient is Map<String, dynamic>
          ? Patient.fromJson(patient)
          : null,
    );
  }

  /// `GET /patient/profile` — null when the account has no patient record yet.
  Future<PatientProfile?> profile() async {
    try {
      final json = await _api.get('/patient/profile');
      return PatientProfile.fromJson(json);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return null;
      }
      rethrow;
    }
  }

  /// `PATCH /patient/profile` — the name, the sign-in phone, the birth date and
  /// the email. Only the fields that changed are sent.
  Future<PatientProfile> updateProfile({
    String? displayName,
    String? phone,
    String? email,
    DateTime? dateOfBirth,
    bool clearDateOfBirth = false,
  }) async {
    final json = await _api.patch(
      '/patient/profile',
      body: <String, Object?>{
        if (displayName != null) 'display_name': displayName,
        if (phone != null) 'phone': phone,
        // The API refuses an empty string for a nullable email; nothing means
        // nothing.
        if (email != null) 'email': email.trim().isEmpty ? null : email.trim(),
        if (dateOfBirth != null) ...<String, Object?>{
          // The field has travelled under two names: `date_of_birth` on the
          // patient record and `birthdate` in the agreed contract. Both go, and
          // the API reads the one it knows; the other is ignored.
          'date_of_birth': _isoDate(dateOfBirth),
          'birthdate': _isoDate(dateOfBirth),
        },
        if (clearDateOfBirth) ...<String, Object?>{
          'date_of_birth': null,
          'birthdate': null,
        },
      },
    );
    // A number that changed is not changed by this request: the API proves it
    // first and answers 202 with `phone_change_pending`, and the profile fields
    // above were saved on the way. Reading the profile back is what keeps the
    // screen showing what was actually saved instead of a half-answer.
    if (json['phone_change_pending'] == true) {
      final PatientProfile? saved = await profile();
      if (saved != null) {
        return saved;
      }
    }
    return PatientProfile.fromJson(json);
  }

  Future<User> me() async {
    final json = await _api.get('/auth/me');
    return User.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<void> signOut() async {
    await _api.post('/auth/logout');
  }

  /// `GET /me/patient` — the caller's patient record, or null when they have
  /// not created one yet (the API answers 404, not an empty object).
  Future<Patient?> patient() async {
    try {
      final json = await _api.get('/me/patient');
      return Patient.fromJson(json['patient'] as Map<String, dynamic>);
    } on ApiException catch (error) {
      if (error.isNotFound) {
        return null;
      }
      rethrow;
    }
  }

  /// `POST /me/patient` — created on first booking, or right after registration.
  Future<Patient> createPatient({
    required String displayName,
    String? phone,
    String locale = 'ar',
  }) async {
    final json = await _api.post(
      '/me/patient',
      body: <String, String>{
        'display_name': displayName,
        'locale': locale,
        if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
      },
    );
    return Patient.fromJson(json['patient'] as Map<String, dynamic>);
  }

  AuthSession _session(Map<String, dynamic> json) {
    final token = json['token'];
    final user = json['user'];
    if (token is! String || user is! Map<String, dynamic>) {
      throw ApiException(
        statusCode: null,
        message: 'The server did not return a session.',
      );
    }
    final patient = json['patient'];
    return AuthSession(
      token: token,
      user: User.fromJson(user),
      patient: patient is Map<String, dynamic>
          ? Patient.fromJson(patient)
          : null,
    );
  }
}

/// A date the API can read: the day, without the time or the zone.
String _isoDate(DateTime value) =>
    '${value.year.toString().padLeft(4, '0')}-'
    '${value.month.toString().padLeft(2, '0')}-'
    '${value.day.toString().padLeft(2, '0')}';

/// A day the way the API writes it: `1996-07-28`.
String _isoDay(DateTime value) {
  final String month = value.month.toString().padLeft(2, '0');
  final String day = value.day.toString().padLeft(2, '0');
  return '${value.year}-$month-$day';
}
