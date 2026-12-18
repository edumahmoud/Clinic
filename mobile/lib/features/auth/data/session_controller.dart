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
  bool _busy = false;

  SessionStatus get status => _status;
  User? get user => _user;
  Patient? get patient => _patient;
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
      _user = await _auth.me();
      _patient = await _auth.patient();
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
    _patient = await _auth.patient();
    _setStatus(SessionStatus.signedIn);
  }

  Future<void> _clearSession() async {
    _holder.token = null;
    _user = null;
    _patient = null;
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
