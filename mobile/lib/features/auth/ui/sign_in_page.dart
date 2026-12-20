import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import 'auth_frame.dart';
import 'auth_language_switch.dart';
import 'password_sign_in_page.dart';
import 'register_page.dart';
import 'verification_code_page.dart';

/// The first screen: a mobile number, and a code on the way.
///
/// A patient account has no password — the phone is the identity — so this is the
/// door the design opens with. A password door stays beside it for accounts that
/// were created on the web.
class SignInPage extends StatefulWidget {
  const SignInPage({super.key});

  @override
  State<SignInPage> createState() => _SignInPageState();
}

class _SignInPageState extends State<SignInPage> {
  final _formKey = GlobalKey<FormState>();
  final _phone = TextEditingController();
  String? _error;
  bool _sending = false;

  @override
  void dispose() {
    _waitTimer?.cancel();
    _phone.dispose();
    super.dispose();
  }

  /// Seconds left before the server will take another code request. A 429 is a
  /// wait, not an error, so it is counted down instead of printed as one.
  Timer? _waitTimer;
  int _waitLeft = 0;

  void _startWait(int seconds) {
    _waitTimer?.cancel();
    setState(() => _waitLeft = seconds);
    _waitTimer = Timer.periodic(const Duration(seconds: 1), (Timer timer) {
      if (!mounted) {
        timer.cancel();
        return;
      }
      setState(() => _waitLeft = _waitLeft > 0 ? _waitLeft - 1 : 0);
      if (_waitLeft == 0) {
        timer.cancel();
      }
    });
  }

  Future<void> _sendCode() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() {
      _error = null;
      _sending = true;
    });
    try {
      // One shape on the wire: the number as E.164, whatever was typed.
      final challenge = await AppScope.of(context).auth
          .requestCode(toE164(_phone.text) ?? _phone.text);
      if (!mounted) {
        return;
      }
      // `sent` is the server's own word on whether a message left, and in
      // production it answers `false` for every request because it does not
      // report delivery on this route. So it opens the code screen and lets the
      // delivery check say the truth a few seconds later; a `false` here is not
      // a verdict on the number.
      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => VerificationCodePage(challenge: challenge),
        ),
      );
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      if (error.isTooManyRequests) {
        _startWait(error.retryAfterSeconds ?? 60);
        return;
      }
      setState(() {
        _error = error.isTimeout
            ? L10n.of(context).t('auth.codeSlow')
            : error.fieldErrors.isNotEmpty
            ? L10n.of(context).t('auth.phoneInvalid')
            : isProviderRefusal(error.reason)
            ? L10n.of(context).t('auth.codeNotSentNow')
            : describeFailure(context, error);
      });
    } finally {
      if (mounted) {
        setState(() => _sending = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return AuthScaffold(
      title: l10n.t('auth.signIn'),
      subtitle: l10n.t('auth.phoneSubtitle'),
      showBack: false,
      topAction: const AuthLanguageSwitch(),
      children: <Widget>[
        Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              AuthField(
                label: l10n.t('auth.phone'),
                icon: Icons.smartphone_rounded,
                controller: _phone,
                hint: kPhoneHint,
                textDirection: TextDirection.ltr,
                keyboardType: TextInputType.phone,
                inputFormatters: const <TextInputFormatter>[
                  PhoneDigitsFormatter(),
                ],
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _sendCode(),
                autofillHints: const <String>[AutofillHints.telephoneNumber],
                validator: (value) {
                  if ((value ?? '').trim().isEmpty) {
                    return l10n.t('common.required');
                  }
                  if (!isEgyptianMobile(value!)) {
                    return l10n.t('auth.phoneInvalid');
                  }
                  return null;
                },
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: AppSpacing.md),
                AuthInlineError(message: _error!),
              ],
            ],
          ),
        ),
        AuthPillButton(
          label: l10n.t('auth.sendCode'),
          busy: _sending,
          onPressed: _waitLeft > 0 ? null : _sendCode,
        ),
        if (_waitLeft > 0)
          Text(
            l10n.t('auth.resendIn', <String, Object?>{'seconds': '$_waitLeft'}),
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 12.5, color: AppColors.muted),
          ),
        AuthTextLink(
          label: l10n.t('auth.usePassword'),
          onPressed: () => Navigator.of(context).push(
            MaterialPageRoute<void>(builder: (_) => const PasswordSignInPage()),
          ),
        ),
      ],
      // The register line and two lines of terms, so the form above them is
      // centred on what is left.
      footerSpace: 65,
      footer: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          AuthFooter(
            prompt: l10n.t('auth.noAccount'),
            action: l10n.t('auth.register'),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute<void>(builder: (_) => const RegisterPage()),
            ),
          ),
          const SizedBox(height: AppSpacing.md),
          Text.rich(
            key: const ValueKey<String>('auth.terms'),
            TextSpan(
              style: const TextStyle(
                fontSize: 11,
                color: AppColors.subtle,
                height: 1.5,
              ),
              children: <InlineSpan>[
                TextSpan(text: '${l10n.t('auth.termsPrefix')} '),
                TextSpan(
                  text: l10n.t('auth.terms'),
                  style: const TextStyle(
                    color: AppColors.muted,
                    decoration: TextDecoration.underline,
                  ),
                ),
                TextSpan(text: ' ${l10n.t('auth.and')} '),
                TextSpan(
                  text: l10n.t('auth.privacy'),
                  style: const TextStyle(
                    color: AppColors.muted,
                    decoration: TextDecoration.underline,
                  ),
                ),
              ],
            ),
            textAlign: TextAlign.center,
          ),
        ],
      ),
    );
  }
}
