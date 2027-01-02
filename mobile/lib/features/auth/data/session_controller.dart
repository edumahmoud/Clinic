import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';

import '../../../core/media.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/net/token_holder.dart';
import '../../../core/storage/cache_store.dart';
import '../../../core/refresh.dart';
import '../../../core/storage/token_store.dart';
import '../../roles/data/membership_repository.dart';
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
    MembershipRepository? memberships,
  }) : _memberships = memberships,
       _auth = auth,
       _tokens = tokens,
       _cache = cache,
       _holder = holder;

  final AuthRepository _auth;
  final TokenStore _tokens;
  final CacheStore _cache;
  final TokenHolder _holder;
  final MembershipRepository? _memberships;

  SessionStatus _status = SessionStatus.starting;
  User? _user;
  Patient? _patient;
  PatientProfile? _profile;
  AppRole _role = AppRole.patient;
  String? _roleLabel;
  bool _busy = false;

  SessionStatus get status => _status;
  User? get user => _user;
  Patient? get patient => _patient;

  /// Whether the phone is confirmed. The API's own answer when it sends one;
  /// otherwise a code accepted during this session is the proof, because that
  /// is exactly what confirming means.
  bool? get phoneVerified =>
      _phoneConfirmedNow ? true : (_patient?.phoneVerified ?? _user?.phoneVerified);

  bool _phoneConfirmedNow = false;

  /// Called when the API accepted a code for this account's number.
  void markPhoneConfirmed() {
    _phoneConfirmedNow = true;
    notifyListeners();
    DataRevision.changed();
  }
  PatientProfile? get profile => _profile;

  /// What this account opens on a phone, decided from its memberships.
  AppRole get role => _role;

  /// The job a staff account holds, for the "use the web" screen.
  String? get roleLabel => _roleLabel;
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
      await _resolveRole();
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

  /// The mobile number and the password: the door a patient opens once the
  /// account exists.
  Future<void> signInWithPassword({
    required String phone,
    required String password,
  }) async {
    _setBusy(true);
    try {
      final session = await _auth.signInWithPassword(
        phone: phone,
        password: password,
      );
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

  /// Starts a new patient account: the API sends a code and writes nothing yet,
  /// so this returns the challenge the code screen counts down from.
  Future<RegistrationChallenge> startRegistration({
    required String name,
    required String phone,
    required String password,
    required DateTime birthdate,
  }) async {
    _setBusy(true);
    try {
      return await _auth.startRegistration(
        name: name,
        phone: phone,
        password: password,
        birthdate: birthdate,
      );
    } finally {
      _setBusy(false);
    }
  }

  /// The code from the registration screen: the account is written and the
  /// session starts, in one call.
  Future<void> completeRegistration({
    required String phone,
    required String code,
  }) async {
    _setBusy(true);
    try {
      final session = await _auth.verifyRegistration(phone: phone, code: code);
      await _adopt(session);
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
    DataRevision.changed();
  }

  /// Reads the profile again, so a screen that was away for a while shows what
  /// the server holds now - a name, a number, a birth date changed on another
  /// device. Quiet by nature: a failure keeps the profile already on screen.
  Future<void> reloadProfile() async {
    if (status != SessionStatus.signedIn) {
      return;
    }
    try {
      final profile = await _auth.profile();
      if (profile == null) {
        return;
      }
      _profile = profile;
      _user = profile.user;
      _patient = profile.patient;
      notifyListeners();
    } on ApiException {
      // The screen keeps the profile it already had.
    }
  }

  /// Uploads a picture and keeps the profile the server answers with, so every
  /// avatar in the app redraws at once.
  Future<void> uploadPhoto({
    required List<int> bytes,
    required String filename,
  }) async {
    final String? before = _user?.photoUrl ?? _patient?.photoUrl;
    final String? uploaded = await _auth.uploadPhoto(
      bytes: bytes,
      filename: filename,
    );
    final profile = await _auth.profile();
    if (profile != null) {
      // The upload's own answer is the freshest address there is: if the
      // profile it is read back from has not caught up yet, this keeps the new
      // picture on screen instead of dropping back to the letters.
      final User user = profile.user.photoUrl == null && uploaded != null
          ? profile.user.withPhoto(uploaded)
          : profile.user;
      _profile = profile;
      _user = user;
      _patient = profile.patient;
      await _evictPhotos(<String?>[before, user.photoUrl]);
      // No DataRevision bump here on purpose: the picture is on every screen
      // through the session itself, and a re-read of the profile would bring
      // back the profile the upload has not reached yet - the exact state that
      // leaves the circle on the letters.
      notifyListeners();
    }
  }

  /// A picture's address often stays the same between uploads, so the image the
  /// app already holds is the old face. Dropping it here makes the circle draw
  /// the file the server now serves.
  Future<void> _evictPhotos(List<String?> urls) async {
    for (final String? url in urls) {
      final String address = (url ?? '').trim();
      if (address.isEmpty) {
        continue;
      }
      await NetworkImage(mediaUrl(address) ?? address).evict();
    }
  }

  /// Re-reads the profile so a picture link that has died is replaced.
  ///
  /// The API hands a face as an address, and an address that was minted for one
  /// answer can stop answering later. A screen that keeps it draws initials for
  /// ever, because nothing else asks again; this is the one ask that does.
  Future<void> refreshProfile() async {
    try {
      final profile = await _auth.profile();
      if (profile == null) {
        return;
      }
      final String? before = _user?.photoUrl ?? _patient?.photoUrl;
      _profile = profile;
      _user = profile.user;
      _patient = profile.patient;
      await _evictPhotos(<String?>[before]);
      notifyListeners();
    } on ApiException {
      // A refresh that fails leaves the screen what it already had.
    }
  }

  Future<void> removePhoto() async {
    final String? before = _user?.photoUrl ?? _patient?.photoUrl;
    await _auth.removePhoto();
    final profile = await _auth.profile();
    if (profile != null) {
      _profile = profile;
      _user = profile.user;
      _patient = profile.patient;
      await _evictPhotos(<String?>[before]);
      notifyListeners();
    }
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
    await _resolveRole();
    _setStatus(SessionStatus.signedIn);
  }

  Future<void> _clearSession() async {
    _holder.token = null;
    _user = null;
    _patient = null;
    _profile = null;
    _phoneConfirmedNow = false;
    _role = AppRole.patient;
    _roleLabel = null;
    await _tokens.clear();
    await _cache.clear();
    _setStatus(SessionStatus.signedOut);
  }

  /// The one place the phone decides what an account may open. A failure here is
  /// not fatal: without an answer the account is treated as a patient, which is
  /// what every account without a membership is.
  Future<void> _resolveRole() async {
    final repository = _memberships;
    if (repository == null) {
      _role = AppRole.patient;
      return;
    }
    try {
      final memberships = await repository.list();
      final active = memberships
          .where((membership) => membership.isActive)
          .toList();
      final platformAdmin =
          active.isEmpty && await repository.isPlatformAdmin();
      _role = MembershipRepository.roleFor(
        memberships,
        platformAdmin: platformAdmin,
      );
      _roleLabel = active.isEmpty
          ? (platformAdmin ? 'platform_admin' : null)
          : active.first.label;
    } catch (_) {
      // No answer means no evidence of a staff account: treat it as a patient,
      // which is what every account without a membership is.
      _role = AppRole.patient;
      _roleLabel = null;
    }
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
