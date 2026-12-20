import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/code_boxes.dart';
import '../data/auth_repository.dart';
import 'auth_frame.dart';
import 'password_sign_in_page.dart';

/// The digits that prove the phone. The API issues a six-digit code that lives
/// five minutes; outside production it also returns the code so the flow
/// can be walked without an SMS provider, and that is the only reason it is ever
/// shown here.
class VerificationCodePage extends StatefulWidget {
  const VerificationCodePage({required this.challenge, super.key})
    : phone = null,
      returnOnVerified = false;

  /// The same screen for an account that is already signed in: it asks the API
  /// for a code to [phone] itself, says so plainly when the send fails, and
  /// hands the answer back instead of opening the app again.
  const VerificationCodePage.forPhone({
    required String this.phone,
    super.key,
  }) : challenge = null,
       returnOnVerified = true;

  final CodeChallenge? challenge;
  final String? phone;

  /// True when the caller is waiting for a yes/no, not for a new session.
  final bool returnOnVerified;

  @override
  State<VerificationCodePage> createState() => _VerificationCodePageState();
}

class _VerificationCodePageState extends State<VerificationCodePage> {
  final TextEditingController _code = TextEditingController();
  Timer? _timer;
  int _secondsLeft = 0;
  bool _busy = false;
  String? _error;

  /// The code the server returned outside production. Kept out of the screen
  /// on purpose: it is only here so a test can read it, never a patient.
  String? _devCode;

  /// The challenge the screen is working from. Null while the first code is
  /// still being asked for.
  CodeChallenge? _challenge;

  /// The first send failed: the screen says so and offers the retry, rather
  /// than a row of empty boxes with no code behind them.
  String? _sendError;
  bool _sending = false;

  /// The code did not go out because the provider refused it, not because of
  /// the number: the screen offers the password door beside the retry.
  bool _providerRefused = false;

  bool _started = false;

  @override
  void initState() {
    super.initState();
    _challenge = widget.challenge;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // The first ask needs the app around it, which is only reachable from
    // here, not from initState.
    if (_started) {
      return;
    }
    _started = true;
    if (_challenge != null) {
      _afterChallenge();
    } else {
      _send();
    }
  }

  void _afterChallenge() {
    _devCode = _challenge!.devCode;
    _startCountdown();
    _deliveryTimer?.cancel();
    _deliveryTimer = Timer(const Duration(seconds: 5), _checkDelivery);
  }

