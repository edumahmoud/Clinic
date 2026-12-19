import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_field.dart';
import 'auth_header.dart';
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
      final challenge = await AppScope.of(context)
          .auth
          .requestCode(toE164(_phone.text) ?? _phone.text);
      if (!mounted) {
        return;
      }
      // `sent` is the server's own word on whether a message left. When it says
      // no, the number is the problem, and the screen says so instead of opening
      // a box for a code that will never arrive.
      if (!challenge.sent) {
        setState(() => _error = L10n.of(context).t('auth.whatsappUnreachable'));
        return;
      }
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
                : error.message;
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

    return Scaffold(
      body: SafeArea(
        child: Align(
          alignment: Alignment.topCenter,
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(
              horizontal: AppSpacing.xl,
              vertical: AppSpacing.xxl,
            ),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    const Align(
                      alignment: AlignmentDirectional.centerEnd,
                      child: _LanguageSwitch(),
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    // No centre name here: it comes from the API once there is
                    // one to ask, never from a string in the code.
                    AuthHeader(
                      title: l10n.t('auth.signIn'),
                      subtitle: l10n.t('auth.phoneSubtitle'),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    AppField(
                      label: l10n.t('auth.phone'),
                      controller: _phone,
                      hint: kPhoneHint,
                      textDirection: TextDirection.ltr,
                      keyboardType: TextInputType.phone,
                      inputFormatters: const <TextInputFormatter>[PhoneDigitsFormatter()],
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
                      _InlineError(message: _error!),
                    ],
                    const SizedBox(height: AppSpacing.xl),
                    FilledButton(
                      onPressed: _sending || _waitLeft > 0 ? null : _sendCode,
                      child: _sending
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : Text(l10n.t('auth.sendCode')),
                    ),
                    if (_waitLeft > 0) ...<Widget>[
                      const SizedBox(height: AppSpacing.sm),
                      Text(
                        l10n.t('auth.resendIn', <String, Object?>{
                          'seconds': '$_waitLeft',
                        }),
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 12.5,
                          color: AppColors.muted,
                        ),
                      ),
                    ],
                    const SizedBox(height: AppSpacing.lg),
                    const _OrDivider(),
                    const SizedBox(height: AppSpacing.lg),
                    OutlinedButton(
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => const PasswordSignInPage(),
                        ),
                      ),
                      child: Text(l10n.t('auth.usePassword')),
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    OutlinedButton(
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(builder: (_) => const RegisterPage()),
                      ),
                      child: Text(l10n.t('auth.register')),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    _ProtectionCard(title: l10n.t('auth.protectedTitle')),
                    const SizedBox(height: AppSpacing.xl),
                    Text.rich(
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
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _OrDivider extends StatelessWidget {
  const _OrDivider();

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Row(
      children: <Widget>[
        const Expanded(child: Divider()),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
          child: Text(
            l10n.isArabic ? 'أو' : 'or',
            style: const TextStyle(fontSize: 12, color: AppColors.subtle),
          ),
        ),
        const Expanded(child: Divider()),
      ],
    );
  }
}

class _InlineError extends StatelessWidget {
  const _InlineError({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.dangerSoft,
        borderRadius: BorderRadius.circular(AppRadius.field),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const Icon(Icons.error_outline_rounded, size: 18, color: AppColors.danger),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(
              message,
              style: const TextStyle(fontSize: 13, color: AppColors.danger, height: 1.4),
            ),
          ),
        ],
      ),
    );
  }
}

/// The one line that says the record is safe: a shield and a sentence, in the
/// centre's own green. No small print under it.
class _ProtectionCard extends StatelessWidget {
  const _ProtectionCard({required this.title});

  final String title;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.lg,
        vertical: AppSpacing.md,
      ),
      decoration: BoxDecoration(
        color: AppColors.primarySoft,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.primary.withValues(alpha: 0.18)),
      ),
      child: Row(
        children: <Widget>[
          Container(
            width: 34,
            height: 34,
            decoration: const BoxDecoration(
              color: Colors.white,
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.verified_user_rounded,
              size: 19,
              color: AppColors.primary,
            ),
          ),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Text(
              title,
              style: const TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w700,
                color: AppColors.primaryDark,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _LanguageSwitch extends StatelessWidget {
  const _LanguageSwitch();

  @override
  Widget build(BuildContext context) {
    final locale = AppScope.of(context).locale;
    final l10n = L10n.of(context);
    return TextButton(
      onPressed: () => _pick(context, locale, l10n),
      child: Text(l10n.t('account.language')),
    );
  }

  void _pick(BuildContext context, LocaleController controller, L10n l10n) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.card)),
      ),
      builder: (BuildContext sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.sm,
              ),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  l10n.t('account.language'),
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: AppColors.text,
                  ),
                ),
              ),
            ),
            for (final MapEntry<String, String> option in <MapEntry<String, String>>[
              MapEntry<String, String>('ar', l10n.t('account.arabicFusha')),
              MapEntry<String, String>('ar-EG', l10n.t('account.arabicAmeya')),
              MapEntry<String, String>('en', l10n.t('account.english')),
            ])
              ListTile(
                title: Text(
                  option.value,
                  style: const TextStyle(fontSize: 14, color: AppColors.text),
                ),
                trailing: controller.tag == option.key
                    ? const Icon(Icons.check_rounded, color: AppColors.primary)
                    : null,
                onTap: () {
                  controller.setTag(option.key);
                  Navigator.of(sheetContext).pop();
                },
              ),
            const SizedBox(height: AppSpacing.sm),
          ],
        ),
      ),
    );
  }
}
