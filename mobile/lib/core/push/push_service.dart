import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../../features/appointments/data/notifications_repository.dart';
import '../../features/auth/data/session_controller.dart';

/// A message that arrived while the app was not in front of the patient.
///
/// Firebase runs this in its own isolate with nothing of the app's state, so the
/// handler does one thing: make sure Firebase is up, so the system can draw the
/// notification the message carries. Nothing is read from the API here and
/// nothing is stored - the inbox fills itself the next time the app opens.
@pragma('vm:entry-point')
Future<void> clinicFlowBackgroundMessage(RemoteMessage message) async {
  try {
    await Firebase.initializeApp();
  } catch (_) {
    // A phone without Play services, or a build without the Firebase config:
    // there is nothing to prepare, and throwing here would lose the message
    // for no benefit.
  }
}

/// The phone's own notifications: permission, token, and where a tap lands.
///
/// The app is a patient's, so a notification is worth very little if it only
/// exists inside the app: the visit reminder has to reach the phone with the
/// app closed. This class owns the three things that makes true - the permission
/// the system asks for, the token the API sends to, and the tap that opens the
/// visit the notification is about.
///
/// Everything here is best-effort on purpose. A phone without Play services, a
/// project whose key is missing, or a person who said no must still have a
/// working app: every failure is caught, and the in-app inbox stays the truth.
class PushService {
  PushService({required this.notifications, required this.session, this.onOpen});

  final NotificationsRepository notifications;
  final SessionController session;

  /// What to do with a tap: the visit id the notification carries.
  final void Function(String appointmentId)? onOpen;

  FirebaseMessaging? _messaging;
  bool _started = false;

  /// The token this phone is registered with, so leaving the account can take
  /// it back off the API.
  String? _token;

  /// Whether push is actually running on this phone. False is a normal answer:
  /// a test, an emulator without Play services, or a build without a Firebase
  /// project.
  bool get isRunning => _started && _messaging != null;

  /// Starts Firebase, asks for permission, and registers the phone when there
  /// is somebody signed in to register it for.
  Future<void> start() async {
    if (_started) {
      return;
    }
    _started = true;

    try {
      // A phone without the Firebase config, or a test where the platform
      // channels answer nothing, must not leave the app waiting on startup.
      await Firebase.initializeApp().timeout(const Duration(seconds: 6));
      FirebaseMessaging.onBackgroundMessage(clinicFlowBackgroundMessage);

      final messaging = FirebaseMessaging.instance;
      _messaging = messaging;

      await messaging.requestPermission();

      // A tap on a notification the app was launched from, and a tap while it
      // is running: both land on the same screen.
      final initial = await messaging.getInitialMessage();
      if (initial != null) {
        _openFrom(initial);
      }
      FirebaseMessaging.onMessageOpenedApp.listen(_openFrom);
      messaging.onTokenRefresh.listen(_registerToken);

      session.addListener(_onSessionChanged);
      await _onSessionChanged();
    } catch (error) {
      // No Firebase config in this build, no Play services on this phone, or a
      // project that refuses the call: the app runs without push.
      debugPrint('push unavailable: $error');
      _messaging = null;
    }
  }

  /// Registers the phone when somebody is signed in, and takes it back off the
  /// API when they leave.
  Future<void> _onSessionChanged() async {
    if (session.status == SessionStatus.signedIn) {
      await _registerToken(await _currentToken());
    } else if (session.status == SessionStatus.signedOut) {
      await _forget();
    }
  }

  Future<String?> _currentToken() async {
    try {
      return await _messaging?.getToken();
    } catch (error) {
      debugPrint('push token unavailable: $error');
      return null;
    }
  }

  Future<void> _registerToken(String? token) async {
    if (token == null || token.isEmpty) {
      return;
    }
    if (session.status != SessionStatus.signedIn) {
      return;
    }
    _token = token;
    try {
      await notifications.registerDeviceToken(token);
    } catch (error) {
      // A registration that does not land is retried by the next launch: the
      // token is stable, and the API keys the row on it.
      debugPrint('push registration failed: $error');
    }
  }

  Future<void> _forget() async {
    final token = _token;
    if (token == null || token.isEmpty) {
      return;
    }
    _token = null;
    try {
      await notifications.forgetDeviceToken(token);
    } catch (error) {
      debugPrint('push unregistration failed: $error');
    }
  }

  void _openFrom(RemoteMessage message) {
    final data = message.data;
    final raw = data['appointment_id'];
    final id = raw is String ? raw.trim() : '';
    if (id.isEmpty) {
      return;
    }
    onOpen?.call(id);
  }

  void dispose() {
    session.removeListener(_onSessionChanged);
  }
}
