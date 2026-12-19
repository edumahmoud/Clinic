import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_field.dart';
import 'brand_mark.dart';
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
    _phone.dispose();
    super.dispose();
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
      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => VerificationCodePage(challenge: challenge),
        ),
      );
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error.fieldErrors.isNotEmpty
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
        child: Center(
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
                    const SizedBox(height: AppSpacing.md),
                    const Center(child: BrandMark()),
                    const SizedBox(height: AppSpacing.md),
                    Center(
                      child: Text(
                        AppConfig.brandName,
                        style: const TextStyle(
                          fontSize: 22,
                          fontWeight: FontWeight.w700,
                          color: AppColors.text,
                        ),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    Center(
                      child: Text(
                        l10n.t('app.tagline'),
                        style: const TextStyle(fontSize: 12, color: AppColors.muted),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xxxl),
                    Text(
                      l10n.t('auth.signIn'),
                      style: Theme.of(context).textTheme.headlineSmall,
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    Text(
                      l10n.t('auth.phoneSubtitle'),
                      style: const TextStyle(fontSize: 13, color: AppColors.muted),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    AppField(
                      label: l10n.t('auth.phone'),
                      controller: _phone,
                      hint: l10n.t('auth.phoneHint'),
                      prefixText: '+20 ',
                      textDirection: TextDirection.ltr,
                      keyboardType: TextInputType.phone,
                      inputFormatters: const <TextInputFormatter>[TrunkZeroFormatter()],
                      textInputAction: TextInputAction.done,
                      onSubmitted: (_) => _sendCode(),
                      autofillHints: const <String>[AutofillHints.telephoneNumber],
                      validator: (value) {
                        if ((value ?? '').trim().isEmpty) {
                          return l10n.t('common.required');
                        }
                        if (!isPhoneNumber(value!)) {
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
                      onPressed: _sending ? null : _sendCode,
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
                    _ProtectionCard(
                      title: l10n.t('auth.protectedTitle'),
                      body: l10n.t('auth.protectedBody'),
                    ),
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

class _ProtectionCard extends StatelessWidget {
  const _ProtectionCard({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.primarySoft,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const Icon(Icons.verified_user_outlined, size: 20, color: AppColors.primary),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  title,
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: AppColors.primaryDark,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  body,
                  style: const TextStyle(
                    fontSize: 12,
                    color: AppColors.primaryDark,
                    height: 1.5,
                  ),
                ),
              ],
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
      onPressed: () => locale.setLocale(Locale(locale.isArabic ? 'en' : 'ar')),
      child: Text(
        locale.isArabic ? l10n.t('account.english') : l10n.t('account.arabic'),
      ),
    );
  }
}
