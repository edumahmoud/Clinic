import 'package:flutter/foundation.dart';

import '../../../core/net/api_exception.dart';
import '../../../core/net/token_holder.dart';
import '../../../core/storage/cache_store.dart';
import '../../../core/storage/token_store.dart';
import '../models/user.dart';
import 'auth_repository.dart';

enum SessionStatus { starting, signedOut, signedIn }

/// Who is signed in, for the whole app.
///
/// It owns the token lifecycle: read it at launch, present it on every request,
/// throw it away when the server says it is no longer valid, and keep the
/// patient record that a booking needs.
class SessionController extends ChangeNotifier {
  SessionController({
    required AuthRepository auth,
    required TokenStore tokens,
    required CacheStore cache,
    required TokenHolder holder,
  })  : _auth = auth,
        _tokens = tokens,
        _cache = cache,
        _holder = holder;

  final AuthRepository _auth;
  final TokenStore _tokens;
  final CacheStore _cache;
  final TokenHolder _holder;

  SessionStatus _status = SessionStatus.starting;
  User? _user;
  Patient? _patient;
  PatientProfile? _profile;
  bool _busy = false;

  SessionStatus get status => _status;
  User? get user => _user;
  Patient? get patient => _patient;
  PatientProfile? get profile => _profile;
  bool get busy => _busy;

  /// Reads the saved token and asks the server who it belongs to. A token the
  /// server rejects is discarded rather than retried.
  Future<void> bootstrap() async {
    _holder.token = await _tokens.read();
    if (_holder.token == null || _holder.token!.isEmpty) {
      _setStatus(SessionStatus.signedOut);
      return;
    }
    try {
      _profile = await _auth.profile();
      _user = _profile?.user ?? await _auth.me();
      _patient = _profile?.patient ?? await _auth.patient();
      _setStatus(SessionStatus.signedIn);
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await _clearSession();
        return;
      }
      // A network failure must not sign anybody out: keep the token and let the
      // screens show their offline state.
      _setStatus(SessionStatus.signedOut);
    }
  }

  Future<void> signIn({required String email, required String password}) async {
    _setBusy(true);
    try {
      final session = await _auth.signIn(email: email, password: password);
      await _adopt(session);
    } finally {
      _setBusy(false);
    }
  }

  /// Phone and one-time code: the door a patient actually uses.
  Future<void> signInWithCode({
    required String phone,
    required String code,
  }) async {
    _setBusy(true);
    try {
      final session = await _auth.verifyCode(phone: phone, code: code);
      await _adopt(session);
    } finally {
      _setBusy(false);
    }
  }

  Future<void> register({
    required String name,
    required String email,
    required String password,
    String? phone,
  }) async {
    _setBusy(true);
    try {
      final session = await _auth.register(
        name: name,
        email: email,
        password: password,
        phone: phone,
      );
      await _adopt(session);
      // Registration does not create a patient record; a booking needs one, so
      // it is created here while the account is fresh.
      await ensurePatient(displayName: session.user.name, phone: phone);
    } finally {
      _setBusy(false);
    }
  }

  /// Returns the patient record, creating it on first use.
  Future<Patient> ensurePatient({
    required String displayName,
    String? phone,
  }) async {
    if (_patient != null) {
      return _patient!;
    }
    final created = await _auth.createPatient(
      displayName: displayName,
      phone: phone ?? _user?.phone,
    );
    _patient = created;
    notifyListeners();
    return created;
  }

  /// Saves the profile fields the server accepts, then keeps the answer.
  Future<void> updateProfile({
    String? displayName,
    String? phone,
    String? email,
    DateTime? dateOfBirth,
    bool clearDateOfBirth = false,
  }) async {
    final profile = await _auth.updateProfile(
      displayName: displayName,
      phone: phone,
      email: email,
      dateOfBirth: dateOfBirth,
      clearDateOfBirth: clearDateOfBirth,
    );
    _profile = profile;
    _user = profile.user;
    _patient = profile.patient;
    notifyListeners();
  }

  Future<void> signOut() async {
    try {
      await _auth.signOut();
    } on ApiException {
      // The local session goes either way; a failed logout call must not trap
      // somebody inside the app.
    }
    await _clearSession();
  }

  /// Called when any request comes back 401.
  Future<void> expire() => _clearSession();

  String? get token => _holder.token;

  Future<void> _adopt(AuthSession session) async {
    _holder.token = session.token;
    await _tokens.write(session.token);
    _user = session.user;
    _patient = session.patient ?? await _auth.patient();
    _profile = await _auth.profile();
    if (_profile != null) {
      _user = _profile!.user;
      _patient = _profile!.patient;
    }
    _setStatus(SessionStatus.signedIn);
  }

  Future<void> _clearSession() async {
    _holder.token = null;
    _user = null;
    _patient = null;
    _profile = null;
    await _tokens.clear();
    await _cache.clear();
    _setStatus(SessionStatus.signedOut);
  }

  void _setStatus(SessionStatus status) {
    _status = status;
    notifyListeners();
  }

  void _setBusy(bool value) {
    _busy = value;
    notifyListeners();
  }
}
