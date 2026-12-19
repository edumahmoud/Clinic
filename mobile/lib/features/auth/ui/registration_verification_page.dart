import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../data/auth_repository.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/code_boxes.dart';

/// The six digits that prove the number a patient just registered with.
///
/// Registration signs the patient in directly today, so this screen is built and
/// tested but not yet on the path. When the API issues the code, the server call
/// goes into the two callbacks: [onVerify] with the six digits, and [onResend]
/// for a fresh one. Until a callback is given, its button stays disabled rather
/// than pretending to work.
class RegistrationVerificationPage extends StatefulWidget {
  const RegistrationVerificationPage({
    required this.phone,
    this.onVerify,
    this.onResend,
    this.resendAfterSeconds = kDefaultResendSeconds,
    this.devCode,
    this.codeLength = kDefaultCodeLength,
    super.key,
  });

  final String phone;

  /// The code, when the deployment hands it back for a seeded number. Shown the
  /// way the sign-in screen shows it, and for the same reason.
  final String? devCode;
  final Future<void> Function(String code)? onVerify;
  final Future<void> Function()? onResend;
  final int resendAfterSeconds;

  /// Six, the API's own length, unless the server said something else.
  final int codeLength;

  @override
  State<RegistrationVerificationPage> createState() =>
      _RegistrationVerificationPageState();
}

class _RegistrationVerificationPageState
    extends State<RegistrationVerificationPage> {
  final TextEditingController _code = TextEditingController();
  Timer? _timer;
  int _secondsLeft = 0;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _startCountdown();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _code.dispose();
    super.dispose();
  }

  void _startCountdown() {
    _timer?.cancel();
    _secondsLeft = widget.resendAfterSeconds.clamp(0, 600);
    _timer = Timer.periodic(const Duration(seconds: 1), (Timer timer) {
      if (!mounted) {
        timer.cancel();
        return;
      }
      setState(() => _secondsLeft = _secondsLeft > 0 ? _secondsLeft - 1 : 0);
      if (_secondsLeft == 0) {
        timer.cancel();
      }
    });
  }

  Future<void> _verify() async {
    final onVerify = widget.onVerify;
    final code = _code.text.trim();
    if (code.length != widget.codeLength) {
      setState(() => _error =
          L10n.of(context).t('auth.codeLength', <String, Object?>{
        'count': widget.codeLength,
      }));
      return;
    }
    if (onVerify == null) {
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await onVerify(code);
      if (mounted) {
        Navigator.of(context).popUntil((route) => route.isFirst);
      }
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _busy = false;
        _error = error is ApiException && error.isValidation
            ? L10n.of(context).t('auth.codeInvalid')
            : describeFailure(context, error);
      });
    }
  }

  Future<void> _resend() async {
    final onResend = widget.onResend;
    if (onResend == null) {
      return;
    }
    setState(() => _error = null);
    try {
      await onResend();
      if (mounted) {
        _startCountdown();
      }
    } catch (error) {
      if (mounted) {
        setState(() => _error = L10n.of(context).t('auth.codeInvalid'));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('auth.confirmPhoneTitle'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          children: <Widget>[
            Text(
              // The number is a left-to-right run inside an Arabic sentence; the
              // isolate keeps the plus sign on the left where it belongs.
              l10n.t('auth.confirmPhoneSubtitle', <String, Object?>{
                'phone': '\u2066${widget.phone}\u2069',
              }),
              style: const TextStyle(
                fontSize: 13,
                color: AppColors.muted,
                height: 1.6,
              ),
            ),
            const SizedBox(height: AppSpacing.xl),
            CodeBoxes(
              controller: _code,
              length: widget.codeLength,
              onCompleted: (_) => _verify(),
            ),
            if (widget.devCode != null) ...<Widget>[
              const SizedBox(height: AppSpacing.sm),
              Text(
                l10n.t('auth.devCode', <String, Object?>{'code': widget.devCode}),
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ],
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
              onPressed: _busy || widget.onVerify == null ? null : _verify,
              child: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : Text(l10n.t('auth.confirmPhoneCta')),
            ),
            const SizedBox(height: AppSpacing.md),
            TextButton(
              onPressed:
                  _secondsLeft == 0 && widget.onResend != null ? _resend : null,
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
