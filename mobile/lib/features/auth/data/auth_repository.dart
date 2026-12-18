import '../../../core/net/api_client.dart';
import '../../../core/net/api_exception.dart';
import '../models/user.dart';

/// What a successful sign-in or registration returns: the bearer token and the
/// account it belongs to.
class AuthSession {
  const AuthSession({required this.token, required this.user});

  final String token;
  final User user;
}

/// The identity endpoints. Every rule here is the server's: the app never decides
/// who may sign in, it only carries the token the server issued.
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// `POST /auth/token` — token-only sign-in, so no browser session is created
  /// for a phone that does not need one.
  Future<AuthSession> signIn({
    required String email,
    required String password,
  }) async {
    final json = await _api.post(
      '/auth/token',
      body: <String, String>{'email': email.trim(), 'password': password},
    );
    return _session(json);
  }

  /// `POST /auth/register` — creates the account and signs it in in one step.
  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    String? phone,
  }) async {
    final json = await _api.post('/auth/register', body: <String, String?>{
      'name': name.trim(),
      'email': email.trim(),
      'password': password,
      if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
    });
    return _session(json);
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
    final json = await _api.post('/me/patient', body: <String, String>{
      'display_name': displayName,
      'locale': locale,
      if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
    });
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
    return AuthSession(token: token, user: User.fromJson(user));
  }
}
