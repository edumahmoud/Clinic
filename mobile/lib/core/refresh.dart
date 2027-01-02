import 'dart:async';

import 'package:flutter/widgets.dart';

import '../app.dart' show appRouteObserver;

/// A counter that goes up whenever something the app shows may have changed on
/// the server.
///
/// A booking made, a visit cancelled, a profile saved, a number confirmed: each
/// of those is written by one screen and read by several others. Bumping this
/// is how the writer tells the readers, without either of them knowing the
/// other exists.
class DataRevision {
  DataRevision._();

  /// Never reset: a screen only has to know whether it changed since it looked.
  static final ValueNotifier<int> value = ValueNotifier<int>(0);

  static void changed() => value.value = value.value + 1;
}

/// Keeps a screen's data current without the patient pulling for it.
///
/// Three moments, and no others: the screen comes back into view (the page
/// opened over it was closed), the app comes back to the foreground, and data
/// changed somewhere the patient just was. A screen whose content another
/// person changes while the patient watches it overrides [pollEvery]; nothing
/// else polls, because a list of doctors does not change under a patient's eyes
/// and a timer that asks anyway spends battery and the centre's quota on
/// nothing.
///
/// A quiet refresh never shows a spinner and never replaces what is on screen
/// with an error: if it fails, the screen keeps what it had and the patient
/// still has the pull-to-refresh they always had.
mixin AutoRefresh<T extends StatefulWidget> on State<T> implements RouteAware {
  bool _routeSubscribed = false;
  bool _visible = true;
  bool _inForeground = true;
  bool _refreshing = false;
  Timer? _poll;

  /// Reads the screen's data again without a spinner and without clearing what
  /// is already on screen.
  Future<void> refreshQuietly();

  /// How often to look again while this screen is on top and the app is in
  /// front. Null, the default, is never.
  Duration? get pollEvery => null;

  late final _LifecycleWatcher _lifecycle = _LifecycleWatcher(
    _onResumed,
    _onPaused,
  );

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(_lifecycle);
    DataRevision.value.addListener(_onDataChanged);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_routeSubscribed) {
      return;
    }
    final ModalRoute<void>? route = ModalRoute.of(context);
    if (route == null) {
      return;
    }
    appRouteObserver.subscribe(this, route);
    _routeSubscribed = true;
    _startPolling();
  }

  @override
  void dispose() {
    if (_routeSubscribed) {
      appRouteObserver.unsubscribe(this);
    }
    DataRevision.value.removeListener(_onDataChanged);
    WidgetsBinding.instance.removeObserver(_lifecycle);
    _stopPolling();
    super.dispose();
  }

  @override
  void didPush() {
    _visible = true;
    _startPolling();
  }

  /// The page opened over this one is gone. Whatever it did - a booking, a
  /// cancelled visit, a saved profile - is on this screen without a pull.
  @override
  void didPopNext() {
    _visible = true;
    unawaited(_quietly());
    _startPolling();
  }

  @override
  void didPushNext() {
    _visible = false;
    _stopPolling();
  }

  @override
  void didPop() {
    _visible = false;
    _stopPolling();
  }

  /// The app came back to the front: whatever changed while it was away is
  /// read again. Going to the back stops the poll, so a backgrounded screen
  /// never asks the API anything.
  void _onResumed() {
    _inForeground = true;
    unawaited(_quietly());
    _startPolling();
  }

  void _onPaused() {
    _inForeground = false;
    _stopPolling();
  }

  void _onDataChanged() {
    if (_visible && _inForeground) {
      unawaited(_quietly());
    }
  }

  Future<void> _quietly() async {
    if (!mounted || _refreshing) {
      return;
    }
    _refreshing = true;
    try {
      await refreshQuietly();
    } catch (_) {
      // A quiet refresh that fails leaves the screen exactly as it was: the
      // patient is looking at something usable, and an error page they did not
      // ask for is worse than an answer that is a minute old.
    } finally {
      _refreshing = false;
    }
  }

  void _startPolling() {
    final Duration? every = pollEvery;
    if (every == null || !_visible || !_inForeground || _poll != null) {
      return;
    }
    _poll = Timer.periodic(every, (Timer _) => unawaited(_quietly()));
  }

  void _stopPolling() {
    _poll?.cancel();
    _poll = null;
  }
}

/// The app's own lifecycle, forwarded to one screen's [AutoRefresh].
///
/// A separate object rather than the screen implementing the observer itself:
/// the observer has a dozen members, and a screen has no business answering
/// questions about text scale and brightness to get one callback.
class _LifecycleWatcher extends WidgetsBindingObserver {
  _LifecycleWatcher(this._onResumed, this._onPaused);

  final void Function() _onResumed;
  final void Function() _onPaused;

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _onResumed();
      return;
    }
    if (state == AppLifecycleState.paused ||
        state == AppLifecycleState.inactive ||
        state == AppLifecycleState.hidden ||
        state == AppLifecycleState.detached) {
      _onPaused();
    }
  }
}
