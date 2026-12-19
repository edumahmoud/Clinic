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

/// The digits that prove the phone. The API issues a six-digit code that lives
/// five minutes; outside production it also returns the code so the flow
/// can be walked without an SMS provider, and that is the only reason it is ever
/// shown here.
class VerificationCodePage extends StatefulWidget {
  const VerificationCodePage({required this.challenge, super.key});

  final CodeChallenge challenge;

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

  @override
  void initState() {
    super.initState();
    _devCode = widget.challenge.devCode;
    _startCountdown();
    _deliveryTimer = Timer(const Duration(seconds: 5), _checkDelivery);
  }

  /// Fires once, five seconds after the screen opens. Cancelled with the screen
  /// so a closed page never asks the network anything.
  Timer? _deliveryTimer;

  /// The server knows whether the message reached the phone. The screen opens at
  /// once — a code screen should not wait on a delivery report — and comes back
  /// with the truth a few seconds later if the message never left.
  Future<void> _checkDelivery() async {
    final phone = widget.challenge.phone.trim();
    if (phone.isEmpty || !mounted) {
      return;
    }
    final status = await AppScope.of(context).auth.deliveryStatus(phone);
    if (!mounted || status == null || status == 'sent') {
      return;
    }
    if (status == 'failed') {
      setState(() => _error = L10n.of(context).t('auth.whatsappUnreachable'));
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
    setState(() =>
        _secondsLeft = widget.challenge.resendAfterSeconds.clamp(0, 600));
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
    final length = widget.challenge.codeLength;
    if (code.length != length) {
      setState(() => _error =
          L10n.of(context).t('auth.codeLength', <String, Object?>{
        'count': length,
      }));
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    final session = AppScope.of(context).session;
    try {
      await session.signInWithCode(phone: widget.challenge.phone, code: code);
      if (mounted) {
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
      final challenge = await AppScope.of(context).auth.requestCode(widget.challenge.phone);
      if (!mounted) {
        return;
      }
      setState(() {
        _devCode = challenge.devCode;
        _error = null;
      });
      _startCountdown();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _error = error.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('auth.codeTitle'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          children: <Widget>[
            Text(
              // The phone is a left-to-right run inside an Arabic sentence; the
              // isolate keeps the plus sign on the left where it belongs.
              l10n.t('auth.codeSubtitle', <String, Object?>{
                'phone': '\u2066${widget.challenge.phone}\u2069',
              }),
              style: const TextStyle(fontSize: 13, color: AppColors.muted, height: 1.6),
            ),
            const SizedBox(height: AppSpacing.xl),
            CodeBoxes(
              controller: _code,
              length: widget.challenge.codeLength,
              onCompleted: (_) => _verify(),
            ),
            if (_devCode == null && !widget.challenge.sent) ...<Widget>[
              const SizedBox(height: AppSpacing.sm),
              Text(
                l10n.t('auth.noSmsHint'),
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ],
            const SizedBox(height: AppSpacing.md),
            Text(
              l10n.t('auth.codeHelp'),
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 12,
                height: 1.5,
                color: AppColors.muted,
              ),
            ),
            if (_error != null) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              Text(
                _error!,
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 13, color: AppColors.danger),
              ),
            ],
            const SizedBox(height: AppSpacing.xl),
            FilledButton(
              onPressed: _busy ? null : _verify,
              child: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : Text(l10n.t('auth.verify')),
            ),
            const SizedBox(height: AppSpacing.md),
            TextButton(
              onPressed: _secondsLeft == 0 ? _resend : null,
              child: Text(
                _secondsLeft == 0
                    ? l10n.t('auth.resend')
                    : l10n.t('auth.resendIn', <String, Object?>{
                        'seconds': _secondsLeft,
                      }),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