  /// Asks the API for a code to the account's own number.
  Future<void> _send() async {
    final phone = (widget.phone ?? '').trim();
    if (phone.isEmpty) {
      return;
    }
    setState(() {
      _sending = true;
      _sendError = null;
    });
    try {
      final challenge = await AppScope.of(context).auth.requestCode(phone);
      if (!mounted) {
        return;
      }
      setState(() {
        _challenge = challenge;
        _sending = false;
      });
      _afterChallenge();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _sending = false;
        _providerRefused = isProviderRefusal(error.reason);
        _sendError = error.isNetwork || error.isTimeout
            ? L10n.of(context).t('phone.sendFailed')
            : _providerRefused
            ? L10n.of(context).t('auth.codeNotSentNow')
            : describeFailure(context, error);
      });
    }
  }

  /// Fires once, five seconds after the screen opens. Cancelled with the screen
  /// so a closed page never asks the network anything.
  Timer? _deliveryTimer;

  /// The server knows whether the message reached the phone. The screen opens at
  /// once — a code screen should not wait on a delivery report — and comes back
  /// with the truth a few seconds later if the message never left.
  Future<void> _checkDelivery() async {
    final phone = (_challenge?.phone ?? '').trim();
    if (phone.isEmpty || !mounted) {
      return;
    }
    final DeliveryStatus? status = await AppScope.of(context).auth
        .deliveryStatus(phone);
    if (!mounted || status == null || status.status == 'sent') {
      return;
    }
    if (status.status == 'failed') {
      setState(() {
        _providerRefused = isProviderRefusal(status.reason);
        _error = codeNotSentSentence(context, reason: status.reason);
      });
    }
  }

  @override
  void dispose() {
    _deliveryTimer?.cancel();
    _timer?.cancel();
    _code.dispose();
    super.dispose();
  }

  void _startCountdown() {
    _timer?.cancel();
    setState(
      () => _secondsLeft = _challenge!.resendAfterSeconds.clamp(0, 600),
    );
    _timer = Timer.periodic(const Duration(seconds: 1), (Timer timer) {
      if (!mounted) {
        timer.cancel();
        return;
      }
      setState(() {
        _secondsLeft = _secondsLeft > 0 ? _secondsLeft - 1 : 0;
      });
      if (_secondsLeft == 0) {
        timer.cancel();
      }
    });
  }

  Future<void> _verify() async {
    final code = _code.text.trim();
    final challenge = _challenge;
    if (challenge == null) {
      return;
    }
    final length = challenge.codeLength;
    if (code.length != length) {
      setState(
        () =>
            _error = L10n.of(context)
                .t('auth.codeLength', <String, Object?>{'count': length}),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    final session = AppScope.of(context).session;
    try {
      await session.signInWithCode(phone: challenge.phone, code: code);
      if (!mounted) {
        return;
      }
      if (widget.returnOnVerified) {
        Navigator.of(context).pop(true);
      } else {
        Navigator.of(context).popUntil((route) => route.isFirst);
      }
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _busy = false;
        _error = error.isValidation
            ? L10n.of(context).t('auth.codeInvalid')
            : describeFailure(context, error);
      });
    }
  }

  Future<void> _resend() async {
    try {
      final fresh = await AppScope.of(context).auth
          .requestCode(_challenge?.phone ?? widget.phone ?? '');
      if (!mounted) {
        return;
      }
      setState(() {
        _challenge = fresh;
        _devCode = fresh.devCode;
        _error = null;
      });
      _startCountdown();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _providerRefused = isProviderRefusal(error.reason);
        _error = error.isNetwork || error.isTimeout
            ? L10n.of(context).t('phone.sendFailed')
            : _providerRefused
            ? L10n.of(context).t('auth.codeNotSentNow')
            : describeFailure(context, error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final challenge = _challenge;
    final String phone = (challenge?.phone ?? widget.phone ?? '').trim();

    return AuthScaffold(
      title: l10n.t('auth.codeTitle'),
      // The phone is a left-to-right run inside an Arabic sentence; the isolate
      // keeps the plus sign on the left where it belongs.
      subtitle: phone.isEmpty
          ? null
          : l10n.t('auth.codeSubtitle', <String, Object?>{
              'phone': '\u2066$phone\u2069',
            }),
      // A short page: the coral takes a smaller share and the group below it
      // sits tight, so the space is even above and below instead of a band.
      children: <Widget>[
        if (challenge == null) ...<Widget>[
          // The first code is still being asked for, or the send failed. Either
          // way the screen says what is happening and offers the way forward
          // instead of six empty boxes with no code behind them.
          if (_sending)
            Text(
              l10n.t('phone.sending'),
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
          if (_sendError != null) AuthInlineError(message: _sendError!),
          if (_providerRefused)
            AuthTextLink(
              label: l10n.t('auth.usePassword'),
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const PasswordSignInPage(),
                ),
              ),
            ),
          AuthPillButton(
            label: _sendError == null
                ? l10n.t('auth.resend')
                : l10n.t('common.retry'),
            busy: _sending,
            onPressed: _sending ? null : _send,
          ),
          Text(
            l10n.t('phone.codeOnItsWay'),
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontSize: 11.5,
              height: 1.6,
              color: AppColors.muted,
            ),
          ),
        ] else ...<Widget>[
          CodeBoxes(
            controller: _code,
            length: challenge.codeLength,
            onCompleted: (_) => _verify(),
          ),
          if (_error != null) AuthInlineError(message: _error!),
          if (_providerRefused)
            AuthTextLink(
              label: l10n.t('auth.usePassword'),
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const PasswordSignInPage(),
                ),
              ),
            ),
          AuthPillButton(
            label: l10n.t('auth.verify'),
            busy: _busy,
            onPressed: _verify,
          ),
          AuthTextLink(
            label: _secondsLeft == 0
                ? l10n.t('auth.resend')
                : l10n.t('auth.resendIn', <String, Object?>{
                    'seconds': _secondsLeft,
                  }),
            onPressed: _secondsLeft == 0 ? _resend : null,
          ),
          Text(
            l10n.t('auth.codeHelp'),
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontSize: 11.5,
              height: 1.6,
              color: AppColors.muted,
            ),
          ),
        ],
      ],
    );
  }
}
